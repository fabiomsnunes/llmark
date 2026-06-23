<?php
/**
 * Tests for response-header assembly and token estimation.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use Tokenwise\Headers;
use Tokenwise\Options;

/**
 * @covers \Tokenwise\Headers
 */
final class HeadersTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'get_option' )->justReturn( array() );
		Functions\when( 'apply_filters' )->returnArg( 2 );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_estimate_tokens_is_about_four_chars_each(): void {
		$this->assertSame( 0, Headers::estimate_tokens( '' ) );
		$this->assertSame( 1, Headers::estimate_tokens( 'abc' ) );
		$this->assertSame( 1, Headers::estimate_tokens( 'abcd' ) );
		$this->assertSame( 2, Headers::estimate_tokens( 'abcde' ) );
		$this->assertSame( 25, Headers::estimate_tokens( str_repeat( 'x', 100 ) ) );
	}

	public function test_core_headers_present(): void {
		$headers = ( new Headers( new Options() ) )->for_markdown(
			'https://example.test/post/',
			array(
				'markdown'        => "# Hi\n\nbody",
				'markdown_tokens' => 3,
				'original_tokens' => 40,
			)
		);

		$this->assertSame( 'text/markdown; charset=utf-8', $headers['Content-Type'] );
		$this->assertSame( 'nosniff', $headers['X-Content-Type-Options'] );
		$this->assertSame( 'Accept', $headers['Vary'] );
		$this->assertSame( '1', $headers['X-Tokenwise'] );
		$this->assertSame( '<https://example.test/post/>; rel="canonical"', $headers['Link'] );
		$this->assertSame( '3', $headers['x-markdown-tokens'] );
		$this->assertSame( '40', $headers['x-original-tokens'] );
	}

	public function test_token_headers_can_be_disabled(): void {
		Functions\when( 'get_option' )->justReturn( array( 'token_headers' => false ) );
		$headers = ( new Headers( new Options() ) )->for_markdown(
			'https://example.test/post/',
			array( 'markdown' => 'x' )
		);
		$this->assertArrayNotHasKey( 'x-markdown-tokens', $headers );
		$this->assertArrayNotHasKey( 'x-original-tokens', $headers );
	}

	public function test_no_canonical_link_without_url(): void {
		$headers = ( new Headers( new Options() ) )->for_markdown( '', array( 'markdown' => 'x' ) );
		$this->assertArrayNotHasKey( 'Link', $headers );
	}

	public function test_content_signal_added_when_filtered(): void {
		Functions\when( 'apply_filters' )->alias(
			static function ( string $hook, $value ) {
				return 'tokenwise_content_signal' === $hook ? 'ai-train=yes' : $value;
			}
		);
		$headers = ( new Headers( new Options() ) )->for_markdown( 'https://example.test/', array( 'markdown' => 'x' ) );
		$this->assertSame( 'ai-train=yes', $headers['Content-Signal'] );
	}
}
