<?php
/**
 * Tests for the Markdown URL helper.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use LLMark\Links;

/**
 * @covers \LLMark\Links
 */
final class LinksTest extends TestCase {

	private string $home = 'https://example.test';

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'get_current_blog_id' )->justReturn( 1 );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'home_url' )->alias( fn ( string $path = '' ) => $this->home . $path );
		Functions\when( 'untrailingslashit' )->alias( static fn ( string $s ) => rtrim( $s, '/' ) );
		Functions\when( 'add_query_arg' )->alias(
			static function ( string $key, string $value, string $url ) {
				$glue = str_contains( $url, '?' ) ? '&' : '?';
				return $url . $glue . $key . '=' . $value;
			}
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function with_permalinks( bool $pretty ): void {
		Functions\when( 'get_option' )->alias(
			static fn ( string $name, $default_value = false ) => 'permalink_structure' === $name ? ( $pretty ? '/%postname%/' : '' ) : $default_value
		);
	}

	public function test_pretty_permalink_gets_md_suffix(): void {
		$this->with_permalinks( true );
		$this->assertSame(
			'https://example.test/hello-world.md',
			Links::markdown_url( 'https://example.test/hello-world/' )
		);
	}

	public function test_site_root_gets_query_arg_even_with_pretty_permalinks(): void {
		$this->with_permalinks( true );
		$this->assertSame( 'https://example.test/?output_format=md', Links::markdown_url( 'https://example.test/' ) );
		$this->assertSame( 'https://example.test?output_format=md', Links::markdown_url( 'https://example.test' ) );
	}

	public function test_subdirectory_install_root_gets_query_arg(): void {
		$this->home = 'https://example.test/wp';
		$this->with_permalinks( true );
		$this->assertSame( 'https://example.test/wp/?output_format=md', Links::markdown_url( 'https://example.test/wp/' ) );
		$this->assertSame( 'https://example.test/wp/about.md', Links::markdown_url( 'https://example.test/wp/about/' ) );
	}

	public function test_plain_permalink_gets_query_arg(): void {
		$this->with_permalinks( false );
		$this->assertSame(
			'https://example.test/?p=42&output_format=md',
			Links::markdown_url( 'https://example.test/?p=42' )
		);
	}

	public function test_query_string_is_preserved_after_suffix(): void {
		$this->with_permalinks( true );
		$this->assertSame(
			'https://example.test/post.md?utm=x',
			Links::markdown_url( 'https://example.test/post/?utm=x' )
		);
	}

	public function test_fragment_is_preserved_after_suffix(): void {
		$this->with_permalinks( true );
		$this->assertSame(
			'https://example.test/post.md#section',
			Links::markdown_url( 'https://example.test/post/#section' )
		);
	}

	public function test_empty_permalink_returns_empty(): void {
		$this->with_permalinks( true );
		$this->assertSame( '', Links::markdown_url( '' ) );
	}
}
