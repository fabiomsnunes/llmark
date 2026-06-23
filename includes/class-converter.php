<?php
/**
 * HTML → Markdown conversion.
 *
 * A thin, well-configured wrapper around the vendor-prefixed
 * `league/html-to-markdown`: ATX headings, GFM tables (the library ships a
 * `TableConverter` that just needs registering) and language-aware fenced code
 * (its `CodeConverter` already reads `language-*` classes). Falls back to plain
 * stripped text if the library is ever unavailable or throws.
 *
 * Operates on already-rendered post *content* — never the themed page. URL
 * absolutisation and lazy-load resolution happen upstream in the renderer.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise;

use Tokenwise\Vendor\League\HTMLToMarkdown\Converter\TableConverter;
use Tokenwise\Vendor\League\HTMLToMarkdown\HtmlConverter;

defined( 'ABSPATH' ) || exit;

/**
 * Markdown converter.
 *
 * Not `final` so tests can override the library-availability seam to exercise
 * the plain-text fallback path.
 */
class Converter {

	/**
	 * Tags always removed before conversion, regardless of settings.
	 */
	private const ALWAYS_REMOVE = array( 'script', 'style' );

	/**
	 * Options reader.
	 *
	 * @var Options
	 */
	private Options $options;

	/**
	 * Construct the converter with a shared options reader.
	 *
	 * @param Options $options Plugin options.
	 */
	public function __construct( Options $options ) {
		$this->options = $options;
	}

	/**
	 * Convert an HTML fragment to Markdown.
	 *
	 * @param string $html HTML fragment (rendered post content).
	 * @return string Markdown, or stripped plain text on fallback.
	 */
	public function convert( string $html ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}

		if ( ! $this->is_library_available() ) {
			return $this->fallback( $html );
		}

		try {
			// Build from the options array (not a pre-made Environment) so the
			// library applies its own defaults — e.g. bold_style/italic_style —
			// then register the table converter on its environment.
			$converter = new HtmlConverter( $this->config() );
			$converter->getEnvironment()->addConverter( new TableConverter() );
			$markdown = $converter->convert( $html );
		} catch ( \Throwable $e ) {
			return $this->fallback( $html );
		}

		return $this->normalise( $markdown );
	}

	/**
	 * Whether the bundled converter library is loadable. Overridable in tests.
	 */
	protected function is_library_available(): bool {
		return class_exists( HtmlConverter::class );
	}

	/**
	 * Library configuration.
	 *
	 * @return array<string,mixed>
	 */
	private function config(): array {
		return array(
			'header_style'            => 'atx',
			'strip_tags'              => false,
			'remove_nodes'            => implode( ' ', $this->nodes_to_remove() ),
			'hard_break'              => true,
			'use_autolinks'           => false,
			'strip_placeholder_links' => true,
		);
	}

	/**
	 * Tag names removed before conversion: the always-on safety set plus any
	 * bare-tag ignore selectors from settings (class/id selectors are handled
	 * upstream by the renderer, not here).
	 *
	 * @return string[]
	 */
	private function nodes_to_remove(): array {
		$tags = self::ALWAYS_REMOVE;
		foreach ( $this->options->ignore_selectors() as $selector ) {
			if ( 1 === preg_match( '/^[a-z][a-z0-9]*$/i', $selector ) ) {
				$tags[] = strtolower( $selector );
			}
		}
		return array_values( array_unique( $tags ) );
	}

	/**
	 * Collapse runaway blank lines and trim.
	 *
	 * @param string $markdown Raw converter output.
	 */
	private function normalise( string $markdown ): string {
		$markdown = preg_replace( "/\n{3,}/", "\n\n", $markdown ) ?? $markdown;
		return trim( $markdown ) . "\n";
	}

	/**
	 * Last-resort conversion when the library is unavailable or errors.
	 *
	 * @param string $html HTML fragment.
	 */
	private function fallback( string $html ): string {
		// Turn common block boundaries into newlines so paragraph structure
		// survives, then strip remaining tags WITHOUT collapsing line breaks.
		$spaced = preg_replace( '#</(?:p|div|li|h[1-6]|blockquote|tr|section|article)>#i', "$0\n\n", $html ) ?? $html;
		$spaced = preg_replace( '#<br\s*/?>#i', "\n", $spaced ) ?? $spaced;
		$text   = wp_strip_all_tags( $spaced, false );
		return $this->normalise( $text );
	}
}
