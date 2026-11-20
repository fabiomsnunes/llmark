<?php
/**
 * PHPUnit bootstrap for LLMark unit tests (Brain Monkey, no database).
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark\Tests;

defined( 'LLMARK_TESTS' ) || define( 'LLMARK_TESTS', true );

// Minimal constants/guards the plugin expects at load time.
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WP core constant stub for tests.
defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/' );
defined( 'LLMark\\PLUGIN_DIR' ) || define( 'LLMark\\PLUGIN_DIR', dirname( __DIR__ ) . '/' );
defined( 'LLMark\\VERSION' ) || define( 'LLMark\\VERSION', '0.0.0-test' );
defined( 'LLMark\\PLUGIN_URL' ) || define( 'LLMark\\PLUGIN_URL', 'https://example.test/wp-content/plugins/llmark/' );

// WordPress time constants used by the plugin (core constant stubs for tests).
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
defined( 'MINUTE_IN_SECONDS' ) || define( 'MINUTE_IN_SECONDS', 60 );
defined( 'HOUR_IN_SECONDS' ) || define( 'HOUR_IN_SECONDS', 3600 );
defined( 'DAY_IN_SECONDS' ) || define( 'DAY_IN_SECONDS', 86400 );
defined( 'WEEK_IN_SECONDS' ) || define( 'WEEK_IN_SECONDS', 604800 );
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

// Load the plugin's own classes through its autoloader.
require_once dirname( __DIR__ ) . '/includes/autoload.php';
