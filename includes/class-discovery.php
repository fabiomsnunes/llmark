<?php
/**
 * Discovery hints: tell agents where the Markdown twin lives.
 *
 * On eligible posts and archives we emit both a `<link rel="alternate"
 * type="text/markdown">` in the head and the RFC 8288 `Link:` HTTP header (so
 * HEAD requests and non-HTML responses advertise it too). This is the same
 * `rel=alternate` family as RSS and hreflang, on the format axis.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Emits the Markdown discovery hints.
 */
final class Discovery {

	/**
	 * Eligibility gate.
	 *
	 * @var Eligibility
	 */
	private Eligibility $eligibility;

	/**
	 * Archive renderer, which knows the Markdown URL of the current archive.
	 *
	 * @var Archive_Renderer
	 */
	private Archive_Renderer $archive_renderer;

	/**
	 * Construct discovery with its collaborators.
	 *
	 * @param Eligibility      $eligibility      Eligibility gate.
	 * @param Archive_Renderer $archive_renderer Archive renderer.
	 */
	public function __construct( Eligibility $eligibility, Archive_Renderer $archive_renderer ) {
		$this->eligibility      = $eligibility;
		$this->archive_renderer = $archive_renderer;
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'render_link_tag' ) );
		add_action( 'template_redirect', array( $this, 'send_link_header' ), 20 );
	}

	/**
	 * Echo the `<link rel="alternate">` head tag on eligible views.
	 */
	public function render_link_tag(): void {
		$url = $this->markdown_url_for_current();
		if ( '' === $url ) {
			return;
		}

		printf(
			'<link rel="alternate" type="text/markdown" href="%s" />' . "\n",
			esc_url( $url )
		);
	}

	/**
	 * Send the `Link` header on eligible HTML responses.
	 */
	public function send_link_header(): void {
		if ( headers_sent() ) {
			return;
		}

		$url = $this->markdown_url_for_current();
		if ( '' === $url ) {
			return;
		}

		// esc_url_raw, not esc_url: an HTTP header is not HTML, so the URL must
		// not be entity-encoded (which would mangle `&` in query strings).
		header( 'Link: <' . esc_url_raw( $url ) . '>; rel="alternate"; type="text/markdown"', false );
	}

	/**
	 * The Markdown URL of the current post or archive, or '' when not eligible.
	 */
	private function markdown_url_for_current(): string {
		if ( is_category() || is_tag() || is_tax() || is_post_type_archive() ) {
			return $this->eligibility->is_archive_eligible( $this->archive_renderer->queried_archive() )
				? $this->archive_renderer->markdown_url( max( 1, (int) get_query_var( 'paged' ) ) )
				: '';
		}
		if ( ! is_singular() ) {
			return '';
		}

		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || ! $this->eligibility->is_eligible( $post ) ) {
			return '';
		}

		return Links::markdown_url( (string) get_permalink( $post ) );
	}
}
