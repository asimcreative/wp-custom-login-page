<?php
/**
 * Uninstall: remove the plugin's settings, lockout log and counters.
 *
 * Failed-attempt counters and lockouts are transients and expire on their
 * own; the leftovers in the options table are removed here as well. With
 * an object cache they live in the cache and simply expire.
 *
 * @package AsimSaleem\CustomLoginPage
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Delete the options and transient rows of the current site.
 *
 * @return void
 */
function wpclp_uninstall_site() {
	global $wpdb;

	delete_option( 'wpclp_settings' );
	delete_option( 'wpclp_lockouts' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup of expired transient rows.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_wpclp_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_wpclp_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	global $wpdb;

	$wpclp_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $wpclp_site_ids as $wpclp_site_id ) {
		switch_to_blog( (int) $wpclp_site_id );
		wpclp_uninstall_site();
		restore_current_blog();
	}

	// On a network the counters are site transients, stored in the sitemeta table.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup of expired transient rows.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
			$wpdb->esc_like( '_site_transient_wpclp_' ) . '%',
			$wpdb->esc_like( '_site_transient_timeout_wpclp_' ) . '%'
		)
	);
} else {
	wpclp_uninstall_site();
}
