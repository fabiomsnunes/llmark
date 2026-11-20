<?php
/**
 * URL helpers shared across the renderer, discovery and llms.txt.
 *
 * Centralises how a resource's Markdown URL is derived so the suffix-vs-query
 * decision lives in one place.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

defined( 'ABSPATH' ) || exit;

/**
 * Static URL helpers.
 */
final class Links {

	/**
	 * The Markdown URL for an HTML permalink: a `.md` suffix when pretty
	 * permalinks are on, otherwise (and for the site root, which has no path
	 * to suffix) an `?output_format=md` query argument.
	 *
	 * @param string $permalink Canonical HTML URL.
	 */
	public static function markdown_url( string $permalink ): string {
		if ( '' === $permalink ) {
			return '';
		}

		$path      = trim( (string) wp_parse_url( $permalink, PHP_URL_PATH ), '/' );
		$home_path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( get_option( 'permalink_structure' ) && $path !== $home_path ) {
			$query    = '';
			$fragment = '';

			$hash_pos = strpos( $permalink, '#' );
			if ( false !== $hash_pos ) {
				$fragment  = substr( $permalink, $hash_pos );
				$permalink = substr( $permalink, 0, $hash_pos );
			}

			$query_pos = strpos( $permalink, '?' );
			if ( false !== $query_pos ) {
				$query     = substr( $permalink, $query_pos );
				$permalink = substr( $permalink, 0, $query_pos );
			}

			return untrailingslashit( $permalink ) . '.md' . $query . $fragment;
		}

		return add_query_arg( 'output_format', 'md', $permalink );
	}

	/**
	 * Escape the *text* part of a Markdown link so brackets in a title can't
	 * break the `[text](url)` syntax. A title like `Review: [Book]` would
	 * otherwise emit an unparsable link.
	 *
	 * @param string $text Raw link text.
	 */
	public static function escape_link_text( string $text ): string {
		return str_replace(
			array( '\\', '[', ']' ),
			array( '\\\\', '\\[', '\\]' ),
			$text
		);
	}
}
