<?php
/**
 * HTTP content negotiation for the `Accept` header (RFC 7231 §5.3.2).
 *
 * Parses media ranges and quality (`q`) values, honours `q=0` as an explicit
 * refusal, and decides between the two formats we offer — `text/html` and
 * `text/markdown` — ranking by quality first and specificity second.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise;

defined( 'ABSPATH' ) || exit;

/**
 * RFC 7231 Accept-header negotiator.
 */
final class Negotiator {

	private const TYPE_MARKDOWN = 'text/markdown';
	private const TYPE_HTML     = 'text/html';

	/**
	 * Whether the client genuinely prefers Markdown over HTML.
	 *
	 * Markdown wins only when its (quality, specificity) pair strictly beats
	 * HTML's. Ties — including a bare catch-all wildcard from curl or a
	 * browser's wildcard — fall back to HTML, the human default.
	 *
	 * @param string $accept_header Raw `Accept` header value.
	 */
	public function prefers_markdown( string $accept_header ): bool {
		$ranges = $this->parse( $accept_header );
		if ( array() === $ranges ) {
			return false;
		}

		$markdown = $this->match( self::TYPE_MARKDOWN, $ranges );
		$html     = $this->match( self::TYPE_HTML, $ranges );

		if ( $markdown['q'] <= 0.0 ) {
			return false;
		}

		if ( $markdown['q'] > $html['q'] ) {
			return true;
		}

		if ( $markdown['q'] === $html['q'] ) {
			return $markdown['specificity'] > $html['specificity'];
		}

		return false;
	}

	/**
	 * Resolve the effective quality + specificity for one offered media type by
	 * finding its most specific matching range.
	 *
	 * @param string                                               $type   e.g. `text/markdown`.
	 * @param array<int,array{type:string,subtype:string,q:float}> $ranges Parsed ranges.
	 * @return array{q:float,specificity:int}
	 */
	private function match( string $type, array $ranges ): array {
		list( $want_type, $want_subtype ) = explode( '/', $type, 2 );

		$best_q           = 0.0;
		$best_specificity = -1;

		foreach ( $ranges as $range ) {
			$specificity = $this->specificity_of( $range, $want_type, $want_subtype );
			if ( $specificity < 0 ) {
				continue;
			}
			if ( $specificity > $best_specificity ) {
				$best_specificity = $specificity;
				$best_q           = $range['q'];
			}
		}

		return array(
			'q'           => $best_q,
			'specificity' => $best_specificity,
		);
	}

	/**
	 * How specifically a parsed range matches a wanted type:
	 * 2 = exact (text/markdown), 1 = type wildcard (text/*), 0 = full wildcard
	 * (*\/*), -1 = no match.
	 *
	 * @param array{type:string,subtype:string,q:float} $range        Parsed range.
	 * @param string                                    $want_type    Wanted top-level type.
	 * @param string                                    $want_subtype Wanted subtype.
	 */
	private function specificity_of( array $range, string $want_type, string $want_subtype ): int {
		if ( '*' === $range['type'] && '*' === $range['subtype'] ) {
			return 0;
		}
		if ( $range['type'] === $want_type && '*' === $range['subtype'] ) {
			return 1;
		}
		if ( $range['type'] === $want_type && $range['subtype'] === $want_subtype ) {
			return 2;
		}
		return -1;
	}

	/**
	 * Parse an `Accept` header into normalised media ranges.
	 *
	 * @param string $accept_header Raw header value.
	 * @return array<int,array{type:string,subtype:string,q:float}>
	 */
	private function parse( string $accept_header ): array {
		$accept_header = trim( $accept_header );
		if ( '' === $accept_header ) {
			return array();
		}

		$ranges = array();
		foreach ( explode( ',', $accept_header ) as $entry ) {
			$parsed = $this->parse_entry( $entry );
			if ( null !== $parsed ) {
				$ranges[] = $parsed;
			}
		}

		return $ranges;
	}

	/**
	 * Parse a single media-range entry (`type/subtype;q=0.8;…`).
	 *
	 * @param string $entry One comma-delimited entry.
	 * @return array{type:string,subtype:string,q:float}|null Null when malformed.
	 */
	private function parse_entry( string $entry ): ?array {
		$parts = explode( ';', trim( $entry ) );
		$media = strtolower( trim( (string) array_shift( $parts ) ) );

		if ( '' === $media || ! str_contains( $media, '/' ) ) {
			return null;
		}

		list( $type, $subtype ) = explode( '/', $media, 2 );
		$type                   = trim( $type );
		$subtype                = trim( $subtype );

		if ( '' === $type || '' === $subtype ) {
			return null;
		}

		// A `*` type with a concrete subtype (e.g. `*/plain`) is invalid.
		if ( '*' === $type && '*' !== $subtype ) {
			return null;
		}

		return array(
			'type'    => $type,
			'subtype' => $subtype,
			'q'       => $this->extract_quality( $parts ),
		);
	}

	/**
	 * Extract and clamp the `q` value from a range's parameters; defaults to 1.0.
	 *
	 * @param string[] $params Parameters after the media type.
	 */
	private function extract_quality( array $params ): float {
		foreach ( $params as $param ) {
			$pair = explode( '=', $param, 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			if ( 'q' !== strtolower( trim( $pair[0] ) ) ) {
				continue;
			}

			$value = trim( $pair[1] );
			// A malformed q is ignored (treated as absent), so the range keeps the
			// default weight of 1.0 rather than being read as an explicit refusal.
			if ( ! is_numeric( $value ) ) {
				return 1.0;
			}

			return max( 0.0, min( 1.0, (float) $value ) );
		}

		return 1.0;
	}
}
