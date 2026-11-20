<?php
/**
 * Content extraction and HTML clean-up before conversion.
 *
 * Page builders (Bricks, Oxygen and others) keep their content outside
 * `post_content`, so the only place it exists as HTML is the rendered page.
 * This class takes that page, picks the region that holds the content and
 * strips the chrome around it. The same clean-up runs on plain `the_content`
 * output, so both paths reach the converter in the same shape: embeds as
 * links, layout wrappers as plain blocks, ignore selectors removed.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM extension property names.

/**
 * Picks the content out of a rendered page and normalises HTML for conversion.
 */
final class Content_Extractor {

	/**
	 * Wrappers themes print around the post content. Used only when exactly one
	 * matches inside the page region, so a listing of excerpts is never mistaken
	 * for the content.
	 */
	private const CONTENT_WRAPPERS = array( '.wp-block-post-content', '.entry-content' );

	/**
	 * Page regions tried in order when no single content wrapper exists.
	 */
	private const PAGE_REGIONS = array( 'main', '[role=main]', 'article' );

	/**
	 * Page furniture that never belongs in the Markdown of a captured page.
	 */
	private const PAGE_CHROME = array(
		'header',
		'footer',
		'nav',
		'aside',
		'form',
		'button',
		'dialog',
		'noscript',
		'template',
		'#comments',
		'.comments-area',
		'.wp-block-comments',
		'.post-navigation',
		'.wp-block-post-navigation-link',
		'.skip-link',
		'[role=dialog]',
		'[aria-modal=true]',
		'[data-nosnippet]',
	);

	/**
	 * Tags that are always removed.
	 */
	private const ALWAYS_REMOVE = array( 'script', 'style', 'link', 'meta' );

	/**
	 * Layout containers with no Markdown meaning. They become plain `<div>`s so
	 * the converter separates them with blank lines instead of gluing the next
	 * heading to the previous block.
	 */
	private const BLOCK_CONTAINERS = array( 'figure', 'figcaption', 'section', 'article', 'main', 'details', 'summary', 'center', 'address', 'hgroup', 'fieldset' );

	/**
	 * Inline elements an image is often wrapped in (a link, a lazy-load span).
	 */
	private const INLINE_WRAPPERS = array( 'a', 'span', 'picture' );

	/**
	 * Options reader.
	 *
	 * @var Options
	 */
	private Options $options;

	/**
	 * Construct the extractor with a shared options reader.
	 *
	 * @param Options $options Plugin options.
	 */
	public function __construct( Options $options ) {
		$this->options = $options;
	}

	/**
	 * Parse a rendered page once, for has_noindex() and from_page().
	 *
	 * @param string $page_html Full HTML document as the visitor receives it.
	 */
	public function parse_page( string $page_html ): ?DOMDocument {
		return $this->load( $page_html, false );
	}

	/**
	 * Extract the content region of a parsed page, cleaned for conversion.
	 * Mutates the document.
	 *
	 * @param DOMDocument $document Page from parse_page().
	 * @param string      $title    Post title, removed when the page repeats it as an H1.
	 * @return string Cleaned HTML fragment, or '' when the page holds no text.
	 */
	public function from_page( DOMDocument $document, string $title ): string {
		$xpath  = new DOMXPath( $document );
		$region = $this->content_region( $xpath );
		if ( null === $region ) {
			return '';
		}

		$this->remove_selectors( $xpath, $region, self::PAGE_CHROME );
		$this->remove_repeated_title( $xpath, $region, $title );
		$this->normalise( $xpath, $region );

		$html = $this->inner_html( $region );
		return $this->has_text( $html ) ? $html : '';
	}

	/**
	 * Clean an HTML fragment (rendered post content) for conversion.
	 *
	 * @param string $html HTML fragment.
	 */
	public function clean( string $html ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}

		$document = $this->load( $html, true );
		if ( null === $document ) {
			return $html;
		}

		$xpath = new DOMXPath( $document );
		$body  = $document->getElementsByTagName( 'body' )->item( 0 );
		if ( ! $body instanceof DOMElement ) {
			return $html;
		}

		$this->normalise( $xpath, $body );
		return $this->inner_html( $body );
	}

	/**
	 * Whether a parsed page asks robots not to index it.
	 *
	 * @param DOMDocument $document Page from parse_page().
	 */
	public function has_noindex( DOMDocument $document ): bool {
		$xpath = new DOMXPath( $document );
		$metas = $xpath->query( '//meta[@name]' );
		if ( false === $metas ) {
			return false;
		}

		foreach ( $metas as $meta ) {
			if ( ! $meta instanceof DOMElement ) {
				continue;
			}
			$name = strtolower( $meta->getAttribute( 'name' ) );
			if ( in_array( $name, array( 'robots', 'googlebot' ), true ) && str_contains( strtolower( $meta->getAttribute( 'content' ) ), 'noindex' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an HTML fragment contains any visible text.
	 *
	 * @param string $html HTML fragment.
	 */
	public function has_text( string $html ): bool {
		return '' !== trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Shared clean-up: always-removed tags, ignore selectors from settings,
	 * embeds and media as links, layout containers as plain blocks.
	 *
	 * @param DOMXPath   $xpath XPath bound to the document.
	 * @param DOMElement $root  Element whose descendants are cleaned.
	 */
	private function normalise( DOMXPath $xpath, DOMElement $root ): void {
		$this->remove_selectors( $xpath, $root, array_merge( self::ALWAYS_REMOVE, $this->options->ignore_selectors() ) );
		$this->replace_iframes( $xpath, $root );
		$this->replace_media( $xpath, $root );
		$this->isolate_images( $xpath, $root );
		$this->flatten_containers( $xpath, $root );
	}

	/**
	 * The element that holds the content: a single content wrapper inside the
	 * page region, else the region itself, else the body.
	 *
	 * @param DOMXPath $xpath XPath bound to the page.
	 */
	private function content_region( DOMXPath $xpath ): ?DOMElement {
		$region = null;
		foreach ( self::PAGE_REGIONS as $selector ) {
			$region = $this->first( $xpath, '//' . $this->to_xpath( $selector ) );
			if ( null !== $region ) {
				break;
			}
		}

		$scope = $region ?? $this->first( $xpath, '//body' );
		if ( null === $scope ) {
			return null;
		}

		foreach ( self::CONTENT_WRAPPERS as $selector ) {
			$matches = $xpath->query( './/' . $this->to_xpath( $selector ), $scope );
			if ( false !== $matches && 1 === $matches->length && $matches->item( 0 ) instanceof DOMElement ) {
				return $matches->item( 0 );
			}
		}

		return $scope;
	}

	/**
	 * Remove the first H1 when it repeats the post title (the renderer prints
	 * its own).
	 *
	 * @param DOMXPath   $xpath  XPath bound to the document.
	 * @param DOMElement $region Content region.
	 * @param string     $title  Post title.
	 */
	private function remove_repeated_title( DOMXPath $xpath, DOMElement $region, string $title ): void {
		$heading = $this->first( $xpath, './/h1', $region );
		if ( null !== $heading && $this->same_text( $heading->textContent, $title ) ) {
			$heading->parentNode?->removeChild( $heading );
		}
	}

	/**
	 * Replace each iframe with a link to what it embeds.
	 *
	 * @param DOMXPath   $xpath XPath bound to the document.
	 * @param DOMElement $root  Scope.
	 */
	private function replace_iframes( DOMXPath $xpath, DOMElement $root ): void {
		foreach ( $this->all( $xpath, './/iframe', $root ) as $iframe ) {
			$url = $this->embed_url( $iframe->getAttribute( 'src' ) );
			if ( '' === $url ) {
				$iframe->parentNode?->removeChild( $iframe );
				continue;
			}
			$label = trim( $iframe->getAttribute( 'title' ) );
			$this->replace_with_link( $iframe, $url, '' !== $label ? $label : $url );
		}
	}

	/**
	 * Replace audio and video players with a link to the media file.
	 *
	 * @param DOMXPath   $xpath XPath bound to the document.
	 * @param DOMElement $root  Scope.
	 */
	private function replace_media( DOMXPath $xpath, DOMElement $root ): void {
		foreach ( $this->all( $xpath, './/audio | .//video', $root ) as $player ) {
			$src = trim( $player->getAttribute( 'src' ) );
			if ( '' === $src ) {
				$source = $this->first( $xpath, './/source[@src]', $player );
				$src    = null !== $source ? trim( $source->getAttribute( 'src' ) ) : '';
			}
			if ( '' === $src ) {
				$player->parentNode?->removeChild( $player );
				continue;
			}
			$file_name = basename( (string) wp_parse_url( $src, PHP_URL_PATH ) );
			$this->replace_with_link( $player, $src, '' !== $file_name ? $file_name : $src );
		}
	}

	/**
	 * Give each image that sits loose in a container its own paragraph, so its
	 * caption or the next block does not run into the Markdown image.
	 *
	 * @param DOMXPath   $xpath XPath bound to the document.
	 * @param DOMElement $root  Scope.
	 */
	private function isolate_images( DOMXPath $xpath, DOMElement $root ): void {
		foreach ( $this->all( $xpath, './/img', $root ) as $image ) {
			$node = $image;
			while ( $node->parentNode instanceof DOMElement && in_array( strtolower( $node->parentNode->nodeName ), self::INLINE_WRAPPERS, true ) ) {
				$node = $node->parentNode;
			}

			$parent   = $node->parentNode;
			$document = $node->ownerDocument;
			if ( ! $parent instanceof DOMElement || null === $document || ! in_array( strtolower( $parent->nodeName ), array_merge( self::BLOCK_CONTAINERS, array( 'div', 'body' ) ), true ) ) {
				continue;
			}

			$paragraph = $document->createElement( 'p' );
			$parent->replaceChild( $paragraph, $node );
			$paragraph->appendChild( $node );
		}
	}

	/**
	 * Turn layout containers into plain `<div>`s, keeping their children.
	 *
	 * @param DOMXPath   $xpath XPath bound to the document.
	 * @param DOMElement $root  Scope.
	 */
	private function flatten_containers( DOMXPath $xpath, DOMElement $root ): void {
		$query = implode( ' | ', array_map( static fn ( string $tag ) => './/' . $tag, self::BLOCK_CONTAINERS ) );
		foreach ( $this->all( $xpath, $query, $root ) as $container ) {
			$document = $container->ownerDocument;
			if ( null === $document ) {
				continue;
			}
			$div = $document->createElement( 'div' );
			while ( null !== $container->firstChild ) {
				$div->appendChild( $container->firstChild );
			}
			$container->parentNode?->replaceChild( $div, $container );
		}
	}

	/**
	 * Remove every element matching any of the selectors.
	 *
	 * @param DOMXPath   $xpath     XPath bound to the document.
	 * @param DOMElement $root      Scope.
	 * @param string[]   $selectors Simple CSS selectors.
	 */
	private function remove_selectors( DOMXPath $xpath, DOMElement $root, array $selectors ): void {
		foreach ( $selectors as $selector ) {
			$expression = $this->to_xpath( trim( $selector ) );
			if ( '' === $expression ) {
				continue;
			}
			foreach ( $this->all( $xpath, './/' . $expression, $root ) as $element ) {
				$element->parentNode?->removeChild( $element );
			}
		}
	}

	/**
	 * Translate a simple CSS selector to an XPath step.
	 *
	 * Supports a tag, `.class`, `#id` and `[attr]` / `[attr=value]`, combined
	 * (`div.notice`, `section#intro`). Anything else (descendant combinators,
	 * pseudo-classes) is ignored and returns ''.
	 *
	 * @param string $selector CSS selector.
	 */
	public function to_xpath( string $selector ): string {
		$pattern = '/^([a-z][a-z0-9-]*)?((?:[.#][a-z0-9_-]+|\[[a-z][a-z0-9_-]*(?:=["\']?[^"\'\]]*["\']?)?\])*)$/i';
		if ( '' === $selector || 1 !== preg_match( $pattern, $selector, $parts ) ) {
			return '';
		}

		$tag        = '' !== $parts[1] ? strtolower( $parts[1] ) : '*';
		$conditions = array();
		preg_match_all( '/([.#])([a-z0-9_-]+)|\[([a-z][a-z0-9_-]*)(?:=["\']?([^"\'\]]*)["\']?)?\]/i', $parts[2], $tokens, PREG_SET_ORDER );

		foreach ( $tokens as $token ) {
			if ( '.' === $token[1] ) {
				$conditions[] = sprintf( 'contains(concat(" ", normalize-space(@class), " "), " %s ")', $token[2] );
			} elseif ( '#' === $token[1] ) {
				$conditions[] = sprintf( '@id="%s"', $token[2] );
			} elseif ( isset( $token[4] ) ) {
				$conditions[] = sprintf( '@%s="%s"', strtolower( $token[3] ), str_replace( '"', '', $token[4] ) );
			} else {
				$conditions[] = '@' . strtolower( $token[3] );
			}
		}

		if ( '*' === $tag && array() === $conditions ) {
			return '';
		}

		return $tag . ( array() !== $conditions ? '[' . implode( ' and ', $conditions ) . ']' : '' );
	}

	/**
	 * Normalise an embed URL: YouTube's player URL becomes the watch URL.
	 *
	 * @param string $src Iframe src.
	 */
	private function embed_url( string $src ): string {
		$src = trim( $src );
		if ( str_starts_with( $src, '//' ) ) {
			$src = 'https:' . $src;
		}
		if ( 1 !== preg_match( '#^https?://#i', $src ) ) {
			return '';
		}
		if ( 1 === preg_match( '#^https?://(?:www\.)?youtube(?:-nocookie)?\.com/embed/([a-z0-9_-]+)#i', $src, $match ) ) {
			return 'https://www.youtube.com/watch?v=' . $match[1];
		}
		return $src;
	}

	/**
	 * Replace a node with a paragraph holding one link.
	 *
	 * @param DOMElement $node  Node to replace.
	 * @param string     $url   Link target.
	 * @param string     $label Link text.
	 */
	private function replace_with_link( DOMElement $node, string $url, string $label ): void {
		$document = $node->ownerDocument;
		if ( null === $document ) {
			return;
		}
		$paragraph = $document->createElement( 'p' );
		$link      = $document->createElement( 'a' );
		$link->setAttribute( 'href', $url );
		$link->appendChild( $document->createTextNode( $label ) );
		$paragraph->appendChild( $link );
		$node->parentNode?->replaceChild( $paragraph, $node );
	}

	/**
	 * Parse HTML into a DOM, as UTF-8.
	 *
	 * @param string $html     HTML document or fragment.
	 * @param bool   $fragment Whether to wrap the input in a body.
	 */
	private function load( string $html, bool $fragment ): ?DOMDocument {
		if ( '' === trim( $html ) || ! class_exists( DOMDocument::class ) ) {
			return null;
		}

		$source   = $fragment ? '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>' : $html;
		$document = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		// The XML declaration makes libxml read the input as UTF-8 whatever the page's meta says.
		$loaded = $document->loadHTML( '<?xml encoding="UTF-8">' . $source, LIBXML_NONET | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		return $loaded ? $document : null;
	}

	/**
	 * The serialised children of an element.
	 *
	 * @param DOMElement $element Element.
	 */
	private function inner_html( DOMElement $element ): string {
		$html = '';
		foreach ( $element->childNodes as $child ) {
			$html .= (string) $element->ownerDocument?->saveHTML( $child );
		}
		return $html;
	}

	/**
	 * Whether two strings carry the same visible text.
	 *
	 * @param string $a First text.
	 * @param string $b Second text.
	 */
	private function same_text( string $a, string $b ): bool {
		$normalise = static fn ( string $text ): string => strtolower( trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) );
		return '' !== $normalise( $b ) && $normalise( $a ) === $normalise( $b );
	}

	/**
	 * First element matching an XPath expression.
	 *
	 * @param DOMXPath     $xpath      XPath.
	 * @param string       $expression Expression.
	 * @param DOMNode|null $context    Context node.
	 */
	private function first( DOMXPath $xpath, string $expression, ?DOMNode $context = null ): ?DOMElement {
		$item = $this->all( $xpath, $expression, $context )[0] ?? null;
		return $item instanceof DOMElement ? $item : null;
	}

	/**
	 * Every element matching an XPath expression, as a static list (safe to
	 * mutate the document while iterating).
	 *
	 * @param DOMXPath     $xpath      XPath.
	 * @param string       $expression Expression.
	 * @param DOMNode|null $context    Context node.
	 * @return DOMElement[]
	 */
	private function all( DOMXPath $xpath, string $expression, ?DOMNode $context = null ): array {
		$nodes = null === $context ? $xpath->query( $expression ) : $xpath->query( $expression, $context );
		if ( false === $nodes ) {
			return array();
		}

		$elements = array();
		foreach ( $nodes as $node ) {
			if ( $node instanceof DOMElement ) {
				$elements[] = $node;
			}
		}
		return $elements;
	}
}
