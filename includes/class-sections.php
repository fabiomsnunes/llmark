<?php
/**
 * The Markdown body as an ordered list of named sections.
 *
 * Every renderer hands its sections over here, so other code can add, reorder
 * or drop one before they become a single document.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Filters and joins body sections.
 */
final class Sections {

	/**
	 * The sections of a post, page or product, after the public filter.
	 *
	 * @param array<string,string> $sections Section name => Markdown, in order.
	 * @param WP_Post              $post     Source post.
	 * @return array<int|string,string>
	 */
	public static function for_post( array $sections, WP_Post $post ): array {
		/**
		 * Filter the body sections of a post, page or product.
		 *
		 * Built-in names: `title` and `content`; on products `title`, `summary`,
		 * `description` and `variations`. The result is cached: when a section
		 * depends on data outside the post, see `llmark_cache_version`.
		 *
		 * @since 1.1.0
		 *
		 * @param array<string,string> $sections Section name => Markdown, in order.
		 * @param WP_Post              $post     Source post.
		 */
		return self::clean( apply_filters( 'llmark_content_sections', $sections, $post ) );
	}

	/**
	 * The sections of an archive, after the public filter.
	 *
	 * @param array<string,string> $sections Section name => Markdown, in order.
	 * @param WP_Query             $query    Archive query.
	 * @return array<int|string,string>
	 */
	public static function for_archive( array $sections, WP_Query $query ): array {
		/**
		 * Filter the body sections of an archive: a category, tag, brand, shop or
		 * blog listing. `get_queried_object()` tells which one.
		 *
		 * Built-in names: `title`, `description`, `items` and `pagination`.
		 *
		 * @since 1.1.0
		 *
		 * @param array<string,string> $sections Section name => Markdown, in order.
		 * @param WP_Query             $query    Archive query.
		 */
		return self::clean( apply_filters( 'llmark_archive_sections', $sections, $query ) );
	}

	/**
	 * Join sections into one Markdown body, a blank line between them.
	 *
	 * @param array<int|string,string> $sections Section name => Markdown.
	 */
	public static function join( array $sections ): string {
		return array() === $sections ? '' : implode( "\n\n", $sections ) . "\n";
	}

	/**
	 * Drop empty and non-text sections, which a filter may leave behind.
	 *
	 * @param mixed $sections Filtered sections.
	 * @return array<int|string,string>
	 */
	private static function clean( $sections ): array {
		$clean = array();
		foreach ( is_array( $sections ) ? $sections : array() as $name => $markdown ) {
			$markdown = is_string( $markdown ) ? trim( $markdown, "\r\n" ) : '';
			if ( '' !== trim( $markdown ) ) {
				$clean[ $name ] = $markdown;
			}
		}
		return $clean;
	}
}
