<?php
/**
 * Autoloader for LLMark's own classes.
 *
 * Plugin classes:  LLMark\Foo_Bar -> includes/class-foo-bar.php
 *
 * Bundled third-party libraries live under the `LLMark\Vendor\` namespace
 * and are autoloaded by Strauss's generated `vendor-prefixed/autoload.php`,
 * required below.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

defined( 'ABSPATH' ) || exit;

$llmark_vendor_autoload = PLUGIN_DIR . 'vendor-prefixed/autoload.php';
if ( is_readable( $llmark_vendor_autoload ) ) {
	require_once $llmark_vendor_autoload;
}

spl_autoload_register(
	static function ( string $class_name ): void {
		$plugin_prefix = 'LLMark\\';
		if ( ! str_starts_with( $class_name, $plugin_prefix ) ) {
			return;
		}

		$relative  = substr( $class_name, strlen( $plugin_prefix ) );
		$file_name = 'class-' . str_replace( '_', '-', strtolower( $relative ) ) . '.php';
		$path      = PLUGIN_DIR . 'includes/' . $file_name;
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);
