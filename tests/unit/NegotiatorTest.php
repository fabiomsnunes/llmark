<?php
/**
 * Tests for the RFC 7231 Accept-header negotiator.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tokenwise\Negotiator;

/**
 * @covers \Tokenwise\Negotiator
 */
final class NegotiatorTest extends TestCase {

	private Negotiator $negotiator;

	protected function setUp(): void {
		parent::setUp();
		$this->negotiator = new Negotiator();
	}

	/**
	 * @dataProvider accept_headers
	 */
	public function test_prefers_markdown( string $accept, bool $expected, string $message ): void {
		$this->assertSame(
			$expected,
			$this->negotiator->prefers_markdown( $accept ),
			$message
		);
	}

	/**
	 * @return array<string,array{0:string,1:bool,2:string}>
	 */
	public static function accept_headers(): array {
		return array(
			'bare markdown (coding agent default)'  => array( 'text/markdown', true, 'A lone text/markdown should win.' ),
			'markdown over weighted html'           => array( 'text/markdown, text/html;q=0.8', true, 'Higher-q markdown beats html.' ),
			'markdown with explicit q=1'            => array( 'text/markdown;q=1.0, text/html;q=0.9', true, 'q=1 markdown beats q=0.9 html.' ),
			'real browser Accept'                   => array( 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8', false, 'Browsers must get HTML.' ),
			'html and markdown equal (tie -> html)' => array( 'text/markdown,text/html', false, 'Exact tie defaults to HTML.' ),
			'curl wildcard only (*/*)'              => array( '*/*', false, 'A bare */* must not trigger Markdown.' ),
			'markdown refused via q=0'              => array( 'text/html, text/markdown;q=0', false, 'q=0 is an explicit refusal.' ),
			'markdown q=0 alone'                    => array( 'text/markdown;q=0', false, 'q=0 markdown is never served.' ),
			'markdown beats html via wildcard'      => array( 'text/markdown, */*;q=0.1', true, 'Exact markdown beats wildcard html.' ),
			'html exact beats markdown wildcard'    => array( 'text/html, text/markdown;q=0.5', false, 'Lower-q markdown loses to html.' ),
			'text wildcard tie -> html'             => array( 'text/*', false, 'text/* matches both equally; default HTML.' ),
			'empty header'                          => array( '', false, 'No header means HTML.' ),
			'whitespace only'                       => array( '   ', false, 'Whitespace header means HTML.' ),
			'malformed entry ignored'               => array( 'garbage, text/markdown', true, 'Malformed ranges are skipped.' ),
			'uppercase media type normalised'       => array( 'TEXT/MARKDOWN', true, 'Media types are case-insensitive.' ),
			'invalid q ignored (defaults to 1.0)'   => array( 'text/markdown;q=abc', true, 'A malformed q is ignored, keeping the default weight.' ),
		);
	}

	public function test_q_above_one_clamps_to_one(): void {
		// Both exact and both clamp to 1.0 -> tie -> HTML.
		$this->assertFalse( $this->negotiator->prefers_markdown( 'text/markdown;q=5, text/html' ) );
		// Markdown exact q=1 vs html weighted -> markdown.
		$this->assertTrue( $this->negotiator->prefers_markdown( 'text/markdown;q=5, text/html;q=0.4' ) );
	}
}
