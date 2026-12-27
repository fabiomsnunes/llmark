<?php
/**
 * Minimal stand-in for the WooCommerce main class, whose presence tells LLMark
 * that the site is a store.
 *
 * @package LLMark
 */

// phpcs:ignoreFile -- Replicates a third-party class shape for tests.

declare( strict_types=1 );

if ( ! class_exists( 'WooCommerce' ) ) {
	class WooCommerce {}
}
