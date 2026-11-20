<?php
/**
 * Renderer URL-absolutising tests.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use LLMark\Content_Extractor;
use LLMark\Converter;
use LLMark\Frontmatter;
use LLMark\Options;
use LLMark\Renderer;

/**
 * @covers \LLMark\Renderer
 */
final class RendererTest extends TestCase {

	private ReflectionMethod $absolutise;
	private Renderer $renderer;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'get_option' )->justReturn( array() );
		Functions\when( 'home_url' )->alias(
			static fn ( string $path = '' ) => 'https://site.test' . $path
		);

		$options        = new Options();
		$this->renderer = new Renderer( $options, new Converter( $options ), new Frontmatter(), new Content_Extractor( $options ) );

		$this->absolutise = new ReflectionMethod( Renderer::class, 'absolutise' );
		$this->absolutise->setAccessible( true );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * @param string $input    URL to absolutise.
	 * @param string $expected Expected result.
	 *
	 * @dataProvider already_absolute_urls
	 */
	public function test_already_absolute_urls_are_left_untouched( string $input, string $expected ): void {
		$this->assertSame( $expected, $this->absolutise->invoke( $this->renderer, $input ) );
	}

	/**
	 * URLs that must pass through unchanged. The `#fragment` case is the
	 * regression guard: a `#` literal in the matcher once collided with the
	 * regex delimiter and broke absolutising for every URL.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function already_absolute_urls(): array {
		return array(
			'https with query'  => array( 'https://example.com/x?a=1&b=2', 'https://example.com/x?a=1&b=2' ),
			'http'              => array( 'http://example.com', 'http://example.com' ),
			'protocol-relative' => array( '//cdn.example.com/a.png', '//cdn.example.com/a.png' ),
			'fragment'          => array( '#section', '#section' ),
			'mailto'            => array( 'mailto:a@b.com', 'mailto:a@b.com' ),
			'tel'               => array( 'tel:+351123', 'tel:+351123' ),
		);
	}

	public function test_root_relative_url_is_made_absolute(): void {
		$this->assertSame( 'https://site.test/path', $this->absolutise->invoke( $this->renderer, '/path' ) );
	}

	public function test_bare_relative_url_gains_a_leading_slash(): void {
		$this->assertSame( 'https://site.test/path', $this->absolutise->invoke( $this->renderer, 'path' ) );
	}

	public function test_empty_url_is_returned_unchanged(): void {
		$this->assertSame( '', $this->absolutise->invoke( $this->renderer, '   ' ) );
	}
}
