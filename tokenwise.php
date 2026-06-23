<?php
/**
 * Plugin Name:       Tokenwise – Markdown for AI Agents & LLMs
 * Plugin URI:        https://wordpress.org/plugins/tokenwise/
 * Description:       Serve clean, token-light Markdown to AI agents via .md URLs, Accept headers and llms.txt. Humans keep your normal HTML. Respects noindex.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * Author:            Fábio Nunes
 * Author URI:        https://wplus.pt/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tokenwise
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.0.0';

define( 'Tokenwise\\PLUGIN_FILE', __FILE__ );
define( 'Tokenwise\\PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'Tokenwise\\PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once PLUGIN_DIR . 'includes/autoload.php';

register_activation_hook( __FILE__, array( Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Plugin::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		Plugin::instance()->boot();
	}
);
