<?php
/**
 * Tests for the safe YAML frontmatter emitter.
 *
 * Every case is round-tripped through a real YAML parser to prove the output
 * parses back to the input — string equality alone wouldn't catch invalid YAML.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;
use Tokenwise\Frontmatter;

/**
 * @covers \Tokenwise\Frontmatter
 */
final class FrontmatterTest extends TestCase {

	private Frontmatter $frontmatter;

	protected function setUp(): void {
		parent::setUp();
		$this->frontmatter = new Frontmatter();
	}

	/**
	 * Strip the `---` fences and parse the YAML body.
	 *
	 * @param string $block Rendered frontmatter block.
	 * @return array<string,mixed>
	 */
	private function parse( string $block ): array {
		$this->assertStringStartsWith( "---\n", $block );
		$this->assertStringEndsWith( "\n---\n", $block );
		$body = substr( $block, 4, -5 );
		return (array) Yaml::parse( $body );
	}

	public function test_empty_data_returns_empty_string(): void {
		$this->assertSame( '', $this->frontmatter->render( array() ) );
	}

	public function test_null_values_are_omitted(): void {
		$parsed = $this->parse(
			$this->frontmatter->render(
				array(
					'title'       => 'Hello',
					'description' => null,
				)
			)
		);
		$this->assertSame( array( 'title' => 'Hello' ), $parsed );
	}

	/**
	 * @dataProvider hostile_scalars
	 */
	public function test_scalars_round_trip( string $value, string $why ): void {
		$parsed = $this->parse( $this->frontmatter->render( array( 'field' => $value ) ) );
		$this->assertSame( $value, $parsed['field'], $why );
	}

	/**
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function hostile_scalars(): array {
		return array(
			'colon space'    => array( 'Pricing: the truth', 'Colon+space must be quoted.' ),
			'trailing colon' => array( 'Note:', 'Trailing colon must be quoted.' ),
			'double quote'   => array( 'He said "hi"', 'Embedded quotes must escape.' ),
			'single quote'   => array( "O'Brien's guide", 'Apostrophes are fine when double-quoted.' ),
			'hash comment'   => array( 'Total # of items', 'Hash after space starts a comment.' ),
			'leading hash'   => array( '#hashtag', 'Leading hash is an indicator.' ),
			'leading dash'   => array( '- not a list', 'Leading dash is a sequence indicator.' ),
			'leading bang'   => array( '!important', 'Leading bang is a tag indicator.' ),
			'leading at'     => array( '@handle', 'Leading at is reserved.' ),
			'brace flow'     => array( '{not a map}', 'Leading brace is flow mapping.' ),
			'bracket flow'   => array( '[not a list]', 'Leading bracket is flow sequence.' ),
			'reserved true'  => array( 'true', 'The word true must stay a string.' ),
			'reserved no'    => array( 'no', 'The word no must stay a string.' ),
			'numeric string' => array( '007', 'Numeric-looking strings keep leading zeros.' ),
			'float string'   => array( '3.14', 'Float-looking strings stay strings.' ),
			'unicode'        => array( 'Café ☕ déjà', 'Unicode passes through.' ),
			'backslash'      => array( 'path\\to\\thing', 'Backslashes are escaped.' ),
			'plain sentence' => array( 'A perfectly normal title', 'Plain strings need no quoting.' ),
			'url'            => array( 'https://example.com/a/b?c=d&e=f', 'URLs round-trip unquoted.' ),
		);
	}

	public function test_yaml_injection_is_neutralised(): void {
		// A title that tries to inject a second key must not become one.
		$malicious = "pwned\nadmin: true";
		$parsed    = $this->parse( $this->frontmatter->render( array( 'title' => $malicious ) ) );
		$this->assertSame( $malicious, $parsed['title'] );
		$this->assertArrayNotHasKey( 'admin', $parsed );
	}

	public function test_booleans_and_numbers_keep_type(): void {
		$parsed = $this->parse(
			$this->frontmatter->render(
				array(
					'on_sale'    => true,
					'indexed'    => false,
					'word_count' => 1234,
					'rating'     => 4.5,
				)
			)
		);
		$this->assertTrue( $parsed['on_sale'] );
		$this->assertFalse( $parsed['indexed'] );
		$this->assertSame( 1234, $parsed['word_count'] );
		$this->assertSame( 4.5, $parsed['rating'] );
	}

	public function test_sequences_round_trip(): void {
		$parsed = $this->parse(
			$this->frontmatter->render(
				array(
					'categories' => array( 'News: World', 'Tech', 'true' ),
				)
			)
		);
		$this->assertSame( array( 'News: World', 'Tech', 'true' ), $parsed['categories'] );
	}

	public function test_nested_maps_round_trip(): void {
		$data   = array(
			'type'       => 'product',
			'attributes' => array(
				'Color' => array( 'Red', 'Blue' ),
				'Size'  => array( 'S', 'M', 'L' ),
			),
		);
		$parsed = $this->parse( $this->frontmatter->render( $data ) );
		$this->assertSame( $data, $parsed );
	}

	public function test_empty_arrays_are_omitted(): void {
		$parsed = $this->parse(
			$this->frontmatter->render(
				array(
					'title' => 'Hi',
					'tags'  => array(),
				)
			)
		);
		$this->assertArrayNotHasKey( 'tags', $parsed );
	}
}
