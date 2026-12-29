<?php
/**
 * Public functions for themes and other plugins.
 *
 * @package LLMark
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'llmark_get_markdown_url' ) ) {
	/**
	 * The Markdown URL of a post, a term or a permalink.
	 *
	 * For a post or a term, the URL is empty when LLMark does not serve it (its
	 * type is not enabled, it is private, noindexed or excluded...). For a
	 * permalink there is nothing to check: the URL is only built.
	 *
	 * @since 1.1.0
	 *
	 * @param WP_Post|WP_Term|int|string $source Post, post ID, term or permalink of this site.
	 * @return string Markdown URL, or an empty string.
	 */
	function llmark_get_markdown_url( $source ): string {
		if ( is_string( $source ) && ! is_numeric( $source ) ) {
			return LLMark\Links::markdown_url( $source );
		}

		if ( $source instanceof WP_Term ) {
			$link = LLMark\Plugin::instance()->eligibility()->is_archive_eligible( $source ) ? get_term_link( $source ) : '';
			return is_string( $link ) ? LLMark\Links::markdown_url( $link ) : '';
		}

		if ( is_numeric( $source ) && (int) $source <= 0 ) {
			return ''; // get_post( 0 ) would answer with the current post.
		}

		$post = get_post( $source instanceof WP_Post ? $source : (int) $source );
		if ( ! $post instanceof WP_Post ) {
			return '';
		}

		// The shop page is served as the product archive.
		$eligibility = LLMark\Plugin::instance()->eligibility();
		$is_shop     = function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'shop' ) === $post->ID;
		if ( ! ( $is_shop ? $eligibility->is_archive_eligible( get_post_type_object( 'product' ) ) : $eligibility->is_eligible( $post ) ) ) {
			return '';
		}
		return LLMark\Links::markdown_url( (string) get_permalink( $post ) );
	}
}
