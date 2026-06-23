<?php
/**
 * Uninstall routine: remove all plugin data.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Delete the single options row and any cached Markdown transients,
 * for the current site and (on multisite) every site in the network.
 */
function tokenwise_uninstall_site(): void {
	delete_option( 'tokenwise_settings' );

	global $wpdb;

	// Cached Markdown is stored in transients prefixed `tokenwise_md_`.
	$like = $wpdb->esc_like( '_transient_tokenwise_md_' ) . '%';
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
function tokenwise_uninstall_all(): void {
	if ( is_multisite() ) {
		foreach ( get_sites( array( 'fields' => 'ids' ) ) as $site_id ) {
			switch_to_blog( (int) $site_id );
			tokenwise_uninstall_site();
			restore_current_blog();
		}
		return;
	}

	tokenwise_uninstall_site();
}

tokenwise_uninstall_all();
