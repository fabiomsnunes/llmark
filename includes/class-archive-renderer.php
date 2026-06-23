<?php
/**
 * Non-singular archive rendering: home/blog index, category, tag, author and
 * other term archives as Markdown link-lists.
 *
 * Drives off the main query WordPress already ran, emits one line per eligible
 * post (title, Markdown URL, excerpt), and carries pagination in frontmatter
 * plus a next-page link. Search, 404 and feed contexts are never rendered.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise;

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
	 * Construct the archive renderer.
	 *
	 * @param Eligibility $eligibility Eligibility gate.
	 */
	public function __construct( Eligibility $eligibility ) {
		$this->eligibility = $eligibility;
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

		$items = $this->items( $query );
		$body  = $this->body( $title, $items, $current_page, $total_pages );

		$document = '';
		$front    = $this->frontmatter_data( $query, $title, $canonical, $current_page, $total_pages, count( $items ) );
		$rendered = ( new Frontmatter() )->render( $front );
		if ( '' !== $rendered ) {
			$document .= $rendered . "\n";
		}
		$document .= $body;

		$word_count = str_word_count( wp_strip_all_tags( $body ) );

		return array(
			'markdown'        => $document,
			'markdown_tokens' => Headers::estimate_tokens( $document ),
			'original_tokens' => 0,
			'word_count'      => $word_count,
		);
	}

	/**
	 * The canonical HTML URL of the current archive.
	 */
	public function canonical_url(): string {
		$object = get_queried_object();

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

		$posts_page = (int) get_option( 'page_for_posts' );
		if ( is_home() && $posts_page > 0 ) {
			return (string) get_permalink( $posts_page );
		}

		return home_url( '/' );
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
	 * Eligible posts in the current query as link-list items.
	 *
	 * @param WP_Query $query Main query.
	 * @return array<int,array{title:string,url:string,excerpt:string}>
	 */
	private function items( WP_Query $query ): array {
		$items = array();
		foreach ( (array) $query->posts as $post ) {
			if ( ! $post instanceof WP_Post || ! $this->eligibility->is_eligible( $post ) ) {
				continue;
			}
			$items[] = array(
				'title'   => wp_strip_all_tags( get_the_title( $post ) ),
				'url'     => Links::markdown_url( (string) get_permalink( $post ) ),
				'excerpt' => $this->excerpt( $post ),
			);
		}
		return $items;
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
	 * The Markdown body: title, items and a next-page link.
	 *
	 * @param string                                                   $title        Archive title.
	 * @param array<int,array{title:string,url:string,excerpt:string}> $items        Items.
	 * @param int                                                      $current_page Current page.
	 * @param int                                                      $total_pages  Total pages.
	 */
	private function body( string $title, array $items, int $current_page, int $total_pages ): string {
		$lines = array( '# ' . str_replace( array( "\r", "\n" ), ' ', $title ), '' );

		$description = wp_strip_all_tags( (string) get_the_archive_description() );
		if ( '' !== trim( $description ) ) {
			$lines[] = trim( $description );
			$lines[] = '';
		}

		if ( array() === $items ) {
			$lines[] = '_No entries._';
		} else {
			foreach ( $items as $item ) {
				$line = '- [' . $item['title'] . '](' . $item['url'] . ')';
				if ( '' !== $item['excerpt'] ) {
					$line .= ' — ' . $item['excerpt'];
				}
				$lines[] = $line;
			}
		}

		if ( $current_page < $total_pages ) {
			$next    = add_query_arg( 'output_format', 'md', get_pagenum_link( $current_page + 1 ) );
			$lines[] = '';
			$lines[] = '[Next page](' . $next . ')';
		}

		return implode( "\n", $lines ) . "\n";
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
			'markdown_url'  => add_query_arg( 'output_format', 'md', $canonical ),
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
		return (array) apply_filters( 'tokenwise_archive_frontmatter_data', $data, $query );
	}
}
