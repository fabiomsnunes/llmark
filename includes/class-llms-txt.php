<?php
/**
 * The optional `/llms.txt` discovery index (default OFF), one per language on
 * WPML and Polylang sites (`/fr/llms.txt`).
 *
 * Emits an llmstxt.org-style file: an H1 site name, a blockquote summary, then
 * per-post-type sections listing eligible published entries by their Markdown
 * URL. Honest framing — it's a low-cost hedge, not a ranking lever.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Serves `/llms.txt`.
 */
final class Llms_Txt {

	private const TRANSIENT_PREFIX = 'llmark_llms_';
	private const MAX_PER_TYPE     = 100;

	/**
	 * Options reader.
	 *
	 * @var Options
	 */
	private Options $options;

	/**
	 * Eligibility gate.
	 *
	 * @var Eligibility
	 */
	private Eligibility $eligibility;

	/**
	 * Construct the llms.txt handler.
	 *
	 * @param Options     $options     Plugin options.
	 * @param Eligibility $eligibility Eligibility gate.
	 */
	public function __construct( Options $options, Eligibility $eligibility ) {
		$this->options     = $options;
		$this->eligibility = $eligibility;
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_serve' ), 0 );
	}

	/**
	 * Serve `/llms.txt` when enabled and the path matches.
	 */
	public function maybe_serve(): void {
		if ( ! $this->options->llms_txt_enabled() || ! $this->is_llms_request() ) {
			return;
		}

		$body = $this->cached_body();

		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		status_header( 200 );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain llms.txt body.
		exit;
	}

	/**
	 * Whether the current request is for `llms.txt` at the home of a language.
	 */
	private function is_llms_request(): bool {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return false;
		}
		$uri  = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		return 'llms.txt' === basename( $path ) && Languages::is_home( dirname( $path ) );
	}

	/**
	 * The cached llms.txt body, rendered on first request.
	 */
	private function cached_body(): string {
		$key    = self::TRANSIENT_PREFIX . md5( VERSION . '|' . get_current_blog_id() . '|' . get_locale() . '|' . $this->options->hash() . '|' . $this->generation() . '|' . Cache::version( null ) );
		$cached = get_transient( $key );
		if ( is_string( $cached ) ) {
			return $cached;
		}

		$body = $this->build_body();
		set_transient( $key, $body, DAY_IN_SECONDS );
		return $body;
	}

	/**
	 * Build the llms.txt body.
	 */
	private function build_body(): string {
		$lines = array( '# ' . wp_strip_all_tags( (string) get_bloginfo( 'name' ) ) );

		$tagline = wp_strip_all_tags( (string) get_bloginfo( 'description' ) );
		if ( '' !== trim( $tagline ) ) {
			$lines[] = '';
			$lines[] = '> ' . $tagline;
		}

		foreach ( $this->options->enabled_post_types() as $post_type ) {
			$section = $this->section_for_type( $post_type );
			if ( array() !== $section ) {
				$lines[] = '';
				$lines   = array_merge( $lines, $section );
			}
		}

		$languages = $this->other_languages();
		if ( array() !== $languages ) {
			$lines = array_merge( $lines, array( '', '## Languages' ), $languages );
		}

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Links to the `llms.txt` of every other language with a URL of its own.
	 *
	 * @return string[]
	 */
	private function other_languages(): array {
		$links = array();
		foreach ( Languages::all() as $code => $language ) {
			$home = trailingslashit( $language['url'] );
			if ( Languages::current() !== $code && ! str_contains( $home, '?' ) ) {
				$links[] = '- [' . Links::escape_link_text( $language['name'] ) . '](' . $home . 'llms.txt)';
			}
		}
		return $links;
	}

	/**
	 * One `## Type` section listing eligible published entries.
	 *
	 * @param string $post_type Post type slug.
	 * @return string[] Section lines, or empty when nothing eligible.
	 */
	private function section_for_type( string $post_type ): array {
		$object = get_post_type_object( $post_type );
		if ( null === $object ) {
			return array();
		}

		$query = new WP_Query(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'publish',
				'posts_per_page'         => self::MAX_PER_TYPE,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);

		$entries = array();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post || ! $this->eligibility->is_eligible( $post ) ) {
				continue;
			}
			$title     = Links::escape_link_text( wp_strip_all_tags( get_the_title( $post ) ) );
			$url       = Links::markdown_url( (string) get_permalink( $post ) );
			$entries[] = '- [' . $title . '](' . $url . ')';
		}

		if ( array() === $entries ) {
			return array();
		}

		$label = isset( $object->labels->name ) ? $object->labels->name : $post_type;
		return array_merge( array( '## ' . wp_strip_all_tags( (string) $label ) ), $entries );
	}

	/**
	 * The current cache generation (shared with the Markdown cache).
	 */
	private function generation(): int {
		return (int) get_option( 'llmark_cache_generation', 1 );
	}
}
