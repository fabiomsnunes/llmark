<?php
/**
 * Tests for the settings sanitiser and the exclude meta box save guards.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use Tokenwise\Eligibility;
use Tokenwise\Options;
use Tokenwise\Settings;

/**
 * @covers \Tokenwise\Settings
 */
final class SettingsTest extends TestCase {

	/** @var array<int,array<string,mixed>> Captured update_post_meta calls. */
	private array $updated = array();

	/** @var array<int,array<string,mixed>> Captured delete_post_meta calls. */
	private array $deleted = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		$this->updated = array();
		$this->deleted = array();

		Functions\when( 'sanitize_key' )->alias(
			static fn ( $value ) => strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $value ) )
		);
		Functions\when( 'sanitize_text_field' )->alias(
			static fn ( $value ) => trim( (string) $value )
		);
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( '__' )->returnArg();

		Functions\when( 'get_post_types' )->justReturn(
			array(
				'post'       => (object) array(),
				'page'       => (object) array(),
				'attachment' => (object) array(),
			)
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		Mockery::close();
		parent::tearDown();
	}

	private function settings(): Settings {
		return new Settings( new Options() );
	}

	public function test_non_array_input_returns_defaults(): void {
		$this->assertSame( Options::defaults(), $this->settings()->sanitize( 'nonsense' ) );
		$this->assertSame( Options::defaults(), $this->settings()->sanitize( null ) );
	}

	public function test_missing_keys_keep_their_defaults(): void {
		$clean = $this->settings()->sanitize( array() );

		// Toggles absent from input become false; arrays become empty.
		$this->assertFalse( $clean['respect_noindex'] );
		$this->assertFalse( $clean['frontmatter'] );
		$this->assertSame( array(), $clean['enabled_post_types'] );
		$this->assertSame( array(), $clean['ignore_selectors'] );
		// All schema keys are present.
		$this->assertSame( array_keys( Options::defaults() ), array_keys( $clean ) );
	}

	public function test_toggles_cast_to_strict_bool(): void {
		$clean = $this->settings()->sanitize(
			array(
				'respect_noindex'    => '1',
				'accept_negotiation' => 'on',
				'llms_txt'           => 0,
				'frontmatter'        => '',
			)
		);

		$this->assertTrue( $clean['respect_noindex'] );
		$this->assertTrue( $clean['accept_negotiation'] );
		$this->assertFalse( $clean['llms_txt'] );
		$this->assertFalse( $clean['frontmatter'] );
		$this->assertSame(
			array( true, true, false, false ),
			array(
				$clean['respect_noindex'],
				$clean['accept_negotiation'],
				$clean['llms_txt'],
				$clean['frontmatter'],
			)
		);
	}

	public function test_bogus_post_types_are_filtered_out(): void {
		$clean = $this->settings()->sanitize(
			array(
				'enabled_post_types' => array( 'post', 'attachment', 'does_not_exist', 'page' ),
			)
		);

		$this->assertSame( array( 'post', 'page' ), $clean['enabled_post_types'] );
	}

	public function test_duplicate_post_types_are_deduplicated(): void {
		$clean = $this->settings()->sanitize(
			array(
				'enabled_post_types' => array( 'post', 'post', 'page' ),
			)
		);

		$this->assertSame( array( 'post', 'page' ), $clean['enabled_post_types'] );
	}

	public function test_non_array_post_types_become_empty(): void {
		$clean = $this->settings()->sanitize( array( 'enabled_post_types' => 'post' ) );
		$this->assertSame( array(), $clean['enabled_post_types'] );
	}

	public function test_selectors_split_trimmed_and_emptied(): void {
		$clean = $this->settings()->sanitize(
			array(
				'ignore_selectors' => "nav\r\n  footer  \n\n\nheader\n",
			)
		);

		$this->assertSame( array( 'nav', 'footer', 'header' ), $clean['ignore_selectors'] );
	}

	public function test_duplicate_selectors_are_deduplicated(): void {
		$clean = $this->settings()->sanitize(
			array(
				'ignore_selectors' => "nav\nnav\nfooter",
			)
		);

		$this->assertSame( array( 'nav', 'footer' ), $clean['ignore_selectors'] );
	}

	public function test_selectors_are_bounded_to_fifty(): void {
		$lines = array();
		for ( $i = 0; $i < 80; $i++ ) {
			$lines[] = 'sel' . $i;
		}

		$clean = $this->settings()->sanitize(
			array( 'ignore_selectors' => implode( "\n", $lines ) )
		);

		$this->assertCount( 50, $clean['ignore_selectors'] );
		$this->assertSame( 'sel0', $clean['ignore_selectors'][0] );
		$this->assertSame( 'sel49', $clean['ignore_selectors'][49] );
	}

	private function capture_meta_functions(): void {
		Functions\when( 'update_post_meta' )->alias(
			function ( $post_id, $key, $value ) {
				$this->updated[] = array( $post_id, $key, $value );
				return true;
			}
		);
		Functions\when( 'delete_post_meta' )->alias(
			function ( $post_id, $key ) {
				$this->deleted[] = array( $post_id, $key );
				return true;
			}
		);
	}

	public function test_save_meta_box_without_nonce_writes_nothing(): void {
		$this->capture_meta_functions();
		$_POST = array( 'tokenwise_exclude' => '1' );

		$this->settings()->save_meta_box( 42 );

		$this->assertSame( array(), $this->updated );
		$this->assertSame( array(), $this->deleted );
		$_POST = array();
	}

	public function test_save_meta_box_with_bad_nonce_writes_nothing(): void {
		$this->capture_meta_functions();
		Functions\when( 'wp_verify_nonce' )->justReturn( false );
		$_POST = array(
			'tokenwise_exclude_nonce' => 'bad',
			'tokenwise_exclude'       => '1',
		);

		$this->settings()->save_meta_box( 42 );

		$this->assertSame( array(), $this->updated );
		$this->assertSame( array(), $this->deleted );
		$_POST = array();
	}

	public function test_save_meta_box_without_capability_writes_nothing(): void {
		$this->capture_meta_functions();
		Functions\when( 'wp_verify_nonce' )->justReturn( true );
		Functions\when( 'current_user_can' )->justReturn( false );
		$_POST = array(
			'tokenwise_exclude_nonce' => 'good',
			'tokenwise_exclude'       => '1',
		);

		$this->settings()->save_meta_box( 42 );

		$this->assertSame( array(), $this->updated );
		$this->assertSame( array(), $this->deleted );
		$_POST = array();
	}

	public function test_save_meta_box_writes_meta_when_checked(): void {
		$this->capture_meta_functions();
		Functions\when( 'wp_verify_nonce' )->justReturn( true );
		Functions\when( 'current_user_can' )->justReturn( true );
		$_POST = array(
			'tokenwise_exclude_nonce' => 'good',
			'tokenwise_exclude'       => '1',
		);

		$this->settings()->save_meta_box( 42 );

		$this->assertSame( array( array( 42, Eligibility::EXCLUDE_META_KEY, '1' ) ), $this->updated );
		$this->assertSame( array(), $this->deleted );
		$_POST = array();
	}

	public function test_save_meta_box_deletes_meta_when_unchecked(): void {
		$this->capture_meta_functions();
		Functions\when( 'wp_verify_nonce' )->justReturn( true );
		Functions\when( 'current_user_can' )->justReturn( true );
		$_POST = array(
			'tokenwise_exclude_nonce' => 'good',
		);

		$this->settings()->save_meta_box( 42 );

		$this->assertSame( array(), $this->updated );
		$this->assertSame( array( array( 42, Eligibility::EXCLUDE_META_KEY ) ), $this->deleted );
		$_POST = array();
	}
}
