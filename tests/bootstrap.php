<?php
/**
 * PHPUnit bootstrap for Tokenwise unit tests (Brain Monkey, no database).
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise\Tests;

defined( 'TOKENWISE_TESTS' ) || define( 'TOKENWISE_TESTS', true );

// Minimal constants/guards the plugin expects at load time.
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WP core constant stub for tests.
defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/' );
defined( 'Tokenwise\\PLUGIN_DIR' ) || define( 'Tokenwise\\PLUGIN_DIR', dirname( __DIR__ ) . '/' );
defined( 'Tokenwise\\PLUGIN_URL' ) || define( 'Tokenwise\\PLUGIN_URL', 'https://example.test/wp-content/plugins/tokenwise/' );

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

// Load the plugin's own classes through its autoloader.
require_once dirname( __DIR__ ) . '/includes/autoload.php';
