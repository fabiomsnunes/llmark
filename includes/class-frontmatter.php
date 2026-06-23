<?php
/**
 * Safe YAML frontmatter emitter.
 *
 * Hand-rolled YAML serialisers are the classic source of broken Markdown
 * frontmatter (a colon in a title, a quote in a description, a stray newline).
 * This emitter quotes and escapes every scalar that could be misread, supports
 * nested maps and sequences, and never trusts its input — the canonical `url`
 * is a load-bearing citation field, so it must always parse.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal, safety-first YAML emitter scoped to frontmatter needs.
 */
final class Frontmatter {

	/**
	 * Render a data map as a fenced YAML frontmatter block.
	 *
	 * Keys whose value is null are omitted. The output is bounded by `---`
	 * delimiters and terminated with a newline.
	 *
	 * @param array<string,mixed> $data Ordered frontmatter fields.
	 * @return string The `---\n…\n---\n` block, or '' when nothing to emit.
	 */
	public function render( array $data ): string {
		$lines = $this->emit_map( $data, 0 );
		if ( array() === $lines ) {
			return '';
		}

		return "---\n" . implode( "\n", $lines ) . "\n---\n";
	}

	/**
	 * Emit an associative array as indented `key: value` lines.
	 *
	 * @param array<string,mixed> $map    Map to emit.
	 * @param int                 $indent Current indent depth.
	 * @return string[] Rendered lines.
	 */
	private function emit_map( array $map, int $indent ): array {
		$pad   = str_repeat( '  ', $indent );
		$lines = array();

		foreach ( $map as $key => $value ) {
			if ( null === $value ) {
				continue;
			}

			$key_token = $this->scalar( (string) $key );

			if ( is_array( $value ) ) {
				if ( array() === $value ) {
					continue;
				}
				$lines[] = $pad . $key_token . ':';
				$lines   = array_merge(
					$lines,
					$this->is_list( $value )
						? $this->emit_sequence( $value, $indent + 1 )
						: $this->emit_map( $value, $indent + 1 )
				);
				continue;
			}

			$lines[] = $pad . $key_token . ': ' . $this->scalar( $value );
		}

		return $lines;
	}

	/**
	 * Emit a list as a block sequence (`- item` lines), recursing into nested
	 * maps/sequences as needed.
	 *
	 * @param array<int,mixed> $list   List to emit.
	 * @param int              $indent Current indent depth.
	 * @return string[] Rendered lines.
	 */
	private function emit_sequence( array $list, int $indent ): array {
		$pad   = str_repeat( '  ', $indent );
		$lines = array();

		foreach ( $list as $item ) {
			if ( null === $item ) {
				continue;
			}

			if ( is_array( $item ) ) {
				$nested  = $this->is_list( $item )
					? $this->emit_sequence( $item, $indent + 1 )
					: $this->emit_map( $item, $indent + 1 );
				$lines[] = $pad . '-';
				$lines   = array_merge( $lines, $nested );
				continue;
			}

			$lines[] = $pad . '- ' . $this->scalar( $item );
		}

		return $lines;
	}

	/**
	 * Render a scalar as a safe YAML token, quoting whenever ambiguity is
	 * possible.
	 *
	 * @param mixed $value Scalar value.
	 */
	private function scalar( $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}

		if ( is_int( $value ) || is_float( $value ) ) {
			return (string) $value;
		}

		$string = (string) $value;

		if ( '' === $string ) {
			return '""';
		}

		return $this->needs_quoting( $string ) ? $this->double_quote( $string ) : $string;
	}

	/**
	 * Whether a string must be quoted to survive a YAML parser.
	 *
	 * @param string $string Candidate scalar.
	 */
	private function needs_quoting( string $string ): bool {
		// Leading/trailing whitespace, or any control/newline character.
		if ( $string !== trim( $string ) || 1 === preg_match( '/[\x00-\x1f\x7f]/', $string ) ) {
			return true;
		}

		// A colon followed by a space, or a trailing colon, starts a new mapping.
		if ( str_contains( $string, ': ' ) || str_ends_with( $string, ':' ) ) {
			return true;
		}

		// A hash preceded by whitespace starts a comment.
		if ( 1 === preg_match( '/(^|\s)#/', $string ) ) {
			return true;
		}

		// YAML indicator characters when they lead the value.
		if ( 1 === preg_match( '/^[\-?:,\[\]{}#&*!|>\'"%@`]/', $string ) ) {
			return true;
		}

		// Reserved words and number-like strings that would change type.
		$lower = strtolower( $string );
		if ( in_array( $lower, array( 'true', 'false', 'null', 'yes', 'no', 'on', 'off', '~' ), true ) ) {
			return true;
		}

		return is_numeric( $string );
	}

	/**
	 * Double-quote a string with the minimal YAML escapes.
	 *
	 * @param string $string String to quote.
	 */
	private function double_quote( string $string ): string {
		$escaped = strtr(
			$string,
			array(
				'\\' => '\\\\',
				'"'  => '\\"',
				"\n" => '\\n',
				"\r" => '\\r',
				"\t" => '\\t',
			)
		);

		return '"' . $escaped . '"';
	}

	/**
	 * Whether an array is a sequential list (vs an associative map).
	 *
	 * @param array<mixed> $value Array to inspect.
	 */
	private function is_list( array $value ): bool {
		return array_is_list( $value );
	}
}
