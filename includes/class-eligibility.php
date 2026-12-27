<?php
/**
 * The shared, non-bypassable gate that decides whether a post may be served as
 * Markdown — and, equally, whether its `rel=alternate` hint and `llms.txt`
 * entry are emitted.
 *
 * Two layers:
 *  - Visibility (hard): public post type, publicly viewable status, not
 *    password-protected, not excluded per-post, not a WooCommerce page with no
 *    content of its own.
 *  - Indexability (soft, toggleable): site-wide discourage-search, the
 *    per-post `noindex` meta of the major SEO plugins and Yoast's per-type one.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

use WP_Post;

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
	 * Construct the gate with a shared options reader.
	 *
	 * @param Options $options Plugin options.
	 */
	public function __construct( Options $options ) {
		$this->options = $options;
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

		$noindexed = $this->is_site_discouraged()
			|| $this->has_yoast_noindex( $post )
			|| $this->has_rank_math_noindex( $post->ID )
			|| $this->has_seopress_noindex( $post->ID )
			|| $this->has_aioseo_noindex( $post->ID );

		/**
		 * Filter whether a post is considered noindexed (and therefore withheld).
		 *
		 * @param bool    $noindexed Whether the post is noindexed.
		 * @param WP_Post $post      The post.
		 */
		return (bool) apply_filters( 'llmark_is_noindexed', $noindexed, $post );
	}

	/**
	 * Site-wide Settings → Reading → "Discourage search engines".
	 */
	private function is_site_discouraged(): bool {
		return '0' === (string) get_option( 'blog_public' );
	}

	/**
	 * Yoast SEO noindex: the post's own choice (`1` = noindex, `2` = index),
	 * otherwise the "Show in search results" setting of its post type.
	 *
	 * @param WP_Post $post Post.
	 */
	private function has_yoast_noindex( WP_Post $post ): bool {
		$post_setting = (string) get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true );
		if ( '1' === $post_setting ) {
			return true;
		}
		if ( '2' === $post_setting || ! class_exists( '\WPSEO_Options' ) ) {
			return false;
		}
		return (bool) \WPSEO_Options::get( 'noindex-' . $post->post_type, false );
	}

	/**
	 * Rank Math per-post noindex (serialised array containing `noindex`).
	 *
	 * @param int $post_id Post ID.
	 */
	private function has_rank_math_noindex( int $post_id ): bool {
		$robots = get_post_meta( $post_id, 'rank_math_robots', true );
		return is_array( $robots ) && in_array( 'noindex', $robots, true );
	}

	/**
	 * SEOPress per-post noindex.
	 *
	 * Note the deliberately counter-intuitive comparison: SEOPress stores
	 * `_seopress_robots_index = 'yes'` to mean "noindex is ENABLED" (the meta
	 * key reads like "index" but the `yes` value turns indexing OFF). So `'yes'`
	 * is exactly the value that makes a post ineligible.
	 *
	 * @param int $post_id Post ID.
	 */
	private function has_seopress_noindex( int $post_id ): bool {
		return 'yes' === (string) get_post_meta( $post_id, '_seopress_robots_index', true );
	}

	/**
	 * All in One SEO per-post noindex. AIOSEO stores robots settings in its own
	 * table, so we read through its model when the plugin is active.
	 *
	 * @param int $post_id Post ID.
	 */
	private function has_aioseo_noindex( int $post_id ): bool {
		if ( ! function_exists( 'aioseo' ) || ! class_exists( '\AIOSEO\Plugin\Common\Models\Post' ) ) {
			return false;
		}

		try {
			$aioseo_post = \AIOSEO\Plugin\Common\Models\Post::getPost( $post_id );
			if ( ! is_object( $aioseo_post ) ) {
				return false;
			}
			// `robots_default = false` means custom robots are in effect.
			if ( isset( $aioseo_post->robots_default ) && $aioseo_post->robots_default ) {
				return false;
			}
			return ! empty( $aioseo_post->robots_noindex );
		} catch ( \Throwable $e ) {
			return false;
		}
	}
}
