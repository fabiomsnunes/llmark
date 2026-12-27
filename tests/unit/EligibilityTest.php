<?php
/**
 * Tests for the eligibility gate across the visibility/indexability matrix.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use LLMark\Eligibility;
use LLMark\Options;
use WP_Post;

/**
 * @covers \LLMark\Eligibility
 */
final class EligibilityTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		// Default world: an eligible published post of an enabled type.
		Functions\when( 'is_post_publicly_viewable' )->justReturn( true );
		Functions\when( 'post_password_required' )->justReturn( false );
		Functions\when( 'get_option' )->alias(
			static function ( string $name, $default_value = false ) {
				return 'blog_public' === $name ? '1' : $default_value;
			}
		);
		Functions\when( 'get_post_meta' )->justReturn( '' );
		// apply_filters returns the value being filtered (2nd arg).
		Functions\when( 'apply_filters' )->returnArg( 2 );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		Mockery::close();
		parent::tearDown();
	}

	/**
	 * Build a stub post and make get_post() resolve it.
	 */
	private function make_post( string $post_type = 'post', int $id = 7 ): WP_Post {
		$post                = Mockery::mock( WP_Post::class );
		$post->ID            = $id;
		$post->post_type     = $post_type;
		$post->post_password = '';
		Functions\when( 'get_post' )->justReturn( $post );
		return $post;
	}

	private function eligibility(): Eligibility {
		return new Eligibility( new Options() );
	}

	public function test_published_enabled_post_is_eligible(): void {
		$this->make_post( 'post' );
		$this->assertTrue( $this->eligibility()->is_eligible( 7 ) );
	}

	public function test_disabled_post_type_is_ineligible(): void {
		$this->make_post( 'attachment' );
		$this->assertFalse( $this->eligibility()->is_eligible( 7 ) );
	}

	public function test_non_post_object_is_ineligible(): void {
		Functions\when( 'get_post' )->justReturn( null );
		$this->assertFalse( $this->eligibility()->is_eligible( 999 ) );
	}

	public function test_password_protected_is_ineligible(): void {
		Functions\when( 'post_password_required' )->justReturn( true );
		$this->make_post( 'page' );
		$this->assertFalse( $this->eligibility()->is_eligible( 7 ) );
	}

	public function test_password_protected_is_ineligible_after_the_password_was_entered(): void {
		$post                = $this->make_post( 'page' );
		$post->post_password = 'secret';
		$this->assertFalse( $this->eligibility()->is_eligible( 7 ) );
	}

	public function test_non_publicly_viewable_is_ineligible(): void {
		Functions\when( 'is_post_publicly_viewable' )->justReturn( false );
		$this->make_post( 'post' );
		$this->assertFalse( $this->eligibility()->is_eligible( 7 ) );
	}

	public function test_per_post_exclusion_meta_blocks(): void {
		Functions\when( 'get_post_meta' )->alias(
			static fn ( int $id, string $key, bool $single ) => Eligibility::EXCLUDE_META_KEY === $key ? '1' : ''
		);
		$this->make_post( 'post' );
		$this->assertFalse( $this->eligibility()->is_eligible( 7 ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_store_system_pages_are_ineligible(): void {
		$page_ids = array(
			'shop'      => 20,
			'cart'      => 21,
			'checkout'  => 22,
			'myaccount' => -1, // Page not set in WooCommerce.
		);
		Functions\when( 'wc_get_page_id' )->alias( static fn ( string $page ) => $page_ids[ $page ] );

		$this->make_post( 'page', 20 );
		$this->assertFalse( $this->eligibility()->is_eligible( 20 ) );
		$this->make_post( 'page', 21 );
		$this->assertFalse( $this->eligibility()->is_eligible( 21 ) );
		$this->make_post( 'page', 22 );
		$this->assertFalse( $this->eligibility()->is_eligible( 22 ) );
		$this->make_post( 'page', 23 );
		$this->assertTrue( $this->eligibility()->is_eligible( 23 ) );
	}

	public function test_site_wide_discourage_blocks(): void {
		Functions\when( 'get_option' )->alias(
			static fn ( string $n, $d = false ) => 'blog_public' === $n ? '0' : $d
		);
		$this->make_post( 'post' );
		$this->assertFalse( $this->eligibility()->is_eligible( 7 ) );
	}

	public function test_yoast_noindex_blocks(): void {
		Functions\when( 'get_post_meta' )->alias(
			static fn ( int $id, string $key, bool $single ) => '_yoast_wpseo_meta-robots-noindex' === $key ? '1' : ''
		);
		$this->make_post( 'post' );
		$this->assertFalse( $this->eligibility()->is_eligible( 7 ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @dataProvider yoast_type_noindex_cases
	 */
	public function test_yoast_post_type_noindex( string $post_setting, bool $type_noindexed, bool $expected ): void {
		require_once dirname( __DIR__ ) . '/stubs/wpseo-options.php';
		\WPSEO_Options::$values = array( 'noindex-page' => $type_noindexed );
		Functions\when( 'get_post_meta' )->alias(
			static fn ( int $id, string $key, bool $single ) => '_yoast_wpseo_meta-robots-noindex' === $key ? $post_setting : ''
		);
		$this->make_post( 'page' );
		$this->assertSame( $expected, $this->eligibility()->is_eligible( 7 ) );
	}

	/**
	 * @return array<string,array{0:string,1:bool,2:bool}>
	 */
	public static function yoast_type_noindex_cases(): array {
		return array(
			'type noindexed, post on default'      => array( '', true, false ),
			'type noindexed, post forced to index' => array( '2', true, true ),
			'type indexed, post on default'        => array( '0', false, true ),
			'type indexed, post noindexed'         => array( '1', false, false ),
		);
	}

	public function test_rank_math_noindex_blocks(): void {
		Functions\when( 'get_post_meta' )->alias(
			static fn ( int $id, string $key, bool $single ) => 'rank_math_robots' === $key ? array( 'noindex' ) : ''
		);
		$this->make_post( 'post' );
		$this->assertFalse( $this->eligibility()->is_eligible( 7 ) );
	}

	public function test_seopress_noindex_blocks(): void {
		Functions\when( 'get_post_meta' )->alias(
			static fn ( int $id, string $key, bool $single ) => '_seopress_robots_index' === $key ? 'yes' : ''
		);
		$this->make_post( 'post' );
		$this->assertFalse( $this->eligibility()->is_eligible( 7 ) );
	}

	public function test_aioseo_noindex_blocks(): void {
		require_once dirname( __DIR__ ) . '/stubs/aioseo-post.php';
		Functions\when( 'aioseo' )->justReturn( true );
		$aioseo_post                             = new \stdClass();
		$aioseo_post->robots_default             = false; // Custom robots in effect.
		$aioseo_post->robots_noindex             = true;
		\AIOSEO\Plugin\Common\Models\Post::$next = $aioseo_post;

		$this->make_post( 'post' );
		$this->assertFalse( $this->eligibility()->is_eligible( 7 ) );

		\AIOSEO\Plugin\Common\Models\Post::$next = null;
	}

	public function test_aioseo_default_robots_does_not_block(): void {
		require_once dirname( __DIR__ ) . '/stubs/aioseo-post.php';
		Functions\when( 'aioseo' )->justReturn( true );
		$aioseo_post                             = new \stdClass();
		$aioseo_post->robots_default             = true; // Site defaults — AIOSEO not forcing noindex.
		$aioseo_post->robots_noindex             = true;
		\AIOSEO\Plugin\Common\Models\Post::$next = $aioseo_post;

		$this->make_post( 'post' );
		$this->assertTrue( $this->eligibility()->is_eligible( 7 ) );

		\AIOSEO\Plugin\Common\Models\Post::$next = null;
	}

	public function test_respect_noindex_disabled_allows_noindexed_post(): void {
		// Options row turns the noindex gate off.
		Functions\when( 'get_option' )->alias(
			static function ( string $name, $default_value = false ) {
				if ( Options::OPTION_KEY === $name ) {
					return array( 'respect_noindex' => false );
				}
				return 'blog_public' === $name ? '0' : $default_value;
			}
		);
		Functions\when( 'get_post_meta' )->alias(
			static fn ( int $id, string $key, bool $single ) => '_yoast_wpseo_meta-robots-noindex' === $key ? '1' : ''
		);
		$this->make_post( 'post' );
		$this->assertTrue( $this->eligibility()->is_eligible( 7 ) );
	}

	public function test_filter_can_force_ineligible(): void {
		Functions\when( 'apply_filters' )->alias(
			static function ( string $hook, $value ) {
				return 'llmark_is_eligible' === $hook ? false : $value;
			}
		);
		$this->make_post( 'post' );
		$this->assertFalse( $this->eligibility()->is_eligible( 7 ) );
	}
}
