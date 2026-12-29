<?php
/**
 * Plugin Name:       LLMark – Markdown for AI Agents & LLMs
 * Plugin URI:        https://wordpress.org/plugins/llmark/
 * Description:       Converts your WordPress & WooCommerce content to clean Markdown on the fly for AI agents and LLMs. Humans still get your HTML.
 * Version:           1.1.1-beta.1
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * Author:            Fábio Nunes - WPlus
 * Author URI:        https://wplus.pt/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       llmark
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.1.1-beta.1';

define( 'LLMark\\PLUGIN_FILE', __FILE__ );
define( 'LLMark\\PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LLMark\\PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once PLUGIN_DIR . 'includes/autoload.php';
require_once PLUGIN_DIR . 'includes/functions.php';

register_activation_hook( __FILE__, array( Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Plugin::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		Plugin::instance()->boot();
	}
);
