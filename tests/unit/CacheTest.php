<?php
/**
 * Tests for the Markdown cache key derivation and invalidation.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use LLMark\Cache;
use LLMark\Options;
use WP_Post;

/**
 * @covers \LLMark\Cache
 */
final class CacheTest extends TestCase {

	/** @var string|null Key captured from the last set/get/delete. */
	private ?string $captured_key = null;

	/** @var int Current generation returned by get_option. */
	private int $generation = 1;

	/** @var array<string,mixed> Options row returned by get_option. */
	private array $option_row = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		$this->captured_key = null;
		$this->generation   = 1;
		$this->option_row   = array();

		Functions\when( 'get_current_blog_id' )->justReturn( 1 );
		Functions\when( 'get_locale' )->justReturn( 'en_US' );
		Functions\when( 'wp_json_encode' )->alias(
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			static fn ( $data ) => json_encode( $data )
		);
		Functions\when( 'get_option' )->alias(
			function ( string $name, $default_value = false ) {
				if ( Options::OPTION_KEY === $name ) {
					return $this->option_row;
				}
				if ( 'llmark_cache_generation' === $name ) {
					return $this->generation;
				}
				return $default_value;
			}
		);
		Functions\when( 'set_transient' )->alias(
			function ( string $key ) {
				$this->captured_key = $key;
				return true;
			}
		);
		Functions\when( 'delete_transient' )->alias(
			function ( string $key ) {
				$this->captured_key = $key;
				return true;
			}
		);
		Functions\when( 'get_transient' )->justReturn( false );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		Mockery::close();
		parent::tearDown();
	}

	private function cache(): Cache {
		return new Cache( new Options() );
	}

	private function post( int $id = 7, string $modified = '2026-06-23 10:00:00' ): WP_Post {
		$post                    = Mockery::mock( WP_Post::class );
		$post->ID                = $id;
		$post->post_modified_gmt = $modified;
		return $post;
	}

	/**
	 * Capture the key the cache derives for a post by observing set().
	 */
	private function key_for( WP_Post $post ): string {
		$this->captured_key = null;
		$this->cache()->set( $post, array( 'markdown' => 'x' ) );
		return (string) $this->captured_key;
	}

	public function test_miss_returns_null(): void {
		Functions\when( 'get_transient' )->justReturn( false );
		$this->assertNull( $this->cache()->get( $this->post() ) );
	}

	public function test_hit_returns_array(): void {
		$this->use_stored_transients();
		$this->cache()->set( $this->post(), array( 'markdown' => 'cached' ) );
		$this->assertSame( array( 'markdown' => 'cached' ), $this->cache()->get( $this->post() ) );
	}

	/**
	 * A stock change in one language must not leave the others outdated.
	 */
	public function test_purge_clears_every_locale(): void {
		$this->use_stored_transients();
		Functions\when( 'get_post' )->justReturn( $this->post() );
		$locale = 'en_US';
		Functions\when( 'get_locale' )->alias(
			static function () use ( &$locale ) {
				return $locale;
			}
		);

		$this->cache()->set( $this->post(), array( 'markdown' => 'english' ) );
		$locale = 'fr_FR';
		$this->assertNull( $this->cache()->get( $this->post() ) );
		$this->cache()->set( $this->post(), array( 'markdown' => 'french' ) );
		$this->cache()->purge_post( 7 );

		$this->assertNull( $this->cache()->get( $this->post() ) );
		$locale = 'en_US';
		$this->assertNull( $this->cache()->get( $this->post() ) );
	}

	public function test_another_version_is_a_miss(): void {
		$this->use_stored_transients();
		$version = 'v1';
		Filters\expectApplied( 'llmark_cache_version' )->andReturnUsing(
			static function () use ( &$version ) {
				return $version;
			}
		);

		$this->cache()->set( $this->post(), array( 'markdown' => 'cached' ) );
		$this->assertNotNull( $this->cache()->get( $this->post() ) );
		$version = 'v2';
		$this->assertNull( $this->cache()->get( $this->post() ) );
	}

	public function test_disabled_cache_neither_reads_nor_writes(): void {
		$this->use_stored_transients();
		$this->cache()->set( $this->post(), array( 'markdown' => 'cached' ) );

		Filters\expectApplied( 'llmark_cache_enabled' )->andReturn( false );
		$this->assertNull( $this->cache()->get( $this->post() ) );
		$this->captured_key = null;
		$this->cache()->set( $this->post(), array( 'markdown' => 'x' ) );
		$this->assertNull( $this->captured_key );
	}

	/**
	 * Back the transient functions with an array instead of capturing keys.
	 */
	private function use_stored_transients(): void {
		$stored = array();
		Functions\when( 'get_transient' )->alias(
			static function ( string $key ) use ( &$stored ) {
				return $stored[ $key ] ?? false;
			}
		);
		Functions\when( 'set_transient' )->alias(
			function ( string $key, $value ) use ( &$stored ) {
				$this->captured_key = $key;
				$stored[ $key ]     = $value;
				return true;
			}
		);
		Functions\when( 'delete_transient' )->alias(
			static function ( string $key ) use ( &$stored ) {
				unset( $stored[ $key ] );
				return true;
			}
		);
	}

	public function test_builder_content_meta_purges_the_post(): void {
		Functions\when( 'get_post' )->justReturn( $this->post() );
		$expected = $this->key_for( $this->post() );

		$this->captured_key = null;
		$this->cache()->purge_on_builder_meta( 1, 7, '_bricks_page_content_2' );
		$this->assertSame( $expected, $this->captured_key );
	}

	public function test_builder_css_meta_does_not_purge(): void {
		Functions\when( 'get_post' )->justReturn( $this->post() );

		$this->captured_key = null;
		$this->cache()->purge_on_builder_meta( 1, 7, '_elementor_css' );
		$this->assertNull( $this->captured_key );
	}

	public function test_key_is_prefixed_hash(): void {
		$key = $this->key_for( $this->post() );
		$this->assertStringStartsWith( 'llmark_md_', $key );
		$this->assertSame( strlen( 'llmark_md_' ) + 32, strlen( $key ) );
	}

	public function test_modified_time_changes_key(): void {
		$a = $this->key_for( $this->post( 7, '2026-06-23 10:00:00' ) );
		$b = $this->key_for( $this->post( 7, '2026-06-23 11:00:00' ) );
		$this->assertNotSame( $a, $b );
	}

	public function test_generation_bump_changes_key(): void {
		$a                = $this->key_for( $this->post() );
		$this->generation = 2;
		$b                = $this->key_for( $this->post() );
		$this->assertNotSame( $a, $b );
	}

	public function test_options_change_changes_key(): void {
		$a                = $this->key_for( $this->post() );
		$this->option_row = array( 'frontmatter' => false );
		$b                = $this->key_for( $this->post() );
		$this->assertNotSame( $a, $b );
	}

	public function test_purge_all_increments_generation(): void {
		$captured = null;
		Functions\when( 'update_option' )->alias(
			static function ( string $name, $value ) use ( &$captured ) {
				$captured = array( $name, $value );
				return true;
			}
		);
		$this->cache()->purge_all();
		$this->assertSame( array( 'llmark_cache_generation', 2 ), $captured );
	}

	public function test_purge_post_deletes_its_key(): void {
		$post = $this->post();
		Functions\when( 'get_post' )->justReturn( $post );
		$expected = $this->key_for( $post );

		$this->captured_key = null;
		$this->cache()->purge_post( 7 );
		$this->assertSame( $expected, $this->captured_key );
	}

	public function test_purge_post_ignores_missing_post(): void {
		Functions\when( 'get_post' )->justReturn( null );
		$this->captured_key = null;
		$this->cache()->purge_post( 999 );
		$this->assertNull( $this->captured_key );
	}
}
