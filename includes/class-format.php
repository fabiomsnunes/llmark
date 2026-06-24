<?php
/**
 * Small formatting helpers shared by the singular, product and archive
 * renderers — kept in one place so date and word-count behaviour can't drift
 * between them.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise;

defined( 'ABSPATH' ) || exit;

/**
 * Stateless formatting utilities.
 */
final class Format {

	/**
	 * Convert a GMT datetime string to ISO 8601 (UTC), or null when invalid.
	 *
	 * @param string $gmt_datetime A `Y-m-d H:i:s` GMT string.
	 */
	public static function iso_date( string $gmt_datetime ): ?string {
		$gmt_datetime = trim( $gmt_datetime );
		if ( '' === $gmt_datetime || str_starts_with( $gmt_datetime, '0000-00-00' ) ) {
			return null;
		}
		$timestamp = strtotime( $gmt_datetime . ' GMT' );
		return false !== $timestamp ? gmdate( 'Y-m-d\TH:i:s\Z', $timestamp ) : null;
	}

	/**
	 * Count words in a text body. Uses a Unicode-aware whitespace split rather
	 * than `str_word_count()`, which mis-counts accented and non-Latin scripts.
	 *
	 * @param string $text Text to measure.
	 */
	public static function word_count( string $text ): int {
		$plain = trim( wp_strip_all_tags( $text ) );
		if ( '' === $plain ) {
			return 0;
		}
		$words = preg_split( '/\s+/', $plain );
		return is_array( $words ) ? count( $words ) : 0;
	}
}
