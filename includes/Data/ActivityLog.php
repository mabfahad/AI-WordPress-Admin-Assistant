<?php
/**
 * Activity log storage.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Records which tools the assistant ran, for whom, and with which arguments.
 *
 * Only tool calls are logged, never questions or answers.
 */
class ActivityLog {

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'ai_admin_assistant_tool_executed', array( $this, 'log_success' ), 10, 2 );
		add_action( 'ai_admin_assistant_tool_failed', array( $this, 'log_failure' ), 10, 2 );
		add_action( 'deleted_user', array( $this, 'delete_for_user' ) );
	}

	/**
	 * Log a tool that ran.
	 *
	 * @param string $tool      Tool name.
	 * @param array  $arguments Arguments.
	 *
	 * @return void
	 */
	public function log_success( string $tool, array $arguments ): void {
		$this->record( get_current_user_id(), $tool, $arguments, false );
	}

	/**
	 * Log a tool that failed or was refused.
	 *
	 * @param string $tool      Tool name.
	 * @param array  $arguments Arguments.
	 *
	 * @return void
	 */
	public function log_failure( string $tool, array $arguments ): void {
		$this->record( get_current_user_id(), $tool, $arguments, true );
	}

	/**
	 * Insert a row.
	 *
	 * @param int    $user_id   User ID.
	 * @param string $tool      Tool name.
	 * @param array  $arguments Arguments.
	 * @param bool   $is_error  Whether the call failed.
	 *
	 * @return void
	 */
	public function record( int $user_id, string $tool, array $arguments, bool $is_error ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$wpdb->insert(
			Schema::activity_table(),
			array(
				'user_id'    => $user_id,
				'tool'       => substr( sanitize_key( $tool ), 0, 100 ),
				'arguments'  => (string) wp_json_encode( $arguments ),
				'is_error'   => $is_error ? 1 : 0,
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%d', '%s' )
		);
	}

	/**
	 * A page of rows, newest first.
	 *
	 * @param int $page     Page, from 1.
	 * @param int $per_page Rows per page.
	 * @param int $user_id  Only this user's rows, or 0 for everyone.
	 *
	 * @return array{rows: array, total: int}
	 */
	public function page( int $page, int $per_page, int $user_id = 0 ): array {
		global $wpdb;

		$table  = Schema::activity_table();
		$offset = max( 0, ( $page - 1 ) * $per_page );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, admin screen.
		if ( $user_id > 0 ) {
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT %d OFFSET %d', $table, $user_id, $per_page, $offset ), ARRAY_A );
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d', $table, $user_id ) );
		} else {
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $per_page, $offset ), ARRAY_A );
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		}
		// phpcs:enable

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Delete a user's rows.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return int Rows deleted.
	 */
	public function delete_for_user( int $user_id ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		return (int) $wpdb->delete( Schema::activity_table(), array( 'user_id' => $user_id ), array( '%d' ) );
	}
}
