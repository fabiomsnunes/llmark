<?php
/**
 * Non-singular archive rendering: home/blog index, category, tag, author and
 * other term archives as Markdown link-lists.
 *
 * Drives off the main query WordPress already ran, emits one line per eligible
 * post (title, Markdown URL, excerpt), and carries pagination in frontmatter
 * plus a next-page link. Search, 404 and feed contexts are never rendered.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

use WP_Post;
use WP_Post_Type;
use WP_Query;
use WP_Term;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the Markdown document for an archive view.
 */
final class Archive_Renderer {

	/**
	 * Eligibility gate (archive items must pass it too).
	 *
	 * @var Eligibility
	 */
	private Eligibility $eligibility;

	/**
	 * Options reader (gates the WooCommerce line treatment).
	 *
	 * @var Options
	 */
	private Options $options;

	/**
	 * WooCommerce product renderer, for product archive lines (price + excerpt).
	 *
	 * @var WooCommerce
	 */
	private WooCommerce $woocommerce;

	/**
	 * Construct the archive renderer.
	 *
	 * @param Eligibility $eligibility Eligibility gate.
	 * @param Options     $options     Plugin options.
	 * @param WooCommerce $woocommerce WooCommerce product renderer.
	 */
	public function __construct( Eligibility $eligibility, Options $options, WooCommerce $woocommerce ) {
		$this->eligibility = $eligibility;
		$this->options     = $options;
		$this->woocommerce = $woocommerce;
	}

	/**
	 * Render the current archive query to Markdown plus token metadata.
	 *
	 * @param WP_Query $query Resolved main query.
	 * @return array{markdown:string,markdown_tokens:int,original_tokens:int,word_count:int}
	 */
	public function render_archive( WP_Query $query ): array {
		$title        = $this->title();
		$canonical    = $this->canonical_url();
		$current_page = max( 1, (int) $query->get( 'paged' ) );
		$total_pages  = max( 1, (int) $query->max_num_pages );

		$lines = $this->items( $query );
		$body  = $this->body( $query, $title, $lines, $current_page, $total_pages );

		$document = '';
		$front    = $this->frontmatter_data( $query, $title, $canonical, $current_page, $total_pages, count( $lines ) );
		$rendered = ( new Frontmatter() )->render( $front );
		if ( '' !== $rendered ) {
			$document .= $rendered . "\n";
		}
		$document .= $body;

		$word_count = Format::word_count( $body );

		return array(
			'markdown'        => $document,
			'markdown_tokens' => Headers::estimate_tokens( $document ),
			'original_tokens' => 0,
			'word_count'      => $word_count,
		);
	}

	/**
	 * The queried object of the current archive. WooCommerce puts the shop page
	 * there on the product archive, where WordPress has the post type.
	 *
	 * @return mixed
	 */
	public function queried_archive() {
		$object = get_queried_object();
		if ( ! $object instanceof WP_Post || ! is_post_type_archive() ) {
			return $object;
		}
		$post_types = (array) get_query_var( 'post_type' );
		return get_post_type_object( (string) reset( $post_types ) );
	}

	/**
	 * The canonical HTML URL of the current archive.
	 */
	public function canonical_url(): string {
		$object = $this->queried_archive();

		if ( $object instanceof WP_Term ) {
			$link = get_term_link( $object );
			return is_wp_error( $link ) ? home_url( '/' ) : $link;
		}
		if ( $object instanceof WP_Post_Type ) {
			$link = get_post_type_archive_link( $object->name );
			return false === $link ? home_url( '/' ) : $link;
		}
		if ( $object instanceof WP_User ) {
			return (string) get_author_posts_url( $object->ID );
		}

		$posts_page = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;
		if ( is_home() && $posts_page > 0 ) {
			return (string) get_permalink( $posts_page );
		}

		return Languages::home_url();
	}

	/**
	 * Markdown URL of a page of this archive: `.md` for terms and post types,
	 * `?output_format=md` for the listings that have no `.md` route.
	 *
	 * @param int $page Page number.
	 */
	public function markdown_url( int $page = 1 ): string {
		$html_url = $page > 1 ? $this->page_url( $page ) : $this->canonical_url();
		return is_category() || is_tag() || is_tax() || is_post_type_archive()
			? Links::markdown_url( $html_url )
			: add_query_arg( 'output_format', 'md', $html_url );
	}

	/**
	 * HTML URL of a page of this archive, built from the canonical URL rather
	 * than the request, so a `.md` request still links to a real page.
	 *
	 * @param int $page Page number.
	 */
	private function page_url( int $page ): string {
		global $wp_rewrite;

		if ( is_date() ) {
			// Date archives have no queried object, so the canonical URL is the home URL.
			return get_pagenum_link( $page );
		}

		$base = $this->canonical_url();
		if ( ! $wp_rewrite instanceof \WP_Rewrite || ! $wp_rewrite->using_permalinks() ) {
			return add_query_arg( 'paged', $page, $base );
		}
		return trailingslashit( $base ) . user_trailingslashit( $wp_rewrite->pagination_base . '/' . $page, 'paged' );
	}

	/**
	 * The archive title.
	 */
	private function title(): string {
		if ( is_home() || is_front_page() ) {
			return (string) get_bloginfo( 'name' );
		}

		$title = wp_strip_all_tags( get_the_archive_title() );
		return '' !== trim( $title ) ? $title : (string) get_bloginfo( 'name' );
	}

	/**
	 * Eligible posts in the current query as pre-rendered Markdown link lines.
	 *
	 * @param WP_Query $query Main query.
	 * @return string[]
	 */
	private function items( WP_Query $query ): array {
		$lines = array();
		foreach ( (array) $query->posts as $post ) {
			if ( ! $post instanceof WP_Post || ! $this->eligibility->is_eligible( $post ) ) {
				continue;
			}
			$lines[] = $this->item_line( $post );
		}
		return $lines;
	}

	/**
	 * One Markdown link line for a post. Products with the WooCommerce renderer
	 * active get a price-aware line from the data layer; everything else gets a
	 * title + excerpt line.
	 *
	 * @param WP_Post $post Eligible post.
	 */
	private function item_line( WP_Post $post ): string {
		if ( 'product' === $post->post_type
			&& $this->options->woocommerce_enabled()
			&& $this->woocommerce->is_active()
		) {
			$product_line = $this->woocommerce->list_item_for( $post );
			if ( null !== $product_line ) {
				return $product_line;
			}
		}

		$title = Links::escape_link_text( wp_strip_all_tags( get_the_title( $post ) ) );
		$url   = Links::markdown_url( (string) get_permalink( $post ) );
		$line  = '- [' . $title . '](' . $url . ')';

		$excerpt = $this->excerpt( $post );
		if ( '' !== $excerpt ) {
			$line .= ' — ' . $excerpt;
		}

		return $line;
	}

	/**
	 * A short, single-line excerpt for a post.
	 *
	 * @param WP_Post $post Post.
	 */
	private function excerpt( WP_Post $post ): string {
		$excerpt = has_excerpt( $post ) ? $post->post_excerpt : wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
		$excerpt = wp_strip_all_tags( $excerpt );
		$excerpt = wp_trim_words( $excerpt, 30, '' );
		return str_replace( array( "\r", "\n" ), ' ', $excerpt );
	}

	/**
	 * The Markdown body: title, item lines and a next-page link.
	 *
	 * @param WP_Query $query        Archive query.
	 * @param string   $title        Archive title.
	 * @param string[] $item_lines   Pre-rendered Markdown link lines.
	 * @param int      $current_page Current page.
	 * @param int      $total_pages  Total pages.
	 */
	private function body( WP_Query $query, string $title, array $item_lines, int $current_page, int $total_pages ): string {
		$next = $current_page < $total_pages
			? '[Next page](' . $this->markdown_url( $current_page + 1 ) . ')'
			: '';

		return Sections::join(
			Sections::for_archive(
				array(
					'title'       => '# ' . str_replace( array( "\r", "\n" ), ' ', $title ),
					'description' => trim( wp_strip_all_tags( (string) get_the_archive_description() ) ),
					'items'       => array() === $item_lines ? '_No entries._' : implode( "\n", $item_lines ),
					'pagination'  => $next,
				),
				$query
			)
		);
	}

	/**
	 * Frontmatter for the archive.
	 *
	 * @param WP_Query $query        Main query.
	 * @param string   $title        Archive title.
	 * @param string   $canonical    Canonical URL.
	 * @param int      $current_page Current page.
	 * @param int      $total_pages  Total pages.
	 * @param int      $shown        Number of items shown on this page.
	 * @return array<string,mixed>
	 */
	private function frontmatter_data( WP_Query $query, string $title, string $canonical, int $current_page, int $total_pages, int $shown ): array {
		$object = get_queried_object();

		$data = array(
			'type'          => 'archive',
			'title'         => $title,
			'url'           => $canonical,
			'markdown_url'  => $this->markdown_url( $current_page ),
			'taxonomy'      => $object instanceof WP_Term ? $object->taxonomy : null,
			'term'          => $object instanceof WP_Term ? $object->name : null,
			'language'      => str_replace( '_', '-', get_locale() ),
			'page'          => $current_page,
			'total_pages'   => $total_pages,
			'posts_on_page' => $shown,
			'total_posts'   => (int) $query->found_posts,
		);

		/**
		 * Filter the archive frontmatter field map.
		 *
		 * @param array<string,mixed> $data  Frontmatter fields.
		 * @param WP_Query            $query Main query.
		 */
		return (array) apply_filters( 'llmark_archive_frontmatter_data', $data, $query );
	}
}
