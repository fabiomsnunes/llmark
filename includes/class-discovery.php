<?php
/**
 * Discovery hints: tell agents where the Markdown twin lives.
 *
 * On eligible singular HTML responses we emit both a `<link rel="alternate"
 * type="text/markdown">` in the head and the RFC 8288 `Link:` HTTP header (so
 * HEAD requests and non-HTML responses advertise it too). This is the same
 * `rel=alternate` family as RSS and hreflang, on the format axis.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Emits the Markdown discovery hints.
 */
final class Discovery {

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
	 * Construct discovery with its collaborators.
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
		add_action( 'wp_head', array( $this, 'render_link_tag' ) );
		add_action( 'template_redirect', array( $this, 'send_link_header' ), 20 );
	}

	/**
	 * Echo the `<link rel="alternate">` head tag on eligible singular views.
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
	 * Send the `Link` header on eligible singular HTML responses.
	 */
	public function send_link_header(): void {
		if ( headers_sent() ) {
			return;
		}

		$url = $this->markdown_url_for_current();
		if ( '' === $url ) {
			return;
		}

		header( 'Link: <' . esc_url( $url ) . '>; rel="alternate"; type="text/markdown"', false );
	}

	/**
	 * The Markdown URL for the current singular view, or '' when not eligible.
	 */
	private function markdown_url_for_current(): string {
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
