<?php
/**
 * Minimal stand-in for core's WP_MatchesMapRegex.
 *
 * @package LLMark
 */

// phpcs:ignoreFile -- Replicates a core class shape for tests.

declare( strict_types=1 );

if ( ! class_exists( 'WP_MatchesMapRegex' ) ) {
	class WP_MatchesMapRegex {

		/**
		 * Replace `$matches[n]` in a rewrite query with its url-encoded match.
		 *
		 * @param string   $subject Rewrite query.
		 * @param string[] $matches Regex matches.
		 */
		public static function apply( $subject, $matches ) {
			return preg_replace_callback(
				'/\$matches\[([0-9]+)\]/',
				static fn ( array $index ) => urlencode( $matches[ (int) $index[1] ] ?? '' ),
				$subject
			);
		}
	}
}
