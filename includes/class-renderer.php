<?php
/**
 * Singular Markdown rendering.
 *
 * Converts the content region of the page the visitor gets, so page builders
 * that keep their content outside `post_content` (Bricks, Oxygen...) convert
 * too. Without a captured page, or when it holds no text, falls back to
 * `the_content` with blocks and shortcodes expanded. Resolves lazy-loaded
 * images and makes URLs absolute (agents have no base URL), assembles safe
 * frontmatter, and prepends the title as an H1.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the Markdown document for a single post.
 */
final class Renderer {

	/**
	 * Options reader.
	 *
	 * @var Options
	 */
	private Options $options;

	/**
	 * HTML→Markdown converter.
	 *
	 * @var Converter
	 */
	private Converter $converter;

	/**
	 * Frontmatter emitter.
	 *
	 * @var Frontmatter
	 */
	private Frontmatter $frontmatter;

	/**
	 * Content extractor.
	 *
	 * @var Content_Extractor
	 */
	private Content_Extractor $extractor;

	/**
	 * Construct the renderer with its collaborators.
	 *
	 * @param Options           $options     Plugin options.
	 * @param Converter         $converter   Converter.
	 * @param Frontmatter       $frontmatter Frontmatter emitter.
	 * @param Content_Extractor $extractor   Content extractor.
	 */
	public function __construct( Options $options, Converter $converter, Frontmatter $frontmatter, Content_Extractor $extractor ) {
		$this->options     = $options;
		$this->converter   = $converter;
		$this->frontmatter = $frontmatter;
		$this->extractor   = $extractor;
	}

	/**
	 * Render a single post to a Markdown document plus token metadata.
	 *
	 * @param WP_Post           $post      Post to render.
	 * @param string            $page_html The rendered page, when it was captured.
	 * @param \DOMDocument|null $page      That page parsed by the extractor.
	 * @return array{markdown:string,markdown_tokens:int,original_tokens:int,word_count:int}
	 */
	public function render_singular( WP_Post $post, string $page_html = '', ?\DOMDocument $page = null ): array {
		$html = null !== $page ? $this->extractor->from_page( $page, get_the_title( $post ) ) : '';
		if ( '' === $html ) {
			$html = $this->extractor->clean( $this->rendered_content( $post ) );
		}
		$html = $this->prepare_html( $html );

		$sections   = Sections::for_post(
			array(
				'title'   => $this->heading( $post ),
				'content' => $this->converter->convert( $html ),
			),
			$post
		);
		$body       = Sections::join( array_diff_key( $sections, array( 'title' => true ) ) );
		$word_count = Format::word_count( $body );
		$document   = $this->frontmatter_block( $post, $body, $word_count ) . Sections::join( $sections );

		return array(
			'markdown'        => $document,
			'markdown_tokens' => Headers::estimate_tokens( $document ),
			'original_tokens' => Headers::estimate_tokens( '' !== $page_html ? $page_html : $html ),
			'word_count'      => $word_count,
		);
	}

	/**
	 * Run the post content through `the_content` so blocks and shortcodes expand.
	 *
	 * @param WP_Post $post Post.
	 */
	private function rendered_content( WP_Post $post ): string {
		$previous        = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below.
		setup_postdata( $post );

		$raw = get_the_content( null, false, $post );
		// Invoking WordPress core's own `the_content` filter, not defining one.
		$html = apply_filters( 'the_content', $raw ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		wp_reset_postdata();
		if ( null === $previous ) {
			unset( $GLOBALS['post'] );
		} else {
			$GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restoring prior value.
		}

		return is_string( $html ) ? $html : '';
	}

	/**
	 * Resolve lazy-load attributes and absolutise URLs before conversion.
	 *
	 * @param string $html Rendered content HTML.
	 */
	private function prepare_html( string $html ): string {
		if ( '' === trim( $html ) || ! class_exists( '\WP_HTML_Tag_Processor' ) ) {
			return $html;
		}

		$images = new \WP_HTML_Tag_Processor( $html );
		while ( $images->next_tag( 'img' ) ) {
			$data_src = $images->get_attribute( 'data-src' );
			$src      = $images->get_attribute( 'src' );
			if ( is_string( $data_src ) && '' !== $data_src && ( ! is_string( $src ) || $this->is_placeholder( $src ) ) ) {
				$images->set_attribute( 'src', $data_src );
			}

			$data_srcset = $images->get_attribute( 'data-srcset' );
			if ( is_string( $data_srcset ) && '' !== $data_srcset ) {
				$images->set_attribute( 'srcset', $data_srcset );
			}

			$src = $images->get_attribute( 'src' );
			if ( is_string( $src ) ) {
				$images->set_attribute( 'src', $this->absolutise( $src ) );
			}
		}

		$links = new \WP_HTML_Tag_Processor( $images->get_updated_html() );
		while ( $links->next_tag( 'a' ) ) {
			$href = $links->get_attribute( 'href' );
			if ( is_string( $href ) ) {
				$links->set_attribute( 'href', $this->absolutise( $href ) );
			}
		}

		return $links->get_updated_html();
	}

	/**
	 * Whether a src value is a lazy-load placeholder rather than a real image.
	 *
	 * @param string $src Image src.
	 */
	private function is_placeholder( string $src ): bool {
		$src = trim( $src );
		return '' === $src || str_starts_with( $src, 'data:' );
	}

	/**
	 * Make a URL absolute against the site home. Already-absolute, protocol-
	 * relative and scheme URLs (mailto:, tel:, #fragment) are left untouched.
	 *
	 * @param string $url Possibly relative URL.
	 */
	private function absolutise( string $url ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return $url;
		}
		if ( 1 === preg_match( '#^(?:[a-z][a-z0-9+.-]*:|//|\#)#i', $url ) ) {
			return $url;
		}

		return '/' === $url[0] ? home_url( $url ) : home_url( '/' . $url );
	}

	/**
	 * The post title as an H1, or an empty string when it has none.
	 *
	 * @param WP_Post $post Post.
	 */
	private function heading( WP_Post $post ): string {
		$title = trim( wp_strip_all_tags( get_the_title( $post ) ) );
		return '' !== $title ? '# ' . str_replace( array( "\r", "\n" ), ' ', $title ) : '';
	}

	/**
	 * The frontmatter block with its blank line, or an empty string when off.
	 *
	 * @param WP_Post $post       Post.
	 * @param string  $body       Markdown body.
	 * @param int     $word_count Word count of the body.
	 */
	private function frontmatter_block( WP_Post $post, string $body, int $word_count ): string {
		if ( ! $this->options->frontmatter_enabled() ) {
			return '';
		}
		$frontmatter = $this->frontmatter->render( $this->frontmatter_data( $post, $body, $word_count ) );
		return '' !== $frontmatter ? $frontmatter . "\n" : '';
	}

	/**
	 * Build the frontmatter field map for a post.
	 *
	 * @param WP_Post $post       Post.
	 * @param string  $body       Converted body (for token count).
	 * @param int     $word_count Word count.
	 * @return array<string,mixed>
	 */
	private function frontmatter_data( WP_Post $post, string $body, int $word_count ): array {
		$data = array(
			'title'        => get_the_title( $post ),
			'description'  => $this->description( $post ),
			'url'          => get_permalink( $post ),
			'markdown_url' => $this->markdown_url( $post ),
			'type'         => $post->post_type,
			'slug'         => $post->post_name,
			'author'       => $this->author( $post ),
			'published'    => Format::iso_date( $post->post_date_gmt ),
			'modified'     => Format::iso_date( $post->post_modified_gmt ),
			'language'     => str_replace( '_', '-', get_locale() ),
			'taxonomies'   => $this->taxonomies( $post ),
			'word_count'   => $word_count,
			'tokens'       => Headers::estimate_tokens( $body ),
		);

		/**
		 * Filter the frontmatter field map before serialisation.
		 *
		 * @param array<string,mixed> $data Frontmatter fields.
		 * @param WP_Post             $post Source post.
		 */
		return (array) apply_filters( 'llmark_frontmatter_data', $data, $post );
	}

	/**
	 * The post's own `.md` URL (suffix for pretty permalinks, query otherwise).
	 *
	 * @param WP_Post $post Post.
	 */
	private function markdown_url( WP_Post $post ): string {
		return Links::markdown_url( (string) get_permalink( $post ) );
	}

	/**
	 * Best-available meta description: SEO plugins, then excerpt, then a trim.
	 *
	 * @param WP_Post $post Post.
	 */
	private function description( WP_Post $post ): ?string {
		$candidates = array(
			get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true ),
			get_post_meta( $post->ID, 'rank_math_description', true ),
			get_post_meta( $post->ID, '_seopress_titles_desc', true ),
		);
		foreach ( $candidates as $candidate ) {
			if ( is_string( $candidate ) && '' !== trim( $candidate ) ) {
				return $this->clean_description( $candidate, $post );
			}
		}

		if ( '' !== trim( (string) $post->post_excerpt ) ) {
			return $this->clean_description( $post->post_excerpt, $post );
		}

		$auto = wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 30, '' );
		return '' !== trim( $auto ) ? $this->clean_description( $auto, $post ) : null;
	}

	/**
	 * Normalise and filter a description string.
	 *
	 * @param string  $value Raw description.
	 * @param WP_Post $post  Source post.
	 */
	private function clean_description( string $value, WP_Post $post ): string {
		$value = trim( wp_strip_all_tags( $value ) );

		/**
		 * Filter the resolved meta description.
		 *
		 * @param string  $value Description.
		 * @param WP_Post $post  Source post.
		 */
		return (string) apply_filters( 'llmark_description', $value, $post );
	}

	/**
	 * Author display name, or null when unavailable.
	 *
	 * @param WP_Post $post Post.
	 */
	private function author( WP_Post $post ): ?string {
		$name = get_the_author_meta( 'display_name', (int) $post->post_author );
		return '' !== trim( (string) $name ) ? $name : null;
	}

	/**
	 * Public taxonomy terms grouped by taxonomy, or null when none.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string,string[]>|null
	 */
	private function taxonomies( WP_Post $post ): ?array {
		$grouped = array();
		foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $taxonomy ) {
			if ( empty( $taxonomy->public ) ) {
				continue;
			}
			$terms = get_the_terms( $post, $taxonomy->name );
			if ( is_array( $terms ) && array() !== $terms ) {
				$grouped[ $taxonomy->name ] = array_values( wp_list_pluck( $terms, 'name' ) );
			}
		}
		return array() !== $grouped ? $grouped : null;
	}
}
