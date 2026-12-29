<?php
/**
 * WooCommerce data-layer Markdown renderer.
 *
 * Reads the product through `wc_get_product()` — the canonical data layer that
 * abstracts post-meta and HPOS storage — rather than scraping the themed page.
 * Builds structured frontmatter (price, stock, attributes, images) plus a prose
 * body, including a GFM variations table for variable products.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Renders a WooCommerce product to a Markdown document plus token metadata.
 *
 * Not `final` so tests can override the WooCommerce-availability seam.
 */
class WooCommerce {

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
	 * Content extractor (cleans description HTML before conversion).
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
	 * Whether WooCommerce is loaded and its data layer is callable.
	 */
	public function is_active(): bool {
		return $this->wc_available();
	}

	/**
	 * Availability seam. Overridable in tests.
	 */
	protected function wc_available(): bool {
		return function_exists( 'wc_get_product' );
	}

	/**
	 * Resolve a product object from a post. Overridable in tests.
	 *
	 * @param WP_Post $post Product post.
	 * @return mixed The product object, or falsy when unavailable.
	 */
	protected function product_for( WP_Post $post ) {
		return wc_get_product( $post->ID );
	}

	/**
	 * Render a product to a Markdown document plus token metadata.
	 *
	 * @param WP_Post $post Product post to render.
	 * @return array{markdown:string,markdown_tokens:int,original_tokens:int,word_count:int}
	 */
	public function render_product( WP_Post $post ): array {
		$product = $this->product_for( $post );

		if ( ! $product ) {
			return $this->minimal( $post );
		}

		$description_html = $this->rendered_description( $post, $product );
		$body             = $this->body( $post, $product, $description_html );
		$word_count       = Format::word_count( $body );

		$document = '';
		if ( $this->options->frontmatter_enabled() ) {
			$frontmatter = $this->frontmatter->render( $this->frontmatter_data( $post, $product, $body, $word_count ) );
			if ( '' !== $frontmatter ) {
				$document .= $frontmatter . "\n";
			}
		}
		$document .= $body;

		return array(
			'markdown'        => $document,
			'markdown_tokens' => Headers::estimate_tokens( $document ),
			'original_tokens' => Headers::estimate_tokens( $description_html ),
			'word_count'      => $word_count,
		);
	}

	/**
	 * The long description as the product page shows it: through `the_content`,
	 * so paragraphs, blocks and shortcodes expand.
	 *
	 * @param WP_Post $post    Product post.
	 * @param mixed   $product Product object.
	 */
	private function rendered_description( WP_Post $post, $product ): string {
		$description = (string) $product->get_description();
		if ( '' === trim( $description ) ) {
			return '';
		}

		$previous        = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below.
		setup_postdata( $post );

		$html = apply_filters( 'the_content', $description ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own filter.

		wp_reset_postdata();
		$GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restoring prior value.

		return is_string( $html ) ? $html : '';
	}

	/**
	 * A single archive line for a product, reusable by archive rendering.
	 *
	 * @param mixed $product WooCommerce product object.
	 * @return string A `- [Name](url) — price — excerpt` line.
	 */
	public function product_list_item( $product ): string {
		$name = trim( wp_strip_all_tags( (string) $product->get_name() ) );
		$url  = Links::markdown_url( (string) get_permalink( $product->get_id() ) );
		$line = '- [' . Links::escape_link_text( $name ) . '](' . $url . ')';

		$price = $this->price_text( $product );
		if ( '' !== $price ) {
			$tax   = $this->tax_note( $product );
			$line .= ' — ' . $price . ( '' !== $tax ? ' (' . $tax . ')' : '' );
		}

		$excerpt = trim( wp_strip_all_tags( strip_shortcodes( (string) $product->get_short_description() ) ) );
		if ( '' !== $excerpt ) {
			$line .= ' — ' . $this->collapse_whitespace( $excerpt );
		}

		return $line;
	}

	/**
	 * Resolve a product from a post and render its archive line, or null when
	 * the product can't be resolved. The seam the archive renderer drives.
	 *
	 * @param WP_Post $post Product post.
	 */
	public function list_item_for( WP_Post $post ): ?string {
		$product = $this->product_for( $post );
		return $product ? $this->product_list_item( $product ) : null;
	}

	/**
	 * Minimal render used when the product can't be resolved: just the title.
	 *
	 * @param WP_Post $post Product post.
	 * @return array{markdown:string,markdown_tokens:int,original_tokens:int,word_count:int}
	 */
	private function minimal( WP_Post $post ): array {
		$title    = trim( wp_strip_all_tags( get_the_title( $post ) ) );
		$document = '' !== $title ? '# ' . $title . "\n" : '';

		return array(
			'markdown'        => $document,
			'markdown_tokens' => Headers::estimate_tokens( $document ),
			'original_tokens' => 0,
			'word_count'      => 0,
		);
	}

	/**
	 * Assemble the prose body: H1, short-description blockquote, long
	 * description, and a variations table for variable products.
	 *
	 * @param WP_Post $post             Product post.
	 * @param mixed   $product          Product object.
	 * @param string  $description_html Long-description HTML.
	 */
	private function body( WP_Post $post, $product, string $description_html ): string {
		$title = trim( wp_strip_all_tags( get_the_title( $post ) ) );
		$short = trim( wp_strip_all_tags( do_shortcode( (string) $product->get_short_description() ) ) );
		$table = 'variable' === $product->get_type() ? $this->variations_table( $product ) : '';

		return Sections::join(
			Sections::for_post(
				array(
					'title'       => '' !== $title ? '# ' . str_replace( array( "\r", "\n" ), ' ', $title ) : '',
					'summary'     => '' !== $short ? $this->blockquote( $short ) : '',
					'description' => $this->converter->convert( $this->extractor->clean( $description_html ) ),
					'variations'  => '' !== $table ? '## ' . __( 'Variations', 'llmark' ) . "\n\n" . $table : '',
				),
				$post
			)
		);
	}

	/**
	 * Render a multi-line string as a Markdown blockquote.
	 *
	 * @param string $text Plain text.
	 */
	private function blockquote( string $text ): string {
		$lines = preg_split( '/\r\n|\r|\n/', $text );
		if ( ! is_array( $lines ) ) {
			$lines = array( $text );
		}
		return implode( "\n", array_map( static fn ( $line ) => '> ' . $line, $lines ) );
	}

	/**
	 * Build the GFM variations table for a variable product.
	 *
	 * @param mixed $product Variable product object.
	 */
	private function variations_table( $product ): string {
		$variations = $product->get_available_variations( 'objects' );
		if ( ! is_array( $variations ) ) {
			return '';
		}

		// The 'objects' return type was added in WooCommerce 6.9; older versions
		// ignore the argument and return arrays. Drop any non-objects so the
		// variation method calls below can't fatal on an unexpectedly old store.
		$variations = array_values( array_filter( $variations, 'is_object' ) );
		if ( array() === $variations ) {
			return '';
		}

		$attribute_keys = $this->variation_attribute_keys( $variations );
		$tax            = $this->tax_note( $product );
		$price_label    = __( 'Price', 'llmark' ) . ( '' !== $tax ? ' (' . $tax . ')' : '' );
		$header         = array_merge( $this->attribute_labels( $attribute_keys, $product ), array( __( 'SKU', 'llmark' ), $price_label, __( 'Stock', 'llmark' ) ) );

		$rows = array();
		foreach ( $variations as $variation ) {
			$attributes = (array) $variation->get_attributes();
			$cells      = array();
			foreach ( $attribute_keys as $key ) {
				$cells[] = $this->cell( $this->attribute_value( $key, (string) ( $attributes[ $key ] ?? '' ) ) );
			}
			$cells[] = $this->cell( (string) $variation->get_sku() );
			$cells[] = $this->cell( trim( wp_strip_all_tags( (string) $variation->get_price() ) ) );
			$cells[] = $this->cell( (string) $variation->get_stock_status() );
			$rows[]  = '| ' . implode( ' | ', $cells ) . ' |';
		}

		$header_row    = '| ' . implode( ' | ', array_map( array( $this, 'cell' ), $header ) ) . ' |';
		$separator_row = '| ' . implode( ' | ', array_fill( 0, count( $header ), '---' ) ) . ' |';

		return implode( "\n", array_merge( array( $header_row, $separator_row ), $rows ) );
	}

	/**
	 * Collect the distinct attribute keys present across the variations,
	 * preserving first-seen order.
	 *
	 * @param array<int,mixed> $variations Variation objects.
	 * @return string[]
	 */
	private function variation_attribute_keys( array $variations ): array {
		$keys = array();
		foreach ( $variations as $variation ) {
			foreach ( (array) $variation->get_attributes() as $key => $value ) {
				if ( ! in_array( $key, $keys, true ) ) {
					$keys[] = (string) $key;
				}
			}
		}
		return $keys;
	}

	/**
	 * Attribute names as the store wrote them (`pa_color` → `Colour`).
	 *
	 * @param string[] $keys    Raw attribute keys.
	 * @param mixed    $product Variable product, which holds the names of its own attributes.
	 * @return string[]
	 */
	private function attribute_labels( array $keys, $product ): array {
		return array_map(
			fn ( string $key ): string => (string) wc_attribute_label( $this->attribute_name( $key ), $product ),
			$keys
		);
	}

	/**
	 * A variation's attribute value as the store wrote it: global attributes
	 * keep the term slug there, a product's own ones the text itself.
	 *
	 * @param string $key   Raw attribute key.
	 * @param string $value Stored value.
	 */
	private function attribute_value( string $key, string $value ): string {
		$taxonomy = $this->attribute_name( $key );
		if ( '' === $value || ! taxonomy_exists( $taxonomy ) ) {
			return $value;
		}
		$term = get_term_by( 'slug', $value, $taxonomy );
		return $term instanceof WP_Term ? $term->name : $value;
	}

	/**
	 * An attribute key without the prefix WooCommerce gives it in forms.
	 *
	 * @param string $key Raw attribute key.
	 */
	private function attribute_name( string $key ): string {
		return preg_replace( '/^attribute_/', '', $key ) ?? $key;
	}

	/**
	 * Escape a value for safe inclusion in a Markdown table cell.
	 *
	 * @param string $value Raw cell value.
	 */
	private function cell( string $value ): string {
		$value = str_replace( array( "\r\n", "\r", "\n" ), ' ', $value );
		return str_replace( '|', '\\|', trim( $value ) );
	}

	/**
	 * Build the frontmatter field map for a product.
	 *
	 * @param WP_Post $post       Product post.
	 * @param mixed   $product    Product object.
	 * @param string  $body       Converted body (for token count).
	 * @param int     $word_count Word count.
	 * @return array<string,mixed>
	 */
	private function frontmatter_data( WP_Post $post, $product, string $body, int $word_count ): array {
		$data = array(
			'type'               => 'product',
			'title'              => get_the_title( $post ),
			'url'                => get_permalink( $post ),
			'markdown_url'       => $this->markdown_url( $post ),
			'sku'                => $this->non_empty( (string) $product->get_sku() ),
			'product_type'       => $this->non_empty( (string) $product->get_type() ),
			'price'              => $this->non_empty( (string) $product->get_price() ),
			'regular_price'      => $this->non_empty( (string) $product->get_regular_price() ),
			'sale_price'         => $this->non_empty( (string) $product->get_sale_price() ),
			'on_sale'            => (bool) $product->is_on_sale(),
			'currency'           => $this->non_empty( (string) get_woocommerce_currency() ),
			'prices_include_tax' => $this->prices_include_tax(),
			'stock_status'       => $this->non_empty( (string) $product->get_stock_status() ),
			'stock_quantity'     => $this->stock_quantity( $product ),
			'categories'         => $this->term_names( $product, 'get_category_ids', 'product_cat' ),
			'tags'               => $this->term_names( $product, 'get_tag_ids', 'product_tag' ),
			'attributes'         => $this->attributes( $product ),
			'weight'             => $this->weight( $product ),
			'dimensions'         => $this->dimensions( $product ),
			'images'             => $this->images( $product ),
			'slug'               => $this->non_empty( $post->post_name ),
			'published'          => Format::iso_date( $post->post_date_gmt ),
			'modified'           => Format::iso_date( $post->post_modified_gmt ),
			'language'           => str_replace( '_', '-', get_locale() ),
			'word_count'         => $word_count,
			'tokens'             => Headers::estimate_tokens( $body ),
		);

		/**
		 * Filter the product frontmatter field map before serialisation.
		 *
		 * @param array<string,mixed> $data    Frontmatter fields.
		 * @param WP_Post             $post    Source product post.
		 * @param mixed               $product Product object.
		 */
		return (array) apply_filters( 'llmark_product_frontmatter_data', $data, $post, $product );
	}

	/**
	 * The product's own `.md` URL (suffix for pretty permalinks, query else).
	 *
	 * @param WP_Post $post Product post.
	 */
	private function markdown_url( WP_Post $post ): string {
		return Links::markdown_url( (string) get_permalink( $post ) );
	}

	/**
	 * Whether the stored prices include tax, or null when the store has taxes
	 * turned off and the question does not apply.
	 */
	private function prices_include_tax(): ?bool {
		return wc_tax_enabled() ? wc_prices_include_tax() : null;
	}

	/**
	 * Whether the prices of a product include tax, in words, or empty when it
	 * is not taxed. Not WooCommerce's price suffix: that one describes the prices
	 * as displayed, and these are the stored ones.
	 *
	 * @param mixed $product Product object.
	 */
	private function tax_note( $product ): string {
		if ( ! $product->is_taxable() ) {
			return '';
		}
		return wc_prices_include_tax() ? __( 'incl. tax', 'llmark' ) : __( 'excl. tax', 'llmark' );
	}

	/**
	 * Stock quantity as an int, or null when not managed.
	 *
	 * @param mixed $product Product object.
	 */
	private function stock_quantity( $product ): ?int {
		$quantity = $product->get_stock_quantity();
		return null === $quantity ? null : (int) $quantity;
	}

	/**
	 * Term names for a product taxonomy, or null when none.
	 *
	 * @param mixed  $product  Product object.
	 * @param string $id_getter Getter returning term IDs.
	 * @param string $taxonomy  Taxonomy name.
	 * @return string[]|null
	 */
	private function term_names( $product, string $id_getter, string $taxonomy ): ?array {
		$ids = $product->{$id_getter}();
		if ( ! is_array( $ids ) || array() === $ids ) {
			return null;
		}

		$names = array();
		foreach ( $ids as $id ) {
			$term = get_term( (int) $id, $taxonomy );
			if ( $term && ! is_wp_error( $term ) ) {
				$names[] = $term->name;
			}
		}
		return array() !== $names ? $names : null;
	}

	/**
	 * Attribute label => option values map, or null when none.
	 *
	 * @param mixed $product Product object.
	 * @return array<string,string[]>|null
	 */
	private function attributes( $product ): ?array {
		$attributes = $product->get_attributes();
		if ( ! is_array( $attributes ) || array() === $attributes ) {
			return null;
		}

		$map = array();
		foreach ( $attributes as $attribute ) {
			$label   = wc_attribute_label( $attribute->get_name() );
			$options = $this->attribute_options( $attribute );
			if ( '' !== trim( (string) $label ) && array() !== $options ) {
				$map[ $label ] = $options;
			}
		}
		return array() !== $map ? $map : null;
	}

	/**
	 * Resolve an attribute's option values to display names.
	 *
	 * @param mixed $attribute WC_Product_Attribute.
	 * @return string[]
	 */
	private function attribute_options( $attribute ): array {
		$names = array();
		if ( $attribute->is_taxonomy() ) {
			foreach ( $attribute->get_options() as $term_id ) {
				$term = get_term( (int) $term_id, $attribute->get_name() );
				if ( $term && ! is_wp_error( $term ) ) {
					$names[] = $term->name;
				}
			}
			return $names;
		}

		foreach ( $attribute->get_options() as $option ) {
			$option = trim( (string) $option );
			if ( '' !== $option ) {
				$names[] = $option;
			}
		}
		return $names;
	}

	/**
	 * Weight with the store unit appended, or null when absent.
	 *
	 * @param mixed $product Product object.
	 */
	private function weight( $product ): ?string {
		$weight = trim( (string) $product->get_weight() );
		if ( '' === $weight ) {
			return null;
		}
		$unit = function_exists( 'get_option' ) ? (string) get_option( 'woocommerce_weight_unit' ) : '';
		return '' !== $unit ? $weight . ' ' . $unit : $weight;
	}

	/**
	 * Formatted dimensions string, or null when absent.
	 *
	 * @param mixed $product Product object.
	 */
	private function dimensions( $product ): ?string {
		$length = trim( (string) $product->get_length() );
		$width  = trim( (string) $product->get_width() );
		$height = trim( (string) $product->get_height() );

		if ( '' === $length && '' === $width && '' === $height ) {
			return null;
		}

		$unit       = function_exists( 'get_option' ) ? (string) get_option( 'woocommerce_dimension_unit' ) : '';
		$dimensions = $length . ' × ' . $width . ' × ' . $height;
		return '' !== $unit ? $dimensions . ' ' . $unit : $dimensions;
	}

	/**
	 * Absolute image URLs (featured first, then gallery), or null when none.
	 *
	 * @param mixed $product Product object.
	 * @return string[]|null
	 */
	private function images( $product ): ?array {
		$ids = array();

		$featured = (int) $product->get_image_id();
		if ( $featured > 0 ) {
			$ids[] = $featured;
		}
		foreach ( (array) $product->get_gallery_image_ids() as $gallery_id ) {
			$ids[] = (int) $gallery_id;
		}

		$urls = array();
		foreach ( array_unique( $ids ) as $id ) {
			$url = wp_get_attachment_image_url( $id, 'full' );
			if ( is_string( $url ) && '' !== $url ) {
				$urls[] = $url;
			}
		}
		return array() !== $urls ? $urls : null;
	}

	/**
	 * Return the trimmed string, or null when empty.
	 *
	 * @param string $value Candidate value.
	 */
	private function non_empty( string $value ): ?string {
		$value = trim( $value );
		return '' !== $value ? $value : null;
	}

	/**
	 * Collapse runs of whitespace to single spaces.
	 *
	 * @param string $text Text to normalise.
	 */
	private function collapse_whitespace( string $text ): string {
		return (string) preg_replace( '/\s+/', ' ', $text );
	}

	/**
	 * A clean, single-line price for an archive listing, read from the data
	 * layer rather than `get_price_html()` — the latter carries HTML entities
	 * and visually-hidden "Original price was…/Current price is…" text that turn
	 * to noise once stripped. Variable products show a min–max range, on the same
	 * tax basis as every other price: the one the store enters them with.
	 *
	 * @param mixed $product Product object.
	 */
	private function price_text( $product ): string {
		if ( 'variable' === $product->get_type() ) {
			$min = (string) $product->get_variation_price( 'min', false );
			$max = (string) $product->get_variation_price( 'max', false );
			if ( '' === $min ) {
				return '';
			}
			return $min === $max ? $this->money( $min ) : $this->money( $min ) . ' – ' . $this->money( $max );
		}

		$price = (string) $product->get_price();
		return '' === $price ? '' : $this->money( $price );
	}

	/**
	 * Format a numeric amount as a plain-text price: WooCommerce formatting
	 * (currency symbol, decimals, thousands) with markup stripped and entities
	 * decoded so it reads cleanly in Markdown.
	 *
	 * @param string $amount Raw numeric amount.
	 */
	private function money( string $amount ): string {
		return trim( html_entity_decode( wp_strip_all_tags( (string) wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' ) );
	}
}
