<?php
/**
 * Lazy render + persistent cache with explicit invalidation.
 *
 * Markdown is rendered on first request and stored in the object cache /
 * transient layer. The cache key folds in `post_modified_gmt`, the active
 * locale, an options hash and a global generation counter, so most edits
 * invalidate implicitly; explicit purge hooks make term/settings/Woo changes
 * deterministic too.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Persistent Markdown cache.
 */
final class Cache {

	private const PREFIX  = 'tokenwise_md_';
	private const GEN_KEY = 'tokenwise_cache_generation';
	private const TTL     = WEEK_IN_SECONDS;

	/**
	 * Options reader (its hash is part of the cache key).
	 *
	 * @var Options
	 */
	private Options $options;

	/**
	 * Construct the cache with a shared options reader.
	 *
	 * @param Options $options Plugin options.
	 */
	public function __construct( Options $options ) {
		$this->options = $options;
	}

	/**
	 * Register invalidation hooks.
	 */
	public function register(): void {
		add_action( 'save_post', array( $this, 'purge_post' ) );
		add_action( 'post_updated', array( $this, 'purge_post' ) );
		add_action( 'clean_post_cache', array( $this, 'purge_post' ) );
		add_action( 'set_object_terms', array( $this, 'purge_post' ) );
		add_action( 'transition_post_status', array( $this, 'purge_on_transition' ), 10, 3 );

		// Broad changes that can affect many posts' frontmatter or output.
		add_action( 'edited_term', array( $this, 'purge_all' ) );
		add_action( 'delete_term', array( $this, 'purge_all' ) );
		add_action( 'update_option_' . Options::OPTION_KEY, array( $this, 'purge_all' ) );

		// WooCommerce product/variation changes.
		add_action( 'woocommerce_update_product', array( $this, 'purge_post' ) );
		add_action( 'woocommerce_delete_product', array( $this, 'purge_post' ) );
	}

	/**
	 * Fetch a cached render for a post, or null on miss.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string,mixed>|null
	 */
	public function get( WP_Post $post ): ?array {
		$value = get_transient( $this->key( $post ) );
		return is_array( $value ) ? $value : null;
	}

	/**
	 * Store a render for a post.
	 *
	 * @param WP_Post             $post     Post.
	 * @param array<string,mixed> $rendered Renderer result.
	 */
	public function set( WP_Post $post, array $rendered ): void {
		set_transient( $this->key( $post ), $rendered, self::TTL );
	}

	/**
	 * Purge the cached render for a single post.
	 *
	 * @param int $post_id Post ID.
	 */
	public function purge_post( $post_id ): void {
		$post = get_post( (int) $post_id );
		if ( $post instanceof WP_Post ) {
			delete_transient( $this->key( $post ) );
		}
	}

	/**
	 * Purge on status transitions (e.g. publish → draft).
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public function purge_on_transition( $new_status, $old_status, $post ): void {
		unset( $new_status, $old_status );
		if ( $post instanceof WP_Post ) {
			delete_transient( $this->key( $post ) );
		}
	}

	/**
	 * Invalidate the entire cache by bumping the generation counter.
	 */
	public function purge_all(): void {
		update_option( self::GEN_KEY, $this->generation() + 1, false );
	}

	/**
	 * Build the cache key for a post.
	 *
	 * @param WP_Post $post Post.
	 */
	private function key( WP_Post $post ): string {
		$parts = implode(
			'|',
			array(
				get_current_blog_id(),
				$post->ID,
				$post->post_modified_gmt,
				get_locale(),
				$this->options->hash(),
				$this->generation(),
			)
		);

		return self::PREFIX . md5( $parts );
	}

	/**
	 * The current cache generation (bumped by purge_all()).
	 */
	private function generation(): int {
		return (int) get_option( self::GEN_KEY, 1 );
	}
}
