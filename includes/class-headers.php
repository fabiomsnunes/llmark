<?php
/**
 * Response headers for Markdown variants.
 *
 * Mirrors Cloudflare's "Markdown for Agents" header shape (token counts,
 * `Vary: Accept`, a canonical link back to the HTML) and adds the
 * `X-Tokenwise: 1` marker the edge-conversion diagnostic relies on.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and sends the headers for a Markdown response.
 */
final class Headers {

	/**
	 * Options reader.
	 *
	 * @var Options
	 */
	private Options $options;

	/**
	 * Construct the header builder with a shared options reader.
	 *
	 * @param Options $options Plugin options.
	 */
	public function __construct( Options $options ) {
		$this->options = $options;
	}

	/**
	 * Build the header map for a Markdown response.
	 *
	 * @param string              $canonical_url Canonical HTML URL of the resource.
	 * @param array<string,mixed> $rendered      Renderer result (markdown + token metadata).
	 * @param WP_Post|null        $post          Source post, when singular.
	 * @return array<string,string> Header name => value.
	 */
	public function for_markdown( string $canonical_url, array $rendered, ?WP_Post $post = null ): array {
		$headers = array(
			'Content-Type'           => 'text/markdown; charset=utf-8',
			'X-Content-Type-Options' => 'nosniff',
			'Vary'                   => 'Accept',
			'X-Tokenwise'            => '1',
		);

		if ( '' !== $canonical_url ) {
			$headers['Link'] = '<' . $canonical_url . '>; rel="canonical"';
		}

		if ( $this->options->token_headers_enabled() ) {
			$headers['x-markdown-tokens'] = (string) ( $rendered['markdown_tokens'] ?? self::estimate_tokens( (string) ( $rendered['markdown'] ?? '' ) ) );
			$headers['x-original-tokens'] = (string) ( $rendered['original_tokens'] ?? 0 );
		}

		/**
		 * Filter the Content-Signal header value (empty string disables it).
		 *
		 * @param string       $signal Content-Signal value.
		 * @param WP_Post|null $post   Source post.
		 */
		$signal = (string) apply_filters( 'tokenwise_content_signal', '', $post );
		if ( '' !== $signal ) {
			$headers['Content-Signal'] = $signal;
		}

		/**
		 * Filter the full header map for a Markdown response.
		 *
		 * @param array<string,string> $headers Header map.
		 * @param WP_Post|null         $post    Source post.
		 */
		return apply_filters( 'tokenwise_response_headers', $headers, $post );
	}

	/**
	 * Emit a header map. Values are sanitised to a single header line.
	 *
	 * @param array<string,string> $headers Header map.
	 */
	public function send( array $headers ): void {
		foreach ( $headers as $name => $value ) {
			$clean_value = str_replace( array( "\r", "\n" ), '', (string) $value );
			header( $name . ': ' . $clean_value );
		}
	}

	/**
	 * Rough token estimate (~4 characters per token), matching the order of
	 * magnitude Cloudflare reports. Deliberately an estimate, not a tokenizer.
	 *
	 * @param string $text Text to measure.
	 */
	public static function estimate_tokens( string $text ): int {
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
		return (int) ceil( $length / 4 );
	}
}
