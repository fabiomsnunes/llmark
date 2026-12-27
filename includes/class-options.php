<?php
/**
 * Centralised access to the plugin's single options row.
 *
 * One option key (`llmark_settings`) holds the whole configuration array.
 * The admin Settings screen writes it; every component reads it through here so
 * defaults and types live in exactly one place.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

defined( 'ABSPATH' ) || exit;

/**
 * Typed reader for the plugin settings.
 */
final class Options {

	public const OPTION_KEY = 'llmark_settings';

	/**
	 * Default configuration. Also the schema for sanitisation on save.
	 *
	 * Stores get their products by default. A saved settings row always carries
	 * its own post types, so this never overrides the site owner's choice.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'enabled_post_types' => class_exists( 'WooCommerce' ) ? array( 'post', 'page', 'product' ) : array( 'post', 'page' ),
			'ignore_selectors'   => array( 'nav', 'header', 'footer', 'form', 'script', 'style' ),
			'respect_noindex'    => true,
			'accept_negotiation' => true,
			'llms_txt'           => false,
			'frontmatter'        => true,
			'token_headers'      => true,
			'archives'           => true,
			'woocommerce'        => true,
		);
	}

	/**
	 * The merged settings array (stored values over defaults).
	 *
	 * @return array<string,mixed>
	 */
	public function all(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::defaults(), $stored );
	}

	/**
	 * Fetch a single setting by key.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $fallback Returned when the key is unknown.
	 * @return mixed
	 */
	public function get( string $key, $fallback = null ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Post types eligible for Markdown serving.
	 *
	 * @return string[]
	 */
	public function enabled_post_types(): array {
		$types = $this->get( 'enabled_post_types', array() );
		return is_array( $types ) ? array_values( array_filter( array_map( 'strval', $types ) ) ) : array();
	}

	/**
	 * CSS-ish element selectors stripped before conversion.
	 *
	 * @return string[]
	 */
	public function ignore_selectors(): array {
		$selectors = $this->get( 'ignore_selectors', array() );
		return is_array( $selectors ) ? array_values( array_filter( array_map( 'strval', $selectors ) ) ) : array();
	}

	/**
	 * Whether the soft `noindex` gate is honoured.
	 */
	public function respect_noindex(): bool {
		return (bool) $this->get( 'respect_noindex', true );
	}

	/**
	 * Whether `Accept: text/markdown` negotiation is active.
	 */
	public function accept_negotiation(): bool {
		return (bool) $this->get( 'accept_negotiation', true );
	}

	/**
	 * Whether the `/llms.txt` route is served.
	 */
	public function llms_txt_enabled(): bool {
		return (bool) $this->get( 'llms_txt', false );
	}

	/**
	 * Whether YAML frontmatter is prepended to Markdown output.
	 */
	public function frontmatter_enabled(): bool {
		return (bool) $this->get( 'frontmatter', true );
	}

	/**
	 * Whether the `x-markdown-tokens` / `x-original-tokens` headers are sent.
	 */
	public function token_headers_enabled(): bool {
		return (bool) $this->get( 'token_headers', true );
	}

	/**
	 * Whether non-singular archives are served as Markdown link-lists.
	 */
	public function archives_enabled(): bool {
		return (bool) $this->get( 'archives', true );
	}

	/**
	 * Whether WooCommerce products get the data-layer Markdown renderer.
	 */
	public function woocommerce_enabled(): bool {
		return (bool) $this->get( 'woocommerce', true );
	}

	/**
	 * A stable hash of the options, folded into cache keys so a settings
	 * change implicitly invalidates previously-rendered Markdown.
	 */
	public function hash(): string {
		return md5( (string) wp_json_encode( $this->all() ) );
	}
}
