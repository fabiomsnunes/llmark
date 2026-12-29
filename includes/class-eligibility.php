<?php
/**
 * The shared, non-bypassable gate that decides whether a post or an archive may
 * be served as Markdown — and, equally, whether its `rel=alternate` hint and
 * `llms.txt` entry are emitted.
 *
 * Two layers:
 *  - Visibility (hard): public post type, publicly viewable status, not
 *    password-protected, not excluded per-post, not a WooCommerce page with no
 *    content of its own.
 *  - Indexability (soft, toggleable): site-wide discourage-search and the
 *    `noindex` settings of the major SEO plugins, per item and per type.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

use WP_Post;
use WP_Post_Type;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Eligibility gate.
 */
final class Eligibility {

	public const EXCLUDE_META_KEY = '_llmark_exclude';

	/**
	 * Options reader.
	 *
	 * @var Options
	 */
	private Options $options;

	/**
	 * Noindex settings of the site's SEO plugin.
	 *
	 * @var Seo_Noindex
	 */
	private Seo_Noindex $seo;

	/**
	 * Construct the gate with its collaborators.
	 *
	 * @param Options     $options Plugin options.
	 * @param Seo_Noindex $seo     SEO plugins' noindex settings.
	 */
	public function __construct( Options $options, Seo_Noindex $seo ) {
		$this->options = $options;
		$this->seo     = $seo;
	}

	/**
	 * Whether a post is eligible to be represented as Markdown.
	 *
	 * @param int|WP_Post $post Post ID or object.
	 */
	public function is_eligible( $post ): bool {
		$post = get_post( $post );

		$eligible = $post instanceof WP_Post
			&& $this->is_post_type_enabled( $post )
			&& $this->is_visible( $post )
			&& ! $this->is_excluded( $post )
			&& ! $this->is_store_system_page( $post )
			&& ! $this->is_noindexed( $post );

		/**
		 * Filter the final eligibility decision for a post.
		 *
		 * @param bool         $eligible Whether the post may be served as Markdown.
		 * @param WP_Post|null $post     The resolved post object (null if unresolved).
		 */
		return (bool) apply_filters( 'llmark_is_eligible', $eligible, $post instanceof WP_Post ? $post : null );
	}

	/**
	 * Whether the archive of a term or of a post type may be served as Markdown.
	 *
	 * @param mixed $archive Queried object of the archive.
	 */
	public function is_archive_eligible( $archive ): bool {
		$eligible = false;
		if ( $archive instanceof WP_Term ) {
			$eligible = $this->is_term_archive_eligible( $archive );
		} elseif ( $archive instanceof WP_Post_Type ) {
			$eligible = $this->is_post_type_archive_eligible( $archive );
		}
		$eligible = $eligible && $this->options->archives_enabled();

		/**
		 * Filter whether an archive may be served as Markdown.
		 *
		 * @since 1.1.0
		 *
		 * @param bool                      $eligible Whether the archive may be served.
		 * @param WP_Term|WP_Post_Type|null $archive  Category, tag, brand or other term, or
		 *                                            the post type of a listing such as the shop.
		 */
		return (bool) apply_filters( 'llmark_is_archive_eligible', $eligible, $archive instanceof WP_Term || $archive instanceof WP_Post_Type ? $archive : null );
	}

	/**
	 * A term archive: public taxonomy, used by an enabled post type, indexable.
	 *
	 * @param WP_Term $term Term.
	 */
	private function is_term_archive_eligible( WP_Term $term ): bool {
		$taxonomy = get_taxonomy( $term->taxonomy );
		if ( false === $taxonomy || ! is_taxonomy_viewable( $taxonomy ) || array() === array_intersect( (array) $taxonomy->object_type, $this->options->enabled_post_types() ) ) {
			return false;
		}
		return ! $this->options->respect_noindex()
			|| ( ! $this->is_site_discouraged() && ! $this->seo->is_term_noindexed( $term ) && ! $this->is_view_noindexed( $term ) );
	}

	/**
	 * A post type archive: enabled type with a public listing, indexable. The
	 * shop also follows the settings of the page that stands for it.
	 *
	 * @param WP_Post_Type $post_type Post type.
	 */
	private function is_post_type_archive_eligible( WP_Post_Type $post_type ): bool {
		if ( ! $post_type->has_archive || ! is_post_type_viewable( $post_type ) || ! in_array( $post_type->name, $this->options->enabled_post_types(), true ) ) {
			return false;
		}

		$shop_page = 'product' === $post_type->name && function_exists( 'wc_get_page_id' ) ? get_post( wc_get_page_id( 'shop' ) ) : null;
		if ( $shop_page instanceof WP_Post && ( ! $this->is_visible( $shop_page ) || $this->is_excluded( $shop_page ) || $this->is_noindexed( $shop_page ) ) ) {
			return false;
		}
		return ! $this->options->respect_noindex()
			|| ( ! $this->is_site_discouraged() && ! $this->seo->is_post_type_archive_noindexed( $post_type->name ) && ! $this->is_view_noindexed( $post_type ) );
	}

	/**
	 * Whether the post's type is one the site owner enabled.
	 *
	 * @param WP_Post $post Post.
	 */
	private function is_post_type_enabled( WP_Post $post ): bool {
		return in_array( $post->post_type, $this->options->enabled_post_types(), true );
	}

	/**
	 * Hard visibility gate: publicly viewable and without a password.
	 *
	 * The password itself is checked, not post_password_required(): a visitor
	 * who entered it would otherwise get a render that is cached for everyone.
	 *
	 * @param WP_Post $post Post.
	 */
	private function is_visible( WP_Post $post ): bool {
		return is_post_publicly_viewable( $post ) && '' === (string) $post->post_password && ! post_password_required( $post );
	}

	/**
	 * Whether the site owner excluded this specific post via the meta box.
	 *
	 * @param WP_Post $post Post.
	 */
	private function is_excluded( WP_Post $post ): bool {
		return '' !== (string) get_post_meta( $post->ID, self::EXCLUDE_META_KEY, true );
	}

	/**
	 * Whether the post is one of WooCommerce's own pages. Cart, checkout and My
	 * account show the visitor's own session, so they never belong in shared
	 * Markdown; the shop page is served as the product archive, not as a page.
	 *
	 * @param WP_Post $post Post.
	 */
	private function is_store_system_page( WP_Post $post ): bool {
		if ( 'page' !== $post->post_type || ! function_exists( 'wc_get_page_id' ) ) {
			return false;
		}
		return in_array( $post->ID, array_map( 'wc_get_page_id', array( 'shop', 'cart', 'checkout', 'myaccount' ) ), true );
	}

	/**
	 * Soft indexability gate. Honours the site-wide "discourage search" option
	 * and the `noindex` settings of Yoast, Rank Math, SEOPress and AIOSEO.
	 *
	 * @param WP_Post $post Post.
	 */
	private function is_noindexed( WP_Post $post ): bool {
		if ( ! $this->options->respect_noindex() ) {
			return false;
		}

		$noindexed = $this->is_site_discouraged() || $this->seo->is_post_noindexed( $post ) || $this->is_view_noindexed( $post );

		/**
		 * Filter whether a post is considered noindexed (and therefore withheld).
		 *
		 * @param bool    $noindexed Whether the post is noindexed.
		 * @param WP_Post $post      The post.
		 */
		return (bool) apply_filters( 'llmark_is_noindexed', $noindexed, $post );
	}

	/**
	 * Whether code on the site sets the page being viewed to noindex with the
	 * `wp_robots` filter. Such code asks which page is on screen, so the answer
	 * only exists for the current one, never for the entries of a listing.
	 *
	 * @param WP_Post|WP_Term|WP_Post_Type $item Post, term or post type.
	 */
	private function is_view_noindexed( $item ): bool {
		if ( 0 === did_action( 'wp' ) ) {
			return false; // No query has run yet.
		}

		if ( $item instanceof WP_Post ) {
			$is_viewed = is_singular() && get_queried_object_id() === $item->ID;
		} elseif ( $item instanceof WP_Term ) {
			$is_viewed = ( is_category() || is_tag() || is_tax() ) && get_queried_object_id() === $item->term_id;
		} else {
			$is_viewed = is_post_type_archive( $item->name );
		}
		if ( ! $is_viewed ) {
			return false;
		}

		$robots = apply_filters( 'wp_robots', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own filter.
		return is_array( $robots ) && ! empty( $robots['noindex'] );
	}

	/**
	 * Site-wide Settings → Reading → "Discourage search engines".
	 */
	private function is_site_discouraged(): bool {
		return '0' === (string) get_option( 'blog_public' );
	}
}
