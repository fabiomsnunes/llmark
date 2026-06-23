<?php
/**
 * Main plugin coordinator.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise;

defined( 'ABSPATH' ) || exit;

/**
 * Bootstraps and wires the plugin's components together.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Retrieve the shared instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor — use {@see Plugin::instance()}.
	 */
	private function __construct() {}

	/**
	 * Register hooks and wire components. Runs once on `plugins_loaded`.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		load_plugin_textdomain( 'tokenwise' );

		/**
		 * Fires after Tokenwise has booted its components.
		 *
		 * @param Plugin $plugin The plugin instance.
		 */
		do_action( 'tokenwise_booted', $this );
	}

	/**
	 * Activation callback: flush rewrite rules once the routes exist.
	 */
	public static function activate(): void {
		flush_rewrite_rules();
	}

	/**
	 * Deactivation callback: drop our rewrite rules.
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}
}
