<?php
/**
 * Plugin Name:       AI Admin Assistant
 * Plugin URI:        https://github.com/mabfahad/AI-WordPress-Admin-Assistant
 * Description:       An AI assistant for WordPress administrators that answers questions about your site using read-only, permission-aware tools.
 * Version:           1.4.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Md Abdullah Al Fahad
 * Author URI:        https://github.com/mabfahad
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ai-admin-assistant
 *
 * @package AIAdminAssistant
 */

defined( 'ABSPATH' ) || exit;

define( 'AI_ADMIN_ASSISTANT_VERSION', '1.4.0' );
define( 'AI_ADMIN_ASSISTANT_FILE', __FILE__ );
define( 'AI_ADMIN_ASSISTANT_PATH', plugin_dir_path( __FILE__ ) );
define( 'AI_ADMIN_ASSISTANT_URL', plugin_dir_url( __FILE__ ) );

/*
 * The plugin has no runtime Composer dependencies, so classes are loaded by a
 * small PSR-4 autoloader. A Composer autoloader is used instead when present
 * (development checkouts).
 */
if ( file_exists( AI_ADMIN_ASSISTANT_PATH . 'vendor/autoload.php' ) ) {
	require_once AI_ADMIN_ASSISTANT_PATH . 'vendor/autoload.php';
} else {
	spl_autoload_register(
		static function ( string $class_name ): void {
			$prefix = 'AIAdminAssistant\\';

			if ( 0 !== strpos( $class_name, $prefix ) ) {
				return;
			}

			$relative = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
			$file     = AI_ADMIN_ASSISTANT_PATH . 'includes/' . $relative . '.php';

			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

register_activation_hook(
	__FILE__,
	static function (): void {
		( new \AIAdminAssistant\Data\Schema() )->install();
	}
);

// Scheduled events are added again on the next admin page load after reactivation.
register_deactivation_hook(
	__FILE__,
	static function (): void {
		wp_clear_scheduled_hook( \AIAdminAssistant\Data\Schema::CLEANUP_HOOK );
		wp_clear_scheduled_hook( \AIAdminAssistant\WeeklyReport::HOOK );
		wp_clear_scheduled_hook( \AIAdminAssistant\Errors\LogReader::HOOK );
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		( new \AIAdminAssistant\Plugin() )->init();
	}
);
