<?php
/**
 * Autoloader for Tokenwise classes and the vendor-prefixed library.
 *
 * Plugin classes:  Tokenwise\Foo_Bar               -> includes/class-foo-bar.php
 * Bundled library: Tokenwise\Vendor\League\...\Foo  -> vendor-prefixed/src/Foo.php
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise;

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( string $class_name ): void {
		$vendor_prefix = 'Tokenwise\\Vendor\\League\\HTMLToMarkdown\\';
		if ( str_starts_with( $class_name, $vendor_prefix ) ) {
			$relative = substr( $class_name, strlen( $vendor_prefix ) );
			$path     = PLUGIN_DIR . 'vendor-prefixed/src/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $path ) ) {
				require_once $path;
			}
			return;
		}

		$plugin_prefix = 'Tokenwise\\';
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
