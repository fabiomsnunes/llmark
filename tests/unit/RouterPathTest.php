<?php
/**
 * Tests for the security-critical `.md` path validation.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Tokenwise\Archive_Renderer;
use Tokenwise\Cache;
use Tokenwise\Converter;
use Tokenwise\Eligibility;
use Tokenwise\Frontmatter;
use Tokenwise\Headers;
use Tokenwise\Negotiator;
use Tokenwise\Options;
use Tokenwise\Renderer;
use Tokenwise\Router;
use Tokenwise\WooCommerce;

/**
 * @covers \Tokenwise\Router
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

	/**
	 * Invoke Router::validate_path() regardless of visibility.
	 *
	 * @param string $path Candidate path.
	 * @return string|null
	 */
	private function validate( string $path ): ?string {
		$options     = new Options();
		$renderer    = new Renderer( $options, new Converter( $options ), new Frontmatter() );
		$eligibility = new Eligibility( $options );
		$woocommerce = new WooCommerce( $options, new Converter( $options ), new Frontmatter() );
		$router      = new Router(
			$options,
			$eligibility,
			new Negotiator(),
			$renderer,
			new Headers( $options ),
			new Cache( $options ),
			new Archive_Renderer( $eligibility, $options, $woocommerce ),
			$woocommerce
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
