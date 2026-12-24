<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Test assertions on the plugin's own tables and core privacy hooks.

namespace AIAdminAssistant\Tests\Integration;

use AIAdminAssistant\Data\ActivityLog;
use AIAdminAssistant\Data\Schema;
use AIAdminAssistant\Privacy;

/**
 * Activity log: tables, logging hooks, retention and GDPR export/erase.
 */
final class ActivityLogTest extends IntegrationTestCase {

	private ActivityLog $log;

	protected function setUp(): void {
		parent::setUp();

		( new Schema() )->install();
		$this->log = new ActivityLog();
	}

	public function test_tables_exist(): void {
		global $wpdb;

		foreach ( array( Schema::activity_table(), Schema::conversations_table(), Schema::errors_table() ) as $table ) {
			$this->assertSame( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) );
		}
		$this->assertSame( Schema::VERSION, get_option( Schema::VERSION_OPTION ) );
	}

	public function test_tool_hooks_are_logged_for_the_current_user(): void {
		$user_id = $this->act_as( 'administrator' );

		do_action( 'ai_admin_assistant_tool_executed', 'get_plugins', array( 'status' => 'update' ), array() );
		do_action( 'ai_admin_assistant_tool_failed', 'get_error_log', array(), new \RuntimeException( 'x' ) );

		$rows = $this->log->page( 1, 10, $user_id )['rows'];

		$this->assertCount( 2, $rows );
		$this->assertSame( 'get_error_log', $rows[0]['tool'] );
		$this->assertSame( '1', (string) $rows[0]['is_error'] );
		$this->assertSame( '{"status":"update"}', $rows[1]['arguments'] );
	}

	public function test_cleanup_removes_only_old_rows(): void {
		global $wpdb;
		$user_id = $this->make_user( 'administrator' );

		$this->log->record( $user_id, 'get_posts', array(), false );
		$this->log->record( $user_id, 'get_users', array(), false );
		$wpdb->update(
			Schema::activity_table(),
			array( 'created_at' => '2000-01-01 00:00:00' ),
			array(
				'user_id' => $user_id,
				'tool'    => 'get_users',
			)
		);

		( new Schema() )->cleanup();

		$this->assertSame( array( 'get_posts' ), array_column( $this->log->page( 1, 10, $user_id )['rows'], 'tool' ) );
	}

	public function test_rows_go_when_the_user_is_deleted(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$user_id = $this->make_user( 'editor' );
		$this->log->record( $user_id, 'get_posts', array(), false );

		wp_delete_user( $user_id );

		$this->assertSame( 0, $this->log->page( 1, 10, $user_id )['total'] );
	}

	public function test_personal_data_export_and_erase(): void {
		$user_id = $this->make_user( 'editor' );
		$email   = get_userdata( $user_id )->user_email;
		$privacy = new Privacy();

		$this->log->record( $user_id, 'get_posts', array( 'search' => 'tehari' ), false );

		$this->assertArrayHasKey( 'ai-admin-assistant-activity', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$this->assertArrayHasKey( 'ai-admin-assistant-activity', apply_filters( 'wp_privacy_personal_data_erasers', array() ) );

		$export = $privacy->export_activity( $email );
		$this->assertTrue( $export['done'] );
		$this->assertCount( 1, $export['data'] );
		$this->assertStringContainsString( 'tehari', wp_json_encode( $export['data'] ) );

		$this->assertSame( 1, $privacy->erase_activity( $email )['items_removed'] );
		$this->assertSame( 0, $this->log->page( 1, 10, $user_id )['total'] );
		$this->assertSame( array(), $privacy->export_activity( 'nobody@example.test' )['data'] );
	}
}
