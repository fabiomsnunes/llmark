<?php
/**
 * Tests for the security-critical `.md` path validation.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use LLMark\Archive_Renderer;
use LLMark\Cache;
use LLMark\Content_Extractor;
use LLMark\Converter;
use LLMark\Eligibility;
use LLMark\Frontmatter;
use LLMark\Headers;
use LLMark\Negotiator;
use LLMark\Options;
use LLMark\Renderer;
use LLMark\Router;
use LLMark\WooCommerce;

/**
 * @covers \LLMark\Router
 */
final class RouterPathTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'get_option' )->justReturn( array() );
		Functions\when( 'home_url' )->alias(
			static fn ( string $path = '' ) => 'https://example.test' . $path
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function router(): Router {
		$options     = new Options();
		$extractor   = new Content_Extractor( $options );
		$eligibility = new Eligibility( $options );
		$woocommerce = new WooCommerce( $options, new Converter( $options ), new Frontmatter(), $extractor );
		return new Router(
			$options,
			$eligibility,
			new Negotiator(),
			new Renderer( $options, new Converter( $options ), new Frontmatter(), $extractor ),
			new Headers( $options ),
			new Cache( $options ),
			new Archive_Renderer( $eligibility, $options, $woocommerce ),
			$woocommerce,
			$extractor
		);
	}

	private function wp_post( int $id, string $type ): \WP_Post {
		$post            = \Mockery::mock( \WP_Post::class );
		$post->ID        = $id;
		$post->post_type = $type;
		return $post;
	}

	public function test_markdown_is_served_after_access_restrictions(): void {
		$router = $this->router();
		$router->register();

		$this->assertSame( PHP_INT_MAX, has_action( 'template_redirect', array( $router, 'maybe_serve_markdown' ) ) );
	}

	public function test_requests_without_md_path_are_untouched(): void {
		$vars = array( 'pagename' => 'about' );
		$this->assertSame( $vars, $this->router()->resolve_md_route( $vars ) );
	}

	public function test_md_path_to_a_page_loads_the_page_query(): void {
		Functions\when( 'url_to_postid' )->justReturn( 12 );
		Functions\when( 'get_post' )->justReturn( $this->wp_post( 12, 'page' ) );
		$router = $this->router();

		$this->assertSame( array( 'page_id' => 12 ), $router->resolve_md_route( array( 'llmark_md' => 'about' ) ) );
		$this->assertFalse( $router->keep_md_url( 'https://example.test/about/' ) );
	}

	public function test_md_path_to_a_post_loads_its_post_type_query(): void {
		Functions\when( 'url_to_postid' )->justReturn( 30 );
		Functions\when( 'get_post' )->justReturn( $this->wp_post( 30, 'product' ) );

		$this->assertSame(
			array(
				'p'         => 30,
				'post_type' => 'product',
			),
			$this->router()->resolve_md_route( array( 'llmark_md' => 'product/hoodie' ) )
		);
	}

	public function test_posts_page_resolves_when_url_to_postid_does_not(): void {
		Functions\when( 'url_to_postid' )->justReturn( 0 );
		Functions\when( 'untrailingslashit' )->alias( static fn ( string $s ) => rtrim( $s, '/' ) );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.test/blog/' );
		Functions\when( 'get_option' )->alias(
			static fn ( string $name, $default_value = false ) => array(
				'show_on_front'  => 'page',
				'page_for_posts' => '124',
			)[ $name ] ?? array()
		);
		Functions\when( 'get_post' )->justReturn( $this->wp_post( 124, 'page' ) );

		$this->assertSame( array( 'page_id' => 124 ), $this->router()->resolve_md_route( array( 'llmark_md' => 'blog' ) ) );
	}

	public function test_paged_md_path_keeps_the_page_number(): void {
		Functions\when( 'url_to_postid' )->justReturn( 124 );
		Functions\when( 'get_post' )->justReturn( $this->wp_post( 124, 'page' ) );

		$this->assertSame(
			array(
				'page_id' => 124,
				'paged'   => 3,
			),
			$this->router()->resolve_md_route( array( 'llmark_md' => 'blog/page/3' ) )
		);
	}

	public function test_unresolvable_md_path_is_a_404_and_keeps_canonical_redirects(): void {
		Functions\when( 'url_to_postid' )->justReturn( 0 );
		$router = $this->router();

		$this->assertSame( array( 'error' => '404' ), $router->resolve_md_route( array( 'llmark_md' => 'nothing-here' ) ) );
		$this->assertSame( 'https://example.test/x/', $router->keep_md_url( 'https://example.test/x/' ) );
	}

	public function test_output_format_on_the_home_url_loads_a_static_front_page(): void {
		Functions\when( 'get_option' )->alias(
			static fn ( string $name, $default_value = false ) => array(
				'show_on_front' => 'page',
				'page_on_front' => '2',
			)[ $name ] ?? array()
		);

		$this->assertSame(
			array(
				'output_format' => 'md',
				'page_id'       => 2,
			),
			$this->router()->resolve_md_route( array( 'output_format' => 'md' ) )
		);
	}

	public function test_output_format_on_the_home_url_keeps_a_posts_front_page(): void {
		Functions\when( 'get_option' )->alias(
			static fn ( string $name, $default_value = false ) => 'show_on_front' === $name ? 'posts' : array()
		);

		$this->assertSame( array( 'output_format' => 'md' ), $this->router()->resolve_md_route( array( 'output_format' => 'md' ) ) );
	}

	public function test_traversal_md_path_is_a_404(): void {
		$this->assertSame( array( 'error' => '404' ), $this->router()->resolve_md_route( array( 'llmark_md' => '../wp-config' ) ) );
	}

	/**
	 * @dataProvider trailing_slash_cases
	 */
	public function test_trailing_slash_is_removed_on_the_same_site( string $request_uri, ?string $expected ): void {
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		$method = new ReflectionMethod( Router::class, 'without_trailing_slash' );
		$method->setAccessible( true );
		$this->assertSame( $expected, $method->invoke( $this->router(), $request_uri ) );
	}

	/**
	 * @return array<string,array{0:string,1:string|null}>
	 */
	public static function trailing_slash_cases(): array {
		return array(
			'trailing slash'      => array( '/product/x.md/', 'https://example.test/product/x.md' ),
			'query string kept'   => array( '/x.md/?a=1&b=x%20y', 'https://example.test/x.md?a=1&b=x%20y' ),
			'repeated slashes'    => array( '/x.md//', 'https://example.test/x.md' ),
			'another host'        => array( '//evil.test/x.md/', 'https://example.test/evil.test/x.md' ),
			'already without it'  => array( '/x.md', null ),
			'slash in query only' => array( '/x.md?next=/y.md/', null ),
		);
	}

	/**
	 * Invoke Router::validate_path() regardless of visibility.
	 *
	 * @param string $path Candidate path.
	 * @return string|null
	 */
	private function validate( string $path ): ?string {
		$options     = new Options();
		$renderer    = new Renderer( $options, new Converter( $options ), new Frontmatter(), new Content_Extractor( $options ) );
		$eligibility = new Eligibility( $options );
		$woocommerce = new WooCommerce( $options, new Converter( $options ), new Frontmatter(), new Content_Extractor( $options ) );
		$router      = new Router(
			$options,
			$eligibility,
			new Negotiator(),
			$renderer,
			new Headers( $options ),
			new Cache( $options ),
			new Archive_Renderer( $eligibility, $options, $woocommerce ),
			$woocommerce,
			new Content_Extractor( $options )
		);

		$method = new ReflectionMethod( Router::class, 'validate_path' );
		$method->setAccessible( true );
		return $method->invoke( $router, $path );
	}

	public function test_simple_path_resolves(): void {
		$this->assertSame( 'https://example.test/sample-page', $this->validate( 'sample-page' ) );
	}

	public function test_nested_path_resolves(): void {
		$this->assertSame( 'https://example.test/parent/child', $this->validate( 'parent/child' ) );
	}

	public function test_plain_traversal_rejected(): void {
		$this->assertNull( $this->validate( '../../etc/passwd' ) );
	}

	public function test_encoded_traversal_rejected(): void {
		$this->assertNull( $this->validate( 'foo/..%2f..%2fbar' ) );
	}

	public function test_null_byte_rejected(): void {
		$this->assertNull( $this->validate( 'foo%00bar' ) );
	}

	public function test_overlong_path_rejected(): void {
		$this->assertNull( $this->validate( str_repeat( 'a', 2049 ) ) );
	}
}
