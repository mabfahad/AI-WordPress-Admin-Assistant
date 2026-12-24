<?php
/**
 * Removes plugin data when the plugin is deleted.
 *
 * @package AIAdminAssistant
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Delete the plugin's tables, settings, scheduled events and transients
 * (rate-limit counters, pending OpenRouter connections, cached key usage
 * and model lists) for the current site.
 *
 * @return void
 */
function ai_admin_assistant_uninstall_site(): void {
	global $wpdb;

	delete_option( 'ai_admin_assistant_settings' );
	delete_option( 'ai_admin_assistant_db_version' );
	delete_metadata( 'user', 0, 'ai_admin_assistant_hidden_items', '', true );
	delete_option( 'ai_admin_assistant_log_state' );
	delete_option( 'ai_admin_assistant_log.lock' );
	wp_clear_scheduled_hook( 'ai_admin_assistant_cleanup' );
	wp_clear_scheduled_hook( 'ai_admin_assistant_read_logs' );
	wp_clear_scheduled_hook( 'ai_admin_assistant_weekly_report' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own tables.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i, %i, %i', $wpdb->prefix . 'ai_admin_assistant_activity', $wpdb->prefix . 'ai_admin_assistant_conversations', $wpdb->prefix . 'ai_admin_assistant_errors' ) );

	// Transients have no "delete by prefix" API. With an object cache they
	// expire on their own within an hour.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_ai_admin_assistant_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_ai_admin_assistant_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $ai_admin_assistant_site_id ) {
		switch_to_blog( $ai_admin_assistant_site_id );
		ai_admin_assistant_uninstall_site();
		restore_current_blog();
	}
} else {
	ai_admin_assistant_uninstall_site();
}
