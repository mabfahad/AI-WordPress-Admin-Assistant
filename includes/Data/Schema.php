<?php
/**
 * Database tables.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the plugin's tables, and removes old rows.
 *
 * Activation hooks do not run on plugin updates, so the schema version is
 * also checked on admin_init and REST requests.
 */
class Schema {

	public const VERSION        = '2';
	public const VERSION_OPTION = 'ai_admin_assistant_db_version';
	public const CLEANUP_HOOK   = 'ai_admin_assistant_cleanup';

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_install' ) );
		add_action( 'rest_api_init', array( $this, 'maybe_install' ) );
		add_action( self::CLEANUP_HOOK, array( $this, 'cleanup' ) );
	}

	/**
	 * Activity table name.
	 *
	 * @return string
	 */
	public static function activity_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'ai_admin_assistant_activity';
	}

	/**
	 * Conversations table name.
	 *
	 * @return string
	 */
	public static function conversations_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'ai_admin_assistant_conversations';
	}

	/**
	 * Errors table name.
	 *
	 * @return string
	 */
	public static function errors_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'ai_admin_assistant_errors';
	}

	/**
	 * Install or upgrade when the stored version is behind.
	 *
	 * @return void
	 */
	public function maybe_install(): void {
		if ( self::VERSION !== get_option( self::VERSION_OPTION ) ) {
			$this->install();
		}

		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
		}
	}

	/**
	 * Create or update the tables.
	 *
	 * @return void
	 */
	public function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset    = $wpdb->get_charset_collate();
		$activity   = self::activity_table();
		$convs      = self::conversations_table();
		$errors     = self::errors_table();
		$statements = array(
			"CREATE TABLE {$activity} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				tool varchar(100) NOT NULL DEFAULT '',
				arguments text NOT NULL,
				is_error tinyint(1) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				PRIMARY KEY  (id),
				KEY user_id (user_id),
				KEY created_at (created_at)
			) {$charset};",
			"CREATE TABLE {$convs} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				title varchar(200) NOT NULL DEFAULT '',
				messages longtext NOT NULL,
				created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				PRIMARY KEY  (id),
				KEY user_updated (user_id,updated_at),
				KEY updated_at (updated_at)
			) {$charset};",
			"CREATE TABLE {$errors} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				fingerprint char(32) NOT NULL DEFAULT '',
				origin varchar(20) NOT NULL DEFAULT '',
				severity tinyint(3) unsigned NOT NULL DEFAULT 4,
				type varchar(40) NOT NULL DEFAULT '',
				message text NOT NULL,
				file varchar(255) NOT NULL DEFAULT '',
				line int(10) unsigned NOT NULL DEFAULT 0,
				source_type varchar(20) NOT NULL DEFAULT '',
				source varchar(100) NOT NULL DEFAULT '',
				occurrences bigint(20) unsigned NOT NULL DEFAULT 0,
				first_seen datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				last_seen datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				PRIMARY KEY  (id),
				UNIQUE KEY fingerprint_origin (fingerprint,origin),
				KEY last_seen (last_seen)
			) {$charset};",
		);

		dbDelta( $statements );
		update_option( self::VERSION_OPTION, self::VERSION, false );
	}

	/**
	 * Days to keep activity, conversations and recorded errors.
	 *
	 * @return int 0 keeps them forever.
	 */
	public static function retention_days(): int {
		$settings = get_option( 'ai_admin_assistant_settings', array() );
		$days     = is_array( $settings ) && isset( $settings['retention_days'] ) ? (int) $settings['retention_days'] : 90;

		/**
		 * Filters how many days activity, conversations and recorded errors are kept.
		 *
		 * @param int $days Days. 0 keeps them forever.
		 */
		return max( 0, (int) apply_filters( 'ai_admin_assistant_retention_days', $days ) );
	}

	/**
	 * Delete rows older than the retention period.
	 *
	 * @return void
	 */
	public function cleanup(): void {
		global $wpdb;

		$days = self::retention_days();

		if ( 0 === $days ) {
			return;
		}

		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables, bulk delete.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::activity_table(), $cutoff ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE updated_at < %s', self::conversations_table(), $cutoff ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_seen < %s', self::errors_table(), $cutoff ) );
		// phpcs:enable
	}
}
