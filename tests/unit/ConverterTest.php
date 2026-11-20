<?php
/**
 * Golden-file conversion tests plus the plain-text fallback.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use LLMark\Converter;
use LLMark\Options;

/**
 * A converter that pretends the bundled library is missing.
 */
final class FallbackOnlyConverter extends Converter {
	protected function is_library_available(): bool {
		return false;
	}
}

/**
 * @covers \LLMark\Converter
 */
final class ConverterTest extends TestCase {

	private Converter $converter;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		// Options reads get_option; return defaults.
		Functions\when( 'get_option' )->justReturn( array() );
		$this->converter = new Converter( new Options() );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_bundled_library_is_loadable(): void {
		$this->assertTrue( class_exists( \LLMark\Vendor\League\HTMLToMarkdown\HtmlConverter::class ) );
	}

	public function test_strikethrough_uses_gfm_tildes(): void {
		$this->assertSame(
			"Was ~~wrong~~ right.\n",
			$this->converter->convert( '<p>Was <del>wrong</del> right.</p>' )
		);
	}

	public function test_tags_without_markdown_equivalent_keep_their_text(): void {
		$this->assertSame(
			"H2O and Cmd+S\n",
			$this->converter->convert( '<p>H<sub>2</sub>O and <kbd>Cmd</kbd>+<kbd>S</kbd></p>' )
		);
	}

	public function test_ampersands_are_unescaped_unless_they_read_as_entities(): void {
		$this->assertSame(
			"Tom & Jerry, &amp;copy; and &lt;b&gt;\n",
			$this->converter->convert( '<p>Tom &amp; Jerry, &amp;copy; and &lt;b&gt;</p>' )
		);
	}

	public function test_builder_whitespace_is_collapsed(): void {
		$this->assertSame(
			"Intro text\n\n[Read more](#pricing)\n",
			$this->converter->convert( "<div> <p>Intro\u{00A0}text\u{200B}</p> </div>\n <div> \n </div><div><a href=\"#pricing\">   Read more  </a> </div>" )
		);
	}

	public function test_multibyte_characters_at_line_edges_survive(): void {
		$this->assertSame(
			"Et voilà\n\n¿Qué? «citation» Р\n",
			$this->converter->convert( "<p>Et voilà </p><div>    ¿Qué? «citation» Р\u{00A0}</div>" )
		);
	}

	public function test_stray_indentation_is_removed_outside_lists(): void {
		$this->assertSame(
			"Intro\n\nNot code\n",
			$this->converter->convert( '<p>Intro</p><div>      Not code</div>' )
		);
	}

	public function test_nested_list_indentation_is_kept(): void {
		$this->assertStringContainsString( '    - Nested', $this->converter->convert( '<ul><li>Top<ul><li>Nested</li></ul></li></ul>' ) );
	}

	public function test_code_keeps_brackets_and_entities(): void {
		$block = $this->converter->convert( '<pre><code>$vars[ self::KEY ] &amp;&amp; $f[ $i ]( $x );</code></pre>' );
		$this->assertStringContainsString( '$vars[ self::KEY ]', $block );
		$this->assertStringContainsString( '$f[ $i ]( $x )', $block );

		$inline = $this->converter->convert( '<p>Use <code>$a[ 0 ]</code> &amp; more</p>' );
		$this->assertStringContainsString( '`$a[ 0 ]`', $inline );
		$this->assertStringContainsString( ' & more', $inline );
	}

	public function test_code_blocks_keep_their_whitespace(): void {
		$this->assertStringContainsString( "a = 1;   \n", $this->converter->convert( "<pre><code>a = 1;   \nb = 2;</code></pre>" ) );
	}

	public function test_headings_use_atx_style(): void {
		$this->assertSame(
			"# Title\n",
			$this->converter->convert( '<h1>Title</h1>' )
		);
	}

	public function test_emphasis_and_links(): void {
		$this->assertSame(
			"Read **this** and *that* at [home](https://example.com).\n",
			$this->converter->convert( '<p>Read <strong>this</strong> and <em>that</em> at <a href="https://example.com">home</a>.</p>' )
		);
	}

	public function test_unordered_list(): void {
		$this->assertSame(
			"- One\n- Two\n",
			$this->converter->convert( '<ul><li>One</li><li>Two</li></ul>' )
		);
	}

	public function test_gfm_table(): void {
		$markdown = $this->converter->convert(
			'<table><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td>1</td><td>2</td></tr></tbody></table>'
		);
		$this->assertStringContainsString( '| A | B |', $markdown );
		$this->assertStringContainsString( '| 1 | 2 |', $markdown );
	}

	public function test_language_aware_fenced_code(): void {
		$markdown = $this->converter->convert(
			'<pre><code class="language-php">echo 1;</code></pre>'
		);
		$this->assertStringContainsString( '```php', $markdown );
		$this->assertStringContainsString( 'echo 1;', $markdown );
	}

	public function test_blockquote(): void {
		$this->assertSame(
			"> Quoted.\n",
			$this->converter->convert( '<blockquote><p>Quoted.</p></blockquote>' )
		);
	}

	public function test_scripts_and_styles_are_removed(): void {
		$markdown = $this->converter->convert(
			'<p>Keep</p><script>evil()</script><style>.x{}</style>'
		);
		$this->assertStringNotContainsString( 'evil', $markdown );
		$this->assertStringNotContainsString( '.x{}', $markdown );
		$this->assertStringContainsString( 'Keep', $markdown );
	}

	public function test_configured_ignore_tags_are_removed(): void {
		Functions\when( 'get_option' )->justReturn( array( 'ignore_selectors' => array( 'form', 'nav' ) ) );
		$converter = new Converter( new Options() );
		$markdown  = $converter->convert( '<p>Body</p><form><input></form><nav>menu</nav>' );
		$this->assertStringContainsString( 'Body', $markdown );
		$this->assertStringNotContainsString( 'menu', $markdown );
	}

	public function test_empty_input_returns_empty_string(): void {
		$this->assertSame( '', $this->converter->convert( '   ' ) );
	}

	public function test_fallback_strips_tags_when_library_unavailable(): void {
		Functions\when( 'wp_strip_all_tags' )->alias(
			static fn ( string $text ) => trim( llmark_test_strip_tags( $text ) )
		);
		$converter = new FallbackOnlyConverter( new Options() );
		$result    = $converter->convert( '<p>Hello <strong>world</strong></p>' );
		$this->assertStringContainsString( 'Hello', $result );
		$this->assertStringNotContainsString( '<', $result );
	}

	public function test_fallback_preserves_paragraph_boundaries(): void {
		Functions\when( 'wp_strip_all_tags' )->alias(
			static fn ( string $text ) => trim( llmark_test_strip_tags( $text ) )
		);
		$converter = new FallbackOnlyConverter( new Options() );
		$result    = $converter->convert( '<p>First para</p><p>Second para</p>' );
		$this->assertStringContainsString( "First para\n\nSecond para", $result );
	}
}

/**
 * Tiny stand-in for wp_strip_all_tags used by the fallback test.
 *
 * @param string $text Input.
 */
function llmark_test_strip_tags( string $text ): string {
	return preg_replace( '/<[^>]*>/', '', $text ) ?? $text;
}
