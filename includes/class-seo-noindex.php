<?php
/**
 * What the site's SEO plugin says about indexing.
 *
 * Reads Yoast SEO, Rank Math, SEOPress and All in One SEO the way each one
 * decides its robots tag: the choice made on the post or term first, then the
 * default of its type. Defaults only count while their plugin is active.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the noindex settings of the major SEO plugins.
 */
final class Seo_Noindex {

	/**
	 * Options rows that hold the noindex defaults of each plugin.
	 */
	public const SETTINGS_OPTIONS = array( 'wpseo_titles', 'wpseo_taxonomy_meta', 'rank-math-options-titles', 'seopress_titles_option_name', 'aioseo_options', 'aioseo_options_dynamic' );

	/**
	 * Whether an SEO plugin sets a post to noindex.
	 *
	 * @param WP_Post $post Post.
	 */
	public function is_post_noindexed( WP_Post $post ): bool {
		return $this->yoast_post( $post )
			|| $this->rank_math( get_post_meta( $post->ID, 'rank_math_robots', true ), 'pt_' . $post->post_type )
			|| $this->seopress_post( $post )
			|| $this->aioseo( $post );
	}

	/**
	 * Whether an SEO plugin sets the archive of a term to noindex.
	 *
	 * @param WP_Term $term Term.
	 */
	public function is_term_noindexed( WP_Term $term ): bool {
		return $this->yoast_term( $term )
			|| $this->rank_math( get_term_meta( $term->term_id, 'rank_math_robots', true ), 'tax_' . $term->taxonomy )
			|| 'yes' === get_term_meta( $term->term_id, '_seopress_robots_index', true )
			|| $this->seopress_default( 'seopress_titles_tax_titles', $term->taxonomy )
			|| $this->aioseo( $term );
	}

	/**
	 * Whether an SEO plugin sets the archive of a post type to noindex.
	 *
	 * @param string $post_type Post type slug.
	 */
	public function is_post_type_archive_noindexed( string $post_type ): bool {
		return $this->yoast_default( 'noindex-ptarchive-' . $post_type )
			|| $this->rank_math( '', 'pt_' . $post_type )
			|| $this->seopress_default( 'seopress_titles_archive_titles', $post_type )
			|| $this->aioseo( $post_type );
	}

	/**
	 * Yoast SEO, post (`1` = noindex, `2` = index).
	 *
	 * @param WP_Post $post Post.
	 */
	private function yoast_post( WP_Post $post ): bool {
		$choice = (string) get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true );
		if ( '1' === $choice ) {
			return true;
		}
		return '2' !== $choice && $this->yoast_default( 'noindex-' . $post->post_type );
	}

	/**
	 * Yoast SEO, term (`noindex`, `index` or `default`).
	 *
	 * @param WP_Term $term Term.
	 */
	private function yoast_term( WP_Term $term ): bool {
		if ( ! class_exists( '\WPSEO_Taxonomy_Meta' ) ) {
			return false;
		}
		$choice = \WPSEO_Taxonomy_Meta::get_term_meta( $term, $term->taxonomy, 'noindex' );
		if ( 'noindex' === $choice ) {
			return true;
		}
		return 'index' !== $choice && $this->yoast_default( 'noindex-tax-' . $term->taxonomy );
	}

	/**
	 * A Yoast SEO "Show in search results" default, as noindex.
	 *
	 * @param string $key Option key.
	 */
	private function yoast_default( string $key ): bool {
		return class_exists( '\WPSEO_Options' ) && (bool) \WPSEO_Options::get( $key, false );
	}

	/**
	 * Rank Math: its own robots list, then the type's, then the global one.
	 *
	 * @param mixed  $choice Robots list saved on the post or term.
	 * @param string $type   Settings prefix of its type (`pt_page`, `tax_category`).
	 */
	private function rank_math( $choice, string $type ): bool {
		if ( is_array( $choice ) && array() !== $choice ) {
			return in_array( 'noindex', $choice, true );
		}
		if ( ! class_exists( '\RankMath\Helper' ) || \RankMath\Helper::is_invalid_registration() ) {
			return false; // Rank Math prints no robots tag until its setup is done.
		}

		$robots = \RankMath\Helper::get_settings( "titles.{$type}_custom_robots" )
			? \RankMath\Helper::get_settings( "titles.{$type}_robots" )
			: \RankMath\Helper::get_settings( 'titles.robots_global' );
		return is_array( $robots ) && in_array( 'noindex', $robots, true );
	}

	/**
	 * SEOPress, post. The key reads like "index", but `yes` is noindex; `index`
	 * keeps the post indexed whatever its type says.
	 *
	 * @param WP_Post $post Post.
	 */
	private function seopress_post( WP_Post $post ): bool {
		$choice = (string) get_post_meta( $post->ID, '_seopress_robots_index', true );
		if ( 'yes' === $choice ) {
			return true;
		}
		$titles = $this->seopress_titles();
		return ! empty( $titles['seopress_titles_noindex'] )
			|| ( 'index' !== $choice && ! empty( $titles['seopress_titles_single_titles'][ $post->post_type ]['noindex'] ) );
	}

	/**
	 * A SEOPress default: the whole site, or one post type or taxonomy.
	 *
	 * @param string $group Settings group.
	 * @param string $type  Post type or taxonomy slug.
	 */
	private function seopress_default( string $group, string $type ): bool {
		$titles = $this->seopress_titles();
		return ! empty( $titles['seopress_titles_noindex'] ) || ! empty( $titles[ $group ][ $type ]['noindex'] );
	}

	/**
	 * SEOPress "Titles & Metas" settings, empty while the feature is off.
	 *
	 * @return array<string,mixed>
	 */
	private function seopress_titles(): array {
		if ( ! function_exists( 'seopress_get_toggle_option' ) || '1' !== (string) seopress_get_toggle_option( 'titles' ) ) {
			return array();
		}
		$titles = get_option( 'seopress_titles_option_name' );
		return is_array( $titles ) ? $titles : array();
	}

	/**
	 * All in One SEO, post, term or post type archive.
	 *
	 * Its settings span a custom table and two options objects, so its own robots
	 * class does the reading. On a copy: that class keeps its state between calls.
	 *
	 * @param WP_Post|WP_Term|string $item Post, term or post type slug.
	 */
	private function aioseo( $item ): bool {
		if ( ! function_exists( 'aioseo' ) ) {
			return false;
		}

		try {
			$robots = clone aioseo()->meta->robots;
			if ( $item instanceof WP_Term ) {
				$robots->term( $item );
			} elseif ( $item instanceof WP_Post ) {
				$robots->post( $item );
			} elseif ( aioseo()->dynamicOptions->searchAppearance->archives->has( $item ) ) {
				$robots->globalValues( array( 'archives', $item ), true );
			}
			$attributes = ( new \ReflectionProperty( $robots, 'attributes' ) )->getValue( $robots );
			return ! empty( $attributes['noindex'] );
		} catch ( \Throwable $e ) {
			return false;
		}
	}
}
