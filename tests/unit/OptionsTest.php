<?php
/**
 * Tests for the post types enabled by default.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use LLMark\Options;

/**
 * @covers \LLMark\Options
 */
final class OptionsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_products_are_not_enabled_without_woocommerce(): void {
		Functions\when( 'get_option' )->justReturn( array() );
		$this->assertSame( array( 'post', 'page' ), ( new Options() )->enabled_post_types() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_products_are_enabled_by_default_on_a_store(): void {
		require_once dirname( __DIR__ ) . '/stubs/woocommerce.php';
		Functions\when( 'get_option' )->justReturn( array() );
		$this->assertSame( array( 'post', 'page', 'product' ), ( new Options() )->enabled_post_types() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_saved_post_types_win_over_the_store_default(): void {
		require_once dirname( __DIR__ ) . '/stubs/woocommerce.php';
		Functions\when( 'get_option' )->justReturn( array( 'enabled_post_types' => array( 'post', 'page' ) ) );
		$this->assertSame( array( 'post', 'page' ), ( new Options() )->enabled_post_types() );
	}
}
