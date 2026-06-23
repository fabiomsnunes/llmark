<?php
/**
 * Tests for the edge-conversion diagnostic classifier.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use Tokenwise\Diagnostic;
use Tokenwise\Options;

/**
 * @covers \Tokenwise\Diagnostic
 */
final class DiagnosticTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		Functions\when( '__' )->returnArg();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		Mockery::close();
		parent::tearDown();
	}

	private function diagnostic(): Diagnostic {
		return new Diagnostic( new Options() );
	}

	/**
	 * Stub the HTTP layer for a successful response with the given headers.
	 *
	 * @param array<string,string> $headers Header name (lowercase) => value.
	 */
	private function stub_response( array $headers ): void {
		Functions\when( 'wp_remote_get' )->justReturn( array( 'headers' => $headers ) );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_retrieve_header' )->alias(
			static fn ( $response, $name ) => $response['headers'][ $name ] ?? ''
		);
	}

	public function test_markdown_with_marker_is_ours(): void {
		$this->stub_response(
			array(
				'content-type' => 'text/markdown; charset=utf-8',
				'x-tokenwise'  => '1',
			)
		);

		$result = $this->diagnostic()->check( 'https://example.test/' );

		$this->assertSame( 'ours', $result['state'] );
		$this->assertNotSame( '', $result['message'] );
	}

	public function test_markdown_without_marker_is_edge(): void {
		$this->stub_response( array( 'content-type' => 'text/markdown' ) );

		$result = $this->diagnostic()->check( 'https://example.test/' );

		$this->assertSame( 'edge', $result['state'] );
	}

	public function test_markdown_with_empty_marker_is_edge(): void {
		$this->stub_response(
			array(
				'content-type' => 'text/markdown',
				'x-tokenwise'  => '',
			)
		);

		$result = $this->diagnostic()->check( 'https://example.test/' );

		$this->assertSame( 'edge', $result['state'] );
	}

	public function test_html_response_is_none(): void {
		$this->stub_response( array( 'content-type' => 'text/html; charset=utf-8' ) );

		$result = $this->diagnostic()->check( 'https://example.test/' );

		$this->assertSame( 'none', $result['state'] );
	}

	public function test_missing_content_type_is_none(): void {
		$this->stub_response( array() );

		$result = $this->diagnostic()->check( 'https://example.test/' );

		$this->assertSame( 'none', $result['state'] );
	}

	public function test_wp_error_is_error(): void {
		Functions\when( 'wp_remote_get' )->justReturn( Mockery::mock( 'WP_Error' ) );
		Functions\when( 'is_wp_error' )->justReturn( true );

		$result = $this->diagnostic()->check( 'https://example.test/' );

		$this->assertSame( 'error', $result['state'] );
		$this->assertNotSame( '', $result['message'] );
	}
}
