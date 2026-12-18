<?php
/**
 * Removes plugin data when the plugin is deleted.
 *
 * @package AIWordPressAssistant
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $ai_wp_assistant_site_id ) {
		switch_to_blog( $ai_wp_assistant_site_id );
		delete_option( 'ai_wp_assistant_settings' );
		restore_current_blog();
	}
} else {
	delete_option( 'ai_wp_assistant_settings' );
}
