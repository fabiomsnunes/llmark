<?php
/**
 * Minimal stand-in for AIOSEO's post model, so the eligibility gate's AIOSEO
 * branch can be exercised without the real plugin installed.
 *
 * @package Tokenwise
 */

// phpcs:ignoreFile -- Replicates a third-party class shape for tests.

declare( strict_types=1 );

namespace AIOSEO\Plugin\Common\Models;

if ( ! class_exists( __NAMESPACE__ . '\\Post' ) ) {
	/**
	 * Test double for \AIOSEO\Plugin\Common\Models\Post.
	 */
	class Post {

		/** @var object|null Object returned by getPost() in the next call. */
		public static $next = null;

		/**
		 * Mimic AIOSEO::getPost().
		 *
		 * @param int $post_id Post ID.
		 * @return object|null
		 */
		public static function getPost( int $post_id ) {
			unset( $post_id );
			return self::$next;
		}
	}
}
