<?php
/**
 * Uninstall routine: remove all plugin data.
 *
 * @package LLMark
 */

declare( strict_types=1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Delete the plugin's options and cached Markdown,
 * for the current site and (on multisite) every site in the network.
 */
function llmark_uninstall_site(): void {
	delete_option( 'llmark_settings' );
	delete_option( 'llmark_cache_generation' );

	global $wpdb;

	// Cached Markdown (`llmark_md_`) and llms.txt (`llmark_llms_`) are transients.
	$like = $wpdb->esc_like( '_transient_llmark_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$keys = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
	foreach ( $keys as $key ) {
		delete_option( $key );
		delete_option( str_replace( '_transient_', '_transient_timeout_', $key ) );
	}
}

/**
 * Run the uninstall cleanup across single-site or every site in the network.
 */
function llmark_uninstall_all(): void {
	if ( is_multisite() ) {
		foreach ( get_sites( array( 'fields' => 'ids' ) ) as $site_id ) {
			switch_to_blog( (int) $site_id );
			llmark_uninstall_site();
			restore_current_blog();
		}
		return;
	}

	llmark_uninstall_site();
}

llmark_uninstall_all();
