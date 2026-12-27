<?php
/**
 * Tests for the body sections other plugins can change.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Mockery;
use PHPUnit\Framework\TestCase;
use LLMark\Sections;
use WP_Post;

/**
 * @covers \LLMark\Sections
 */
final class SectionsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * @dataProvider filtered_sections
	 *
	 * @param mixed  $filtered What a third-party filter returns.
	 * @param string $expected Resulting body.
	 */
	public function test_filtered_sections_become_the_body( $filtered, string $expected ): void {
		Filters\expectApplied( 'llmark_content_sections' )->once()->andReturn( $filtered );
		$sections = Sections::for_post( array( 'title' => '# Hoodie' ), Mockery::mock( WP_Post::class ) );
		$this->assertSame( $expected, Sections::join( $sections ) );
	}

	/**
	 * @return array<string,array{0:mixed,1:string}>
	 */
	public static function filtered_sections(): array {
		return array(
			'added after the title' => array(
				array(
					'title'    => "# Hoodie\n",
					'shipping' => "\n## Shipping\n\n2 days",
				),
				"# Hoodie\n\n## Shipping\n\n2 days\n",
			),
			'empty and non-text'    => array(
				array(
					'title' => '# Hoodie',
					'empty' => " \n",
					'wrong' => array( 'x' ),
				),
				"# Hoodie\n",
			),
			'not an array'          => array( null, '' ),
		);
	}
}
