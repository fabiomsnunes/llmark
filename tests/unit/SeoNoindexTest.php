<?php
/**
 * Tests for the noindex settings read from the SEO plugins.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use LLMark\Seo_Noindex;
use WP_Post;
use WP_Term;

/**
 * @covers \LLMark\Seo_Noindex
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class SeoNoindexTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'get_option' )->justReturn( false );
		Functions\when( 'get_post_meta' )->justReturn( '' );
		Functions\when( 'get_term_meta' )->justReturn( '' );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function page(): WP_Post {
		$post            = Mockery::mock( WP_Post::class );
		$post->ID        = 7;
		$post->post_type = 'page';
		return $post;
	}

	private function category(): WP_Term {
		$term           = Mockery::mock( WP_Term::class );
		$term->term_id  = 3;
		$term->taxonomy = 'category';
		return $term;
	}

	/**
	 * @dataProvider rank_math_cases
	 *
	 * @param mixed               $choice   Robots saved on the item.
	 * @param array<string,mixed> $settings Rank Math settings.
	 * @param bool                $expected Whether the item is noindexed.
	 */
	public function test_rank_math( $choice, array $settings, bool $expected ): void {
		require_once dirname( __DIR__ ) . '/stubs/rank-math-helper.php';
		foreach ( array( 'pt_page', 'tax_category' ) as $type ) {
			\RankMath\Helper::$settings = array();
			foreach ( $settings as $key => $value ) {
				\RankMath\Helper::$settings[ 'titles.' . str_replace( '{type}', $type, $key ) ] = $value;
			}
			Functions\when( 'pt_page' === $type ? 'get_post_meta' : 'get_term_meta' )->alias(
				static fn ( int $id, string $key ) => 'rank_math_robots' === $key ? $choice : ''
			);
			$actual = 'pt_page' === $type
				? ( new Seo_Noindex() )->is_post_noindexed( $this->page() )
				: ( new Seo_Noindex() )->is_term_noindexed( $this->category() );
			$this->assertSame( $expected, $actual, $type );
		}
	}

	/**
	 * @return array<string,array{0:mixed,1:array<string,mixed>,2:bool}>
	 */
	public static function rank_math_cases(): array {
		$type_noindex = array(
			'{type}_custom_robots' => true,
			'{type}_robots'        => array( 'noindex' ),
		);
		return array(
			'item noindexed'                 => array( array( 'noindex' ), array(), true ),
			'type noindexed'                 => array( '', $type_noindex, true ),
			'type noindexed, item indexed'   => array( array( 'index' ), $type_noindex, false ),
			'type list saved but turned off' => array( '', array( '{type}_robots' => array( 'noindex' ) ), false ),
			'global noindex'                 => array( '', array( 'robots_global' => array( 'noindex' ) ), true ),
		);
	}

	/**
	 * @dataProvider seopress_cases
	 *
	 * @param string              $choice   Index setting saved on the post.
	 * @param array<string,mixed> $titles   SEOPress titles settings.
	 * @param string              $toggle   Whether the titles feature is on.
	 * @param bool                $expected Whether the post is noindexed.
	 */
	public function test_seopress( string $choice, array $titles, string $toggle, bool $expected ): void {
		Functions\when( 'seopress_get_toggle_option' )->justReturn( $toggle );
		Functions\when( 'get_option' )->justReturn( $titles );
		Functions\when( 'get_post_meta' )->alias(
			static fn ( int $id, string $key ) => '_seopress_robots_index' === $key ? $choice : ''
		);
		$this->assertSame( $expected, ( new Seo_Noindex() )->is_post_noindexed( $this->page() ) );
	}

	/**
	 * @return array<string,array{0:string,1:array<string,mixed>,2:string,3:bool}>
	 */
	public static function seopress_cases(): array {
		$type_noindex = array( 'seopress_titles_single_titles' => array( 'page' => array( 'noindex' => '1' ) ) );
		return array(
			'post noindexed'               => array( 'yes', array(), '1', true ),
			'type noindexed'               => array( '', $type_noindex, '1', true ),
			'type noindexed, post indexed' => array( 'index', $type_noindex, '1', false ),
			'whole site, post indexed'     => array( 'index', array( 'seopress_titles_noindex' => '1' ), '1', true ),
			'titles feature off'           => array( '', $type_noindex, '0', false ),
		);
	}

	public function test_yoast_term_choice_wins_over_its_taxonomy(): void {
		require_once dirname( __DIR__ ) . '/stubs/wpseo-options.php';
		\WPSEO_Options::$values = array( 'noindex-tax-category' => true );
		$seo                    = new Seo_Noindex();

		\WPSEO_Taxonomy_Meta::$noindex = 'default';
		$this->assertTrue( $seo->is_term_noindexed( $this->category() ) );
		\WPSEO_Taxonomy_Meta::$noindex = 'index';
		$this->assertFalse( $seo->is_term_noindexed( $this->category() ) );
	}

	/**
	 * AIOSEO's robots object keeps the last answer, so it must not be shared.
	 */
	public function test_aioseo_reads_its_robots_class_without_changing_it(): void {
		$robots = new class() {
			/** @var array<string,string> */
			protected $attributes = array( 'noindex' => '' );

			public function post( WP_Post $post ): void {
				$this->attributes['noindex'] = 'page' === $post->post_type ? 'noindex' : '';
			}

			public function noindex(): string {
				return $this->attributes['noindex'];
			}
		};
		Functions\when( 'aioseo' )->justReturn( (object) array( 'meta' => (object) array( 'robots' => $robots ) ) );

		$this->assertTrue( ( new Seo_Noindex() )->is_post_noindexed( $this->page() ) );
		$this->assertSame( '', $robots->noindex() );
	}
}
