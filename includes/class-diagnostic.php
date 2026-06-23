<?php
/**
 * Cloudflare edge-conversion diagnostic.
 *
 * Some hosts (notably Cloudflare's "Markdown for Agents") convert HTML to
 * Markdown at the edge. When that happens in front of Tokenwise the two layers
 * fight: the edge may rewrite our response, or convert pages we deliberately
 * withhold. This probe requests the site's own home URL with
 * `Accept: text/markdown` and reports who is actually answering, so the site
 * owner can disable our Accept negotiation if the edge already covers it.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise;

defined( 'ABSPATH' ) || exit;

/**
 * Detects whether Markdown is being served by us or by the edge.
 */
final class Diagnostic {

	public const RESULT_TRANSIENT = 'tokenwise_edge_check_result';
	public const ACTION           = 'tokenwise_edge_check';

	/**
	 * Options reader.
	 *
	 * @var Options
	 */
	private Options $options;

	/**
	 * Construct the diagnostic with a shared options reader.
	 *
	 * @param Options $options Plugin options.
	 */
	public function __construct( Options $options ) {
		$this->options = $options;
	}

	/**
	 * Register the admin-post action that runs the probe.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_request' ) );
	}

	/**
	 * Handle the admin-post request: verify, probe, stash the result, redirect.
	 */
	public function handle_request(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to run this check.', 'tokenwise' ) );
		}

		check_admin_referer( self::ACTION );

		$result = $this->check( home_url( '/' ) );

		set_transient( self::RESULT_TRANSIENT, $result, MINUTE_IN_SECONDS * 5 );

		wp_safe_redirect( add_query_arg( 'page', 'tokenwise', admin_url( 'options-general.php' ) ) );
		exit;
	}

	/**
	 * Probe a URL with `Accept: text/markdown` and classify who answered.
	 *
	 * @param string $url URL to probe.
	 * @return array{state:string,message:string}
	 */
	public function check( string $url ): array {
		$response = wp_remote_get(
			$url,
			array(
				'headers' => array( 'Accept' => 'text/markdown' ),
				'timeout' => 10,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'state'   => 'error',
				'message' => __( 'The diagnostic request could not be completed.', 'tokenwise' ),
			);
		}

		$content_type = (string) wp_remote_retrieve_header( $response, 'content-type' );
		$is_markdown  = false !== strpos( $content_type, 'text/markdown' );

		if ( ! $is_markdown ) {
			return array(
				'state'   => 'none',
				'message' => __( 'No Markdown is being served for this URL.', 'tokenwise' ),
			);
		}

		$ours = '1' === (string) wp_remote_retrieve_header( $response, 'x-tokenwise' );
		if ( $ours ) {
			return array(
				'state'   => 'ours',
				'message' => __( 'Tokenwise is serving Markdown for this URL.', 'tokenwise' ),
			);
		}

		return array(
			'state'   => 'edge',
			'message' => __( 'Markdown is being served by the edge (e.g. Cloudflare), not by Tokenwise. Consider disabling Accept negotiation in Tokenwise to avoid a conflict.', 'tokenwise' ),
		);
	}
}
