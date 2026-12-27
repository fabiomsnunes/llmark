<?php
/**
 * Minimal stand-in for Yoast SEO's options reader, so the per-post-type
 * noindex branch can be exercised without the real plugin installed.
 *
 * @package LLMark
 */

// phpcs:ignoreFile -- Replicates a third-party class shape for tests.

declare( strict_types=1 );

if ( ! class_exists( 'WPSEO_Options' ) ) {
	/**
	 * Test double for \WPSEO_Options.
	 */
	class WPSEO_Options {

		/** @var array<string,mixed> Values returned by get(). */
		public static $values = array();

		/**
		 * Mimic WPSEO_Options::get().
		 *
		 * @param string $key           Option key.
		 * @param mixed  $default_value Value when the key is unset.
		 * @return mixed
		 */
		public static function get( $key, $default_value = null ) {
			return self::$values[ $key ] ?? $default_value;
		}
	}
}

if ( ! class_exists( 'WPSEO_Taxonomy_Meta' ) ) {
	/**
	 * Test double for \WPSEO_Taxonomy_Meta.
	 */
	class WPSEO_Taxonomy_Meta {

		/** @var string Noindex choice returned for any term. */
		public static $noindex = 'default';

		/**
		 * Mimic WPSEO_Taxonomy_Meta::get_term_meta().
		 *
		 * @return string
		 */
		public static function get_term_meta() {
			return self::$noindex;
		}
	}
}
