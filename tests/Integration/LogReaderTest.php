<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.WP.AlternativeFunctions -- Test fixtures: temporary log files and the plugin's own table.

namespace AIAdminAssistant\Tests\Integration;

use AIAdminAssistant\Data\ErrorStore;
use AIAdminAssistant\Data\Schema;
use AIAdminAssistant\Errors\LogParser;
use AIAdminAssistant\Errors\LogReader;

/**
 * Reading logs in steps and grouping their errors.
 *
 * Fixture messages carry a marker so rows from the site's real logs are left alone.
 */
final class LogReaderTest extends IntegrationTestCase {

	private const MARKER = 'aiaatestmarker';

	private string $log;

	private string $store_log;

	private mixed $saved_state;

	protected function setUp(): void {
		parent::setUp();

		( new Schema() )->install();
		$this->saved_state = get_option( LogReader::STATE_OPTION, null );
		$this->log         = (string) tempnam( sys_get_temp_dir(), 'aiaa' );
		$this->store_log   = (string) tempnam( sys_get_temp_dir(), 'aiaa' );
	}

	protected function tearDown(): void {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE message LIKE %s', Schema::errors_table(), '%' . self::MARKER . '%' ) );
		unlink( $this->log );
		unlink( $this->store_log );

		if ( null === $this->saved_state ) {
			delete_option( LogReader::STATE_OPTION );
		} else {
			update_option( LogReader::STATE_OPTION, $this->saved_state, false );
		}

		parent::tearDown();
	}

	private function reader(): LogReader {
		return new LogReader(
			new ErrorStore(),
			null,
			array(
				array(
					'path'   => $this->log,
					'format' => LogParser::PHP,
					'shared' => true,
					'source' => '',
				),
				array(
					'path'   => $this->store_log,
					'format' => LogParser::WOOCOMMERCE,
					'shared' => false,
					'source' => 'fatal-errors',
				),
			)
		);
	}

	private function php_line( string $message, string $file, int $age = 60 ): string {
		return '[' . gmdate( 'd-M-Y H:i:s', time() - $age ) . ' UTC] PHP Warning:  ' . self::MARKER . ' ' . $message . ' in ' . $file . " on line 7\n";
	}

	private function problems( int $days = 30 ): array {
		return ( new ErrorStore() )->find( time() - $days * DAY_IN_SECONDS, LogParser::NOTICE, self::MARKER );
	}

	public function test_repeats_are_grouped_and_only_new_lines_are_read(): void {
		$file = WP_PLUGIN_DIR . '/demo-plugin/a.php';
		file_put_contents( $this->log, $this->php_line( 'bad order 1', $file, 300 ) . $this->php_line( 'bad order 22', $file ) );

		$this->assertTrue( $this->reader()->read( 5 ) );
		$this->assertTrue( $this->reader()->read( 5 ), 'Nothing new.' );

		$problems = $this->problems();
		$this->assertCount( 1, $problems );
		$this->assertSame( 2, $problems[0]['occurrences'] );
		$this->assertSame( 'plugin', $problems[0]['source_type'] );
		$this->assertSame( 'demo-plugin', $problems[0]['source'] );
		$this->assertStringNotContainsString( untrailingslashit( ABSPATH ), $problems[0]['file'] );

		file_put_contents( $this->log, $this->php_line( 'bad order 3', $file ), FILE_APPEND );
		clearstatcache();
		$this->reader()->read( 5 );
		$this->assertSame( 3, $this->problems()[0]['occurrences'] );
	}

	public function test_emptied_log_is_read_from_the_start(): void {
		$file = ABSPATH . 'wp-admin/a.php';
		file_put_contents( $this->log, str_repeat( $this->php_line( 'first', $file ), 5 ) );
		$this->reader()->read( 5 );

		file_put_contents( $this->log, $this->php_line( 'second', $file ) );
		clearstatcache();
		$this->reader()->read( 5 );

		$this->assertCount( 2, $this->problems() );
	}

	public function test_other_sites_and_expired_entries_are_skipped(): void {
		file_put_contents(
			$this->log,
			$this->php_line( 'other site', '/srv/another-site/wp-content/a.php' )
			. $this->php_line( 'too old', ABSPATH . 'wp-admin/a.php', 400 * DAY_IN_SECONDS )
		);
		add_filter( 'ai_admin_assistant_retention_days', static fn() => 90 );
		$this->reader()->read( 5 );
		remove_all_filters( 'ai_admin_assistant_retention_days' );

		$this->assertSame( array(), $this->problems( 1000 ) );
	}

	public function test_a_spent_budget_stops_without_losing_entries(): void {
		file_put_contents( $this->log, str_repeat( $this->php_line( 'many', ABSPATH . 'wp-admin/a.php' ), 1000 ) );

		$runs = 0;
		do {
			// A tiny budget is spent at the first time check, so this takes several runs.
			$complete = $this->reader()->read( 0.00005 );
			++$runs;
		} while ( ! $complete && $runs < 200 );

		$this->assertTrue( $this->reader()->read( 5 ) );
		$this->assertSame( 1000, $this->problems()[0]['occurrences'] );
	}

	public function test_a_second_reader_waits_and_reports_the_last_result(): void {
		file_put_contents( $this->log, $this->php_line( 'locked', ABSPATH . 'wp-admin/a.php' ) );
		$this->assertTrue( $this->reader()->read( 5 ) );

		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$this->assertTrue( \WP_Upgrader::create_lock( 'ai_admin_assistant_log', 60 ) );
		file_put_contents( $this->log, $this->php_line( 'locked', ABSPATH . 'wp-admin/a.php' ), FILE_APPEND );
		clearstatcache();
		$this->assertTrue( $this->reader()->read( 5 ) );
		$this->assertSame( 1, $this->problems()[0]['occurrences'] );

		\WP_Upgrader::release_lock( 'ai_admin_assistant_log' );
		$this->reader()->read( 5 );
		$this->assertSame( 2, $this->problems()[0]['occurrences'] );
	}

	public function test_a_line_still_being_written_is_read_later(): void {
		$line = $this->php_line( 'partial', ABSPATH . 'wp-admin/a.php' );
		file_put_contents( $this->log, substr( $line, 0, -20 ) );
		$this->assertFalse( $this->reader()->read( 5 ) );
		$this->assertSame( array(), $this->problems() );

		file_put_contents( $this->log, substr( $line, -20 ), FILE_APPEND );
		clearstatcache();
		$this->assertTrue( $this->reader()->read( 5 ) );
		$this->assertCount( 1, $this->problems() );
	}

	public function test_a_fatal_error_in_both_logs_is_one_problem(): void {
		$file    = WP_PLUGIN_DIR . '/demo-plugin/a.php';
		$message = 'Uncaught Error: ' . self::MARKER . ' boom';
		file_put_contents( $this->log, '[' . gmdate( 'd-M-Y H:i:s' ) . " UTC] PHP Fatal error:  {$message} in {$file}:9\nStack trace:\n#0 {main}\n  thrown in {$file} on line 9\n" );
		file_put_contents(
			$this->store_log,
			gmdate( 'c' ) . " CRITICAL {$message} in {$file}:9 CONTEXT: " . wp_json_encode(
				array(
					'error' => array(
						'file' => $file,
						'line' => 9,
					),
				)
			) . "\n"
		);
		$this->reader()->read( 5 );

		$problems = $this->problems();
		$this->assertCount( 1, $problems );
		$this->assertSame( 1, $problems[0]['occurrences'] );
		$this->assertSame( LogParser::CRITICAL, $problems[0]['severity'] );
	}
}
