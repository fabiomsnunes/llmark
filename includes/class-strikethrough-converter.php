<?php
/**
 * GFM strikethrough for `<del>`, `<s>` and `<strike>`.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

use LLMark\Vendor\League\HTMLToMarkdown\Converter\ConverterInterface;
use LLMark\Vendor\League\HTMLToMarkdown\ElementInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Converts deleted text to `~~text~~`.
 */
final class Strikethrough_Converter implements ConverterInterface {

	/**
	 * Convert one element.
	 *
	 * @param ElementInterface $element Element.
	 */
	public function convert( ElementInterface $element ): string {
		$value = $element->getValue();
		if ( '' === trim( $value ) ) {
			return $value;
		}

		$leading  = preg_match( '/^\s+/', $value, $start ) ? $start[0] : '';
		$trailing = preg_match( '/\s+$/', $value, $end ) ? $end[0] : '';
		return $leading . '~~' . trim( $value ) . '~~' . $trailing;
	}

	/**
	 * Tags this converter handles.
	 *
	 * @return string[]
	 */
	public function getSupportedTags(): array {
		return array( 'del', 's', 'strike' );
	}
}
