<?php
/**
 * Minimal stand-in for Rank Math's settings reader.
 *
 * @package LLMark
 */

// phpcs:ignoreFile -- Replicates a third-party class shape for tests.

declare( strict_types=1 );

namespace RankMath;

if ( ! class_exists( __NAMESPACE__ . '\\Helper' ) ) {
	/**
	 * Test double for \RankMath\Helper.
	 */
	class Helper {

		/** @var array<string,mixed> Values returned by get_settings(). */
		public static $settings = array();

		/**
		 * Mimic Helper::is_invalid_registration(), with the setup done.
		 */
		public static function is_invalid_registration() {
			return false;
		}

		/**
		 * Mimic Helper::get_settings().
		 *
		 * @param string $key           Setting key.
		 * @param mixed  $default_value Value when the key is unset.
		 * @return mixed
		 */
		public static function get_settings( $key = '', $default_value = false ) {
			return self::$settings[ $key ] ?? $default_value;
		}
	}
}
