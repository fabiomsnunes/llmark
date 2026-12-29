<?php
/**
 * Lazy render + persistent cache with explicit invalidation.
 *
 * Markdown is rendered on first request and stored in the object cache /
 * transient layer. The cache key folds in `post_modified_gmt`, an options hash
 * and a global generation counter, so most edits invalidate implicitly;
 * explicit purge hooks make term/settings/Woo changes deterministic too.
 *
 * One entry per post holds its render in every locale. A purge has to clear
 * them all: a sale on the French shop changes the stock the English page shows.
 *
 * The entry is the same for every visitor, so only requests that carry nothing
 * of the visitor's own read it or write to it.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Persistent Markdown cache.
 */
final class Cache {

	private const PREFIX  = 'llmark_md_';
	private const GEN_KEY = 'llmark_cache_generation';
	private const TTL     = WEEK_IN_SECONDS;

	/**
	 * Post meta keys where page builders store a page's content. Exact keys,
	 * not prefixes: builders also keep generated CSS in meta and rewrite it on
	 * ordinary page views.
	 */
	private const BUILDER_CONTENT_META = array( '_bricks_page_content_2', '_bricks_editor_mode', '_elementor_data', '_elementor_edit_mode', '_fl_builder_data', '_fl_builder_enabled', 'ct_builder_json', 'ct_builder_shortcodes', '_ct_builder_json', '_ct_builder_shortcodes', '_breakdance_data' );

	/**
	 * Template post types (site editor and builders): one change can alter
	 * many rendered pages.
	 */
	private const TEMPLATE_POST_TYPES = array( 'wp_template', 'wp_template_part', 'bricks_template', 'elementor_library', 'fl-builder-template', 'ct_template', 'et_template', 'breakdance_template' );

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

		// The SEO plugin's noindex settings decide which entries llms.txt lists.
		foreach ( Seo_Noindex::SETTINGS_OPTIONS as $option_name ) {
			add_action( 'update_option_' . $option_name, array( $this, 'purge_all' ) );
		}

		// Page builders save content to post meta, often without touching the post.
		add_action( 'added_post_meta', array( $this, 'purge_on_builder_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'purge_on_builder_meta' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'purge_on_builder_meta' ), 10, 3 );
		add_action( 'save_post', array( $this, 'purge_on_template' ), 10, 2 );
		add_action( 'switch_theme', array( $this, 'purge_all' ) );

		// WooCommerce product/variation changes.
		add_action( 'woocommerce_update_product', array( $this, 'purge_product' ) );
		add_action( 'woocommerce_delete_product', array( $this, 'purge_product' ) );
		add_action( 'woocommerce_update_product_variation', array( $this, 'purge_product' ) );
		add_action( 'woocommerce_updated_product_stock', array( $this, 'purge_product' ) );
		add_action( 'woocommerce_attribute_updated', array( $this, 'purge_all' ) );
		add_action( 'update_option_woocommerce_calc_taxes', array( $this, 'purge_all' ) );
		add_action( 'update_option_woocommerce_prices_include_tax', array( $this, 'purge_all' ) );
	}

	/**
	 * Fetch the cached render of a post in the current locale, or null on miss.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string,mixed>|null
	 */
	public function get( WP_Post $post ): ?array {
		if ( ! $this->is_enabled( $post ) ) {
			return null;
		}

		$render = $this->renders( $post )[ get_locale() ] ?? null;
		if ( ! is_array( $render ) || ! isset( $render['version'], $render['rendered'] ) || self::version( $post ) !== $render['version'] ) {
			return null;
		}
		return is_array( $render['rendered'] ) ? $render['rendered'] : null;
	}

	/**
	 * Store the render of a post in the current locale.
	 *
	 * @param WP_Post             $post     Post.
	 * @param array<string,mixed> $rendered Renderer result.
	 */
	public function set( WP_Post $post, array $rendered ): void {
		if ( ! $this->is_enabled( $post ) ) {
			return;
		}

		$renders                 = $this->renders( $post );
		$renders[ get_locale() ] = array(
			'version'  => self::version( $post ),
			'rendered' => $rendered,
		);
		set_transient( $this->key( $post ), $renders, self::TTL );
	}

	/**
	 * The extra version other code gives to cached Markdown.
	 *
	 * @param WP_Post|null $post Post, or null for `llms.txt`.
	 */
	public static function version( ?WP_Post $post ): string {
		/**
		 * Filter the version of cached Markdown. Return a string that changes with
		 * the data your code adds (shop settings, shipping zones...): Markdown
		 * cached under another version is rendered again.
		 *
		 * @since 1.1.0
		 *
		 * @param string       $version Version, empty by default.
		 * @param WP_Post|null $post    Post, or null for `llms.txt`.
		 */
		return (string) apply_filters( 'llmark_cache_version', '', $post );
	}

	/**
	 * Whether the Markdown of a post may be read from and written to the cache.
	 *
	 * @param WP_Post $post Post.
	 */
	private function is_enabled( WP_Post $post ): bool {
		// Posts split with page breaks: the entry holds the first page.
		$is_first_page = (int) get_query_var( 'page' ) <= 1;

		/**
		 * Filter whether the Markdown of a post is cached. Return false for a
		 * request or a post type whose output changes from visitor to visitor.
		 *
		 * @since 1.1.0
		 * @since 1.1.1 False by default for requests with cookies or extra URL parameters.
		 *
		 * @param bool    $enabled Whether to use the cache.
		 * @param WP_Post $post    Post.
		 */
		return (bool) apply_filters( 'llmark_cache_enabled', $is_first_page && $this->is_anonymous_request( $post ), $post );
	}

	/**
	 * Whether the request says nothing about who is asking: no cookies, form
	 * data or URL parameters beyond the post's own address. A shortcode or a
	 * block may print any of them. Pages marked with `DONOTCACHEPAGE`, the
	 * constant that page caches honour, are left out as well.
	 *
	 * @param WP_Post $post Requested post.
	 */
	private function is_anonymous_request( WP_Post $post ): bool {
		// phpcs:disable WordPress.Security.NonceVerification -- only checks what was sent; no value is used.
		if ( array() !== $_COOKIE || array() !== $_POST || ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) ) {
			return false;
		}

		$parameters = wp_unslash( $_GET );
		// phpcs:enable WordPress.Security.NonceVerification
		if ( 'md' === ( $parameters['output_format'] ?? '' ) ) {
			unset( $parameters['output_format'] );
		}

		// Plain permalinks and some translation plugins name the post in the query string.
		parse_str( (string) wp_parse_url( (string) get_permalink( $post ), PHP_URL_QUERY ), $address );
		return $parameters == $address; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- same pairs in any order.
	}

	/**
	 * Every cached render of a post, by locale.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string,mixed>
	 */
	private function renders( WP_Post $post ): array {
		$renders = get_transient( $this->key( $post ) );
		return is_array( $renders ) ? $renders : array();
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
	 * Purge a product and its translations, which share its stock: WooCommerce
	 * Multilingual copies it between them without firing a stock hook. For a
	 * variation, purge the product whose table lists it.
	 *
	 * @param int $product_id Product or variation ID.
	 */
	public function purge_product( $product_id ): void {
		$product = get_post( (int) $product_id );
		if ( $product instanceof WP_Post && 'product_variation' === $product->post_type ) {
			$product = get_post( $product->post_parent );
		}
		if ( ! $product instanceof WP_Post ) {
			return;
		}

		foreach ( array( $product->ID, ...Languages::translations( $product->ID, $product->post_type ) ) as $id ) {
			$this->purge_post( $id );
		}
	}

	/**
	 * Purge a post when a page builder changes its stored content.
	 *
	 * @param mixed  $meta_id   Meta ID(s), unused.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 */
	public function purge_on_builder_meta( $meta_id, $object_id, $meta_key ): void {
		unset( $meta_id );
		if ( in_array( $meta_key, self::BUILDER_CONTENT_META, true ) ) {
			$this->purge_post( (int) $object_id );
		}
	}

	/**
	 * Purge everything when a site or page builder template is saved.
	 *
	 * @param int     $post_id Post ID, unused.
	 * @param WP_Post $post    Saved post.
	 */
	public function purge_on_template( $post_id, $post ): void {
		unset( $post_id );
		if ( $post instanceof WP_Post && in_array( $post->post_type, self::TEMPLATE_POST_TYPES, true ) ) {
			$this->purge_all();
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
				VERSION,
				get_current_blog_id(),
				$post->ID,
				$post->post_modified_gmt,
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
