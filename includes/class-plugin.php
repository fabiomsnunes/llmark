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
	 * Shared services, lazily created.
	 *
	 * @var array<string,object>
	 */
	private array $services = array();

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
	 * Shared options reader.
	 */
	public function options(): Options {
		return $this->services['options'] ??= new Options();
	}

	/**
	 * Shared eligibility gate.
	 */
	public function eligibility(): Eligibility {
		return $this->services['eligibility'] ??= new Eligibility( $this->options() );
	}

	/**
	 * Shared Accept-header negotiator.
	 */
	public function negotiator(): Negotiator {
		return $this->services['negotiator'] ??= new Negotiator();
	}

	/**
	 * Shared HTML→Markdown converter.
	 */
	public function converter(): Converter {
		return $this->services['converter'] ??= new Converter( $this->options() );
	}

	/**
	 * Shared YAML frontmatter emitter.
	 */
	public function frontmatter(): Frontmatter {
		return $this->services['frontmatter'] ??= new Frontmatter();
	}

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
