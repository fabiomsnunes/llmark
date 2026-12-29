<?php
/**
 * Tests for the WooCommerce data-layer Markdown renderer.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;
use LLMark\Content_Extractor;
use LLMark\Converter;
use LLMark\Frontmatter;
use LLMark\Options;
use LLMark\WooCommerce;
use WP_Post;

/**
 * @covers \LLMark\WooCommerce
 */
final class WooCommerceTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'get_current_blog_id' )->justReturn( 1 );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'home_url' )->alias( static fn ( string $path = '' ) => 'https://shop.test' . $path );

		Functions\when( 'get_the_title' )->justReturn( 'Cool Hoodie' );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.com/product/cool-hoodie/' );
		Functions\when( 'get_locale' )->justReturn( 'en_US' );
		Functions\when( 'get_woocommerce_currency' )->justReturn( 'EUR' );
		Functions\when( 'wc_tax_enabled' )->justReturn( true );
		Functions\when( 'wc_prices_include_tax' )->justReturn( false );
		Functions\when( 'wp_strip_all_tags' )->alias(
			static fn ( $text ) => trim( self::strip_tags_polyfill( (string) $text ) )
		);
		Functions\when( 'untrailingslashit' )->alias(
			static fn ( $url ) => rtrim( (string) $url, '/' )
		);
		Functions\when( 'add_query_arg' )->alias(
			static fn ( $key, $value, $url ) => $url . '?' . $key . '=' . $value
		);
		Functions\when( 'wp_get_attachment_image_url' )->alias(
			static fn ( $id ) => 'https://example.com/wp-content/uploads/img-' . $id . '.jpg'
		);
		Functions\when( 'wc_attribute_label' )->alias(
			static fn ( $name ) => ucfirst( (string) str_replace( array( 'pa_', 'attribute_' ), '', (string) $name ) )
		);
		Functions\when( 'wc_price' )->alias(
			static fn ( $amount ) => '<span class="amount">&euro;' . number_format( (float) $amount, 2 ) . '</span>'
		);
		Functions\when( 'get_option' )->alias(
			static function ( string $name, $default_value = false ) {
				$map = array(
					'permalink_structure'        => '/%postname%/',
					'woocommerce_weight_unit'    => 'kg',
					'woocommerce_dimension_unit' => 'cm',
				);
				return $map[ $name ] ?? $default_value;
			}
		);
		Functions\when( 'apply_filters' )->returnArg( 2 );
		Functions\when( '__' )->returnArg( 1 );
		Functions\when( 'setup_postdata' )->justReturn( true );
		Functions\when( 'wp_reset_postdata' )->justReturn( null );
		Functions\when( 'taxonomy_exists' )->justReturn( false );
		Functions\when( 'do_shortcode' )->alias( static fn ( $text ) => str_replace( '[care]', 'Wash cold.', (string) $text ) );
		Functions\when( 'strip_shortcodes' )->alias( static fn ( $text ) => str_replace( '[care]', '', (string) $text ) );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		Mockery::close();
		parent::tearDown();
	}

	private function renderer(): WooCommerce {
		return new WooCommerce( new Options(), new Converter( new Options() ), new Frontmatter(), new Content_Extractor( new Options() ) );
	}

	private function post(): WP_Post {
		$post                    = Mockery::mock( WP_Post::class );
		$post->ID                = 42;
		$post->post_name         = 'cool-hoodie';
		$post->post_date_gmt     = '2026-06-01 09:00:00';
		$post->post_modified_gmt = '2026-06-10 12:00:00';
		return $post;
	}

	/**
	 * A simple-product mock with sensible defaults; overrides merge over them.
	 *
	 * @param array<string,mixed> $overrides Getter return overrides.
	 * @return Mockery\MockInterface
	 */
	private function simple_product( array $overrides = array() ) {
		$defaults = array(
			'get_id'                => 42,
			'get_name'              => 'Cool Hoodie',
			'get_type'              => 'simple',
			'get_sku'               => 'HOOD-1',
			'get_price'             => '10.00',
			'get_regular_price'     => '25.00',
			'get_sale_price'        => '10.00',
			'is_on_sale'            => true,
			'is_taxable'            => true,
			'get_stock_status'      => 'instock',
			'get_stock_quantity'    => 42,
			'get_category_ids'      => array( 1, 2 ),
			'get_tag_ids'           => array( 5 ),
			'get_attributes'        => array(),
			'get_weight'            => '0.5',
			'get_length'            => '10',
			'get_width'             => '5',
			'get_height'            => '2',
			'get_image_id'          => 99,
			'get_gallery_image_ids' => array( 100 ),
			'get_short_description' => 'A cozy hoodie.',
			'get_description'       => '<p>The best hoodie you will ever own.</p>',
			'get_price_html'        => '<span>€10.00</span>',
		);

		$product = Mockery::mock( 'WC_Product' );
		foreach ( array_merge( $defaults, $overrides ) as $method => $value ) {
			$product->shouldReceive( $method )->andReturn( $value );
		}
		return $product;
	}

	public function test_simple_product_frontmatter(): void {
		Functions\when( 'get_term' )->alias(
			static function ( $id ) {
				$names      = array(
					1 => 'Apparel',
					2 => 'Tops',
					5 => 'sale',
				);
				$term       = new \stdClass();
				$term->name = $names[ (int) $id ] ?? 'Term';
				return $term;
			}
		);
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wc_get_product' )->justReturn( $this->simple_product() );

		$result = $this->renderer()->render_product( $this->post() );
		$md     = $result['markdown'];

		$this->assertStringContainsString( 'type: product', $md );
		$this->assertStringContainsString( 'sku: HOOD-1', $md );
		$this->assertStringContainsString( 'price: ', $md );
		$this->assertStringContainsString( '"10.00"', $md );
		$this->assertStringContainsString( 'stock_status: instock', $md );
		$this->assertStringContainsString( 'stock_quantity: 42', $md );
		$this->assertStringContainsString( 'on_sale: true', $md );
		$this->assertStringContainsString( 'currency: EUR', $md );
		$this->assertStringContainsString( 'Apparel', $md );
		$this->assertStringContainsString( 'Tops', $md );
		$this->assertStringContainsString( 'weight: 0.5 kg', $md );
		$this->assertStringContainsString( '10 × 5 × 2 cm', $md );
		$this->assertStringContainsString( 'img-99.jpg', $md );
		$this->assertStringContainsString( 'img-100.jpg', $md );
		$this->assertStringContainsString( '# Cool Hoodie', $md );
		$this->assertStringContainsString( '> A cozy hoodie.', $md );
		$this->assertStringContainsString( 'best hoodie', $md );
		$this->assertStringContainsString( 'cool-hoodie.md', $md );

		$this->assertGreaterThan( 0, $result['markdown_tokens'] );
		$this->assertGreaterThan( 0, $result['original_tokens'] );
		$this->assertGreaterThan( 0, $result['word_count'] );
	}

	public function test_description_embeds_become_links(): void {
		Functions\when( 'get_term' )->justReturn( null );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wc_get_product' )->justReturn(
			$this->simple_product(
				array( 'get_description' => '<figure><iframe src="https://www.youtube.com/embed/xyz" title="Hoodie video"></iframe></figure><h2>Care</h2><p>Wash cold.</p>' )
			)
		);

		$md = $this->renderer()->render_product( $this->post() )['markdown'];

		$this->assertStringContainsString( '[Hoodie video](https://www.youtube.com/watch?v=xyz)', $md );
		$this->assertStringContainsString( "\n## Care", $md );
		$this->assertStringNotContainsString( '<iframe', $md );
	}

	public function test_simple_product_attributes(): void {
		Functions\when( 'get_term' )->justReturn( null );
		Functions\when( 'is_wp_error' )->justReturn( false );

		$color = Mockery::mock();
		$color->shouldReceive( 'get_name' )->andReturn( 'pa_color' );
		$color->shouldReceive( 'is_taxonomy' )->andReturn( false );
		$color->shouldReceive( 'get_options' )->andReturn( array( 'Red', 'Blue' ) );

		Functions\when( 'wc_get_product' )->justReturn(
			$this->simple_product(
				array(
					'get_attributes'   => array( 'color' => $color ),
					'get_category_ids' => array(),
					'get_tag_ids'      => array(),
				)
			)
		);

		$md = $this->renderer()->render_product( $this->post() )['markdown'];

		$this->assertStringContainsString( 'attributes:', $md );
		$this->assertStringContainsString( 'Color:', $md );
		$this->assertStringContainsString( 'Red', $md );
		$this->assertStringContainsString( 'Blue', $md );
	}

	public function test_on_sale_flag_false(): void {
		Functions\when( 'get_term' )->justReturn( null );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wc_get_product' )->justReturn(
			$this->simple_product(
				array(
					'is_on_sale'       => false,
					'get_category_ids' => array(),
					'get_tag_ids'      => array(),
				)
			)
		);

		$md = $this->renderer()->render_product( $this->post() )['markdown'];
		$this->assertStringContainsString( 'on_sale: false', $md );
	}

	/**
	 * @dataProvider tax_cases
	 */
	public function test_frontmatter_says_whether_prices_include_tax( bool $taxes_enabled, bool $include_tax, ?bool $expected ): void {
		Functions\when( 'get_term' )->justReturn( null );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wc_tax_enabled' )->justReturn( $taxes_enabled );
		Functions\when( 'wc_prices_include_tax' )->justReturn( $include_tax );
		Functions\when( 'wc_get_product' )->justReturn( $this->simple_product() );

		$data = Yaml::parse( explode( '---', $this->renderer()->render_product( $this->post() )['markdown'] )[1] );
		$this->assertSame( $expected, $data['prices_include_tax'] ?? null );
	}

	/**
	 * @return array<string,array{0:bool,1:bool,2:bool|null}>
	 */
	public static function tax_cases(): array {
		return array(
			'entered with tax'    => array( true, true, true ),
			'entered without tax' => array( true, false, false ),
			'taxes turned off'    => array( false, false, null ),
		);
	}

	public function test_variable_product_variations_table(): void {
		Functions\when( 'get_term' )->justReturn( null );
		Functions\when( 'is_wp_error' )->justReturn( false );

		$variation_a = Mockery::mock();
		$variation_a->shouldReceive( 'get_attributes' )->andReturn( array( 'attribute_pa_size' => 'M' ) );
		$variation_a->shouldReceive( 'get_sku' )->andReturn( 'HOOD-1-M' );
		$variation_a->shouldReceive( 'get_price' )->andReturn( '10.00' );
		$variation_a->shouldReceive( 'get_stock_status' )->andReturn( 'instock' );

		$variation_b = Mockery::mock();
		$variation_b->shouldReceive( 'get_attributes' )->andReturn( array( 'attribute_pa_size' => 'L' ) );
		$variation_b->shouldReceive( 'get_sku' )->andReturn( 'HOOD-1-L' );
		$variation_b->shouldReceive( 'get_price' )->andReturn( '12.00' );
		$variation_b->shouldReceive( 'get_stock_status' )->andReturn( 'outofstock' );

		$product = $this->simple_product(
			array(
				'get_type'         => 'variable',
				'get_category_ids' => array(),
				'get_tag_ids'      => array(),
			)
		);
		$product->shouldReceive( 'get_available_variations' )
			->with( 'objects' )
			->andReturn( array( $variation_a, $variation_b ) );

		Functions\when( 'wc_get_product' )->justReturn( $product );

		$md = $this->renderer()->render_product( $this->post() )['markdown'];

		$this->assertStringContainsString( '## Variations', $md );
		$this->assertStringContainsString( '| Size | SKU | Price (excl. tax) | Stock |', $md );
		$this->assertStringContainsString( '| M | HOOD-1-M | 10.00 | instock |', $md );
		$this->assertStringContainsString( '| L | HOOD-1-L | 12.00 | outofstock |', $md );
		$this->assertStringContainsString( 'product_type: variable', $md );
	}

	public function test_variations_table_shows_names_not_slugs(): void {
		Functions\when( 'get_term' )->justReturn( null );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'taxonomy_exists' )->alias( static fn ( $name ) => 'pa_colour' === $name );
		Functions\when( 'wc_attribute_label' )->alias(
			static fn ( $name, $product = '' ) => '' === $product ? $name : array(
				'pa_colour' => 'Côr',
				'size-cm'   => 'Size (cm)',
			)[ $name ]
		);
		$term       = Mockery::mock( \WP_Term::class );
		$term->name = 'Dark blue';
		Functions\when( 'get_term_by' )->alias( static fn ( $field, $slug ) => 'dark-blue' === $slug ? $term : false );

		$variations = array();
		foreach ( array( 'dark-blue', 'deleted-term', '' ) as $colour ) {
			$variation = Mockery::mock();
			$variation->shouldReceive( 'get_attributes' )->andReturn(
				array(
					'pa_colour' => $colour,
					'size-cm'   => '10 x 20',
				)
			);
			$variation->shouldReceive( 'get_sku' )->andReturn( 'S' );
			$variation->shouldReceive( 'get_price' )->andReturn( '10' );
			$variation->shouldReceive( 'get_stock_status' )->andReturn( 'instock' );
			$variations[] = $variation;
		}
		$product = $this->simple_product( array( 'get_type' => 'variable' ) );
		$product->shouldReceive( 'get_available_variations' )->andReturn( $variations );
		Functions\when( 'wc_get_product' )->justReturn( $product );

		$md = $this->renderer()->render_product( $this->post() )['markdown'];

		$this->assertStringContainsString( '| Côr | Size (cm) | SKU |', $md );
		$this->assertStringContainsString( '| Dark blue | 10 x 20 |', $md );
		$this->assertStringContainsString( '| deleted-term | 10 x 20 |', $md );
		$this->assertStringContainsString( '|  | 10 x 20 |', $md );
	}

	public function test_description_goes_through_the_content(): void {
		Functions\when( 'get_term' )->justReturn( null );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'apply_filters' )->alias(
			static fn ( $hook, $value ) => 'the_content' === $hook ? '<p>First.</p><p>Second expanded.</p>' : $value
		);
		Functions\when( 'wc_get_product' )->justReturn(
			$this->simple_product(
				array(
					'get_description'       => "First.\n\nSecond [care].",
					'get_short_description' => 'Cozy. [care]',
				)
			)
		);

		$md = $this->renderer()->render_product( $this->post() )['markdown'];

		$this->assertStringContainsString( "First.\n\nSecond expanded.", $md );
		$this->assertStringContainsString( '> Cozy. Wash cold.', $md );
	}

	/**
	 * @dataProvider tax_note_cases
	 */
	public function test_list_prices_say_whether_they_include_tax( bool $taxable, bool $include_tax, string $expected ): void {
		Functions\when( 'wc_prices_include_tax' )->justReturn( $include_tax );

		$line = $this->renderer()->product_list_item(
			$this->simple_product(
				array(
					'is_taxable'            => $taxable,
					'get_short_description' => 'Cozy.[care]',
				)
			)
		);

		$this->assertStringEndsWith( $expected, $line );
	}

	/**
	 * @return array<string,array{0:bool,1:bool,2:string}>
	 */
	public static function tax_note_cases(): array {
		return array(
			'entered with tax'    => array( true, true, '€10.00 (incl. tax) — Cozy.' ),
			'entered without tax' => array( true, false, '€10.00 (excl. tax) — Cozy.' ),
			'not taxed'           => array( false, false, '€10.00 — Cozy.' ),
		);
	}

	public function test_fallback_when_product_unavailable(): void {
		Functions\when( 'wc_get_product' )->justReturn( false );

		$result = $this->renderer()->render_product( $this->post() );

		$this->assertSame( "# Cool Hoodie\n", $result['markdown'] );
		$this->assertSame( 0, $result['original_tokens'] );
		$this->assertSame( 0, $result['word_count'] );
	}

	public function test_is_active_reflects_function_presence(): void {
		$active   = new class( new Options(), new Converter( new Options() ), new Frontmatter(), new Content_Extractor( new Options() ) ) extends WooCommerce {
			protected function wc_available(): bool {
				return true;
			}
		};
		$inactive = new class( new Options(), new Converter( new Options() ), new Frontmatter(), new Content_Extractor( new Options() ) ) extends WooCommerce {
			protected function wc_available(): bool {
				return false;
			}
		};

		$this->assertTrue( $active->is_active() );
		$this->assertFalse( $inactive->is_active() );
	}

	public function test_product_list_item(): void {
		$md = $this->renderer()->product_list_item( $this->simple_product() );

		$this->assertStringContainsString( '- [Cool Hoodie](https://example.com/product/cool-hoodie.md)', $md );
		$this->assertStringContainsString( '€10.00', $md );
		$this->assertStringContainsString( 'A cozy hoodie.', $md );
	}

	public function test_variable_list_item_uses_the_stored_prices(): void {
		$product = $this->simple_product( array( 'get_type' => 'variable' ) );
		$product->shouldReceive( 'get_variation_price' )->with( 'min', false )->andReturn( '10.00' );
		$product->shouldReceive( 'get_variation_price' )->with( 'max', false )->andReturn( '12.00' );

		$this->assertStringContainsString( '€10.00 – €12.00', $this->renderer()->product_list_item( $product ) );
	}

	/**
	 * Minimal `wp_strip_all_tags` polyfill for the test environment.
	 *
	 * @param string $text Input text.
	 */
	public static function strip_tags_polyfill( string $text ): string {
		return preg_replace( '/<[^>]*>/', '', $text ) ?? $text;
	}
}
