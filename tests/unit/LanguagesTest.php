<?php
/**
 * Tests for the languages read from WPML and Polylang.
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
use LLMark\Languages;
use LLMark\Links;
use LLMark\Options;
use WP_Post;

/**
 * @covers \LLMark\Languages
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class LanguagesTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'get_current_blog_id' )->justReturn( 1 );
		Functions\when( 'get_option' )->alias(
			static fn ( string $name, $default_value = false ) => array(
				'home'                => 'https://example.test',
				'permalink_structure' => '/%postname%/',
			)[ $name ] ?? $default_value
		);
		Functions\when( 'home_url' )->alias( static fn ( string $path = '' ) => 'https://example.test' . $path );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'trailingslashit' )->alias( static fn ( string $url ) => rtrim( $url, '/' ) . '/' );
		Functions\when( 'untrailingslashit' )->alias( static fn ( string $url ) => rtrim( $url, '/' ) );
		Functions\when( 'add_query_arg' )->alias( static fn ( string $key, string $value, string $url ) => "$url?$key=$value" );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function use_polylang(): void {
		Functions\when( 'pll_languages_list' )->alias(
			static fn ( array $args ) => array(
				'slug'       => array( 'en', 'fr' ),
				'name'       => array( 'English', 'Français' ),
				'search_url' => array( 'https://example.test/', 'https://example.test/fr/' ),
			)[ $args['fields'] ]
		);
	}

	private function use_wpml(): void {
		Filters\expectApplied( 'wpml_active_languages' )->andReturn(
			array(
				'en' => array( 'native_name' => 'English' ),
				'fr' => array( 'native_name' => 'Français' ),
			)
		);
		Filters\expectApplied( 'wpml_permalink' )->andReturnUsing(
			static fn ( string $url, string $code ) => 'en' === $code ? $url : "$url$code/"
		);
	}

	/**
	 * `/fr/` is a home page, not a page called "fr": it has no `/fr.md`.
	 *
	 * @testWith ["use_polylang"]
	 *           ["use_wpml"]
	 */
	public function test_the_home_of_a_language_has_no_md_suffix( string $use_plugin ): void {
		$this->$use_plugin();
		$this->assertSame( array( 'English', 'Français' ), array_column( Languages::all(), 'name' ) );
		$this->assertSame( 'https://example.test/fr/?output_format=md', Links::markdown_url( 'https://example.test/fr/' ) );
		$this->assertSame( 'https://example.test/fr/contact.md', Links::markdown_url( 'https://example.test/fr/contact/' ) );
	}

	/**
	 * A sale in one language changes the stock every translation shows.
	 */
	public function test_a_variation_change_purges_its_product_in_every_language(): void {
		Functions\when( 'pll_get_post_translations' )->justReturn(
			array(
				'en' => 7,
				'fr' => 8,
			)
		);
		Functions\when( 'wp_json_encode' )->justReturn( '' );
		Functions\when( 'get_post' )->alias(
			static function ( int $id ) {
				$post                    = Mockery::mock( WP_Post::class );
				$post->ID                = $id;
				$post->post_type         = 20 === $id ? 'product_variation' : 'product';
				$post->post_parent       = 20 === $id ? 7 : 0;
				$post->post_modified_gmt = "product $id";
				return $post;
			}
		);
		$deleted = array();
		Functions\when( 'delete_transient' )->alias(
			static function ( string $key ) use ( &$deleted ) {
				$deleted[] = $key;
				return true;
			}
		);

		$cache = new Cache( new Options() );
		$cache->purge_post( 7 );
		$cache->purge_post( 8 );
		$expected = $deleted;
		$deleted  = array();

		$cache->purge_product( 20 );
		$this->assertSame( $expected, $deleted );
	}
}
