<?php
/**
 * Tests for the archive renderer.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use LLMark\Archive_Renderer;
use LLMark\Plugin;
use Mockery;
use PHPUnit\Framework\TestCase;
use WP_Post;
use WP_Post_Type;
use WP_Term;

/**
 * @covers \LLMark\Archive_Renderer
 */
final class ArchiveRendererTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		Mockery::close();
		parent::tearDown();
	}

	private function renderer(): Archive_Renderer {
		return Plugin::instance()->archive_renderer();
	}

	public function test_shop_page_as_queried_object_becomes_the_product_type(): void {
		$product_type = Mockery::mock( WP_Post_Type::class );
		Functions\when( 'get_queried_object' )->justReturn( Mockery::mock( WP_Post::class ) );
		Functions\when( 'is_post_type_archive' )->justReturn( true );
		Functions\when( 'get_query_var' )->justReturn( 'product' );
		Functions\expect( 'get_post_type_object' )->once()->with( 'product' )->andReturn( $product_type );

		$this->assertSame( $product_type, $this->renderer()->queried_archive() );
	}

	public function test_other_archives_keep_their_queried_object(): void {
		$term = Mockery::mock( WP_Term::class );
		Functions\when( 'get_queried_object' )->justReturn( $term );

		$this->assertSame( $term, $this->renderer()->queried_archive() );
	}
}
