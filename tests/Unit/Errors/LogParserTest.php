<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Unit\Errors;

use AIAdminAssistant\Errors\LogParser;
use AIAdminAssistant\Errors\Redactor;
use AIAdminAssistant\Errors\SourceResolver;
use AIAdminAssistant\Tests\Unit\TestCase;

final class LogParserTest extends TestCase {

	private function resolver(): SourceResolver {
		return new SourceResolver(
			array( '/srv/shop/' ),
			array(
				'plugin' => array( '/srv/shop/wp-content/plugins/' ),
				'theme'  => array( '/srv/shop/wp-content/themes/' ),
			)
		);
	}

	public function test_php_warning(): void {
		$entry = LogParser::parse( "[24-Dec-2026 01:01:36 UTC] PHP Warning:  Undefined array key \"id\" in /srv/shop/wp-content/plugins/demo/a.php on line 12\n", LogParser::PHP );

		$this->assertSame( gmmktime( 1, 1, 36, 12, 24, 2026 ), $entry['time'] );
		$this->assertSame( 'Warning', $entry['type'] );
		$this->assertSame( LogParser::WARNING, $entry['severity'] );
		$this->assertSame( 'Undefined array key "id"', $entry['message'] );
		$this->assertSame( '/srv/shop/wp-content/plugins/demo/a.php', $entry['file'] );
		$this->assertSame( 12, $entry['line'] );
	}

	public function test_uncaught_error_with_stack_trace_blames_the_plugin(): void {
		$entry = LogParser::parse(
			"[24-Dec-2026 01:01:36 UTC] PHP Fatal error:  Uncaught TypeError: count(): bad value in /srv/shop/wp-includes/x.php:55\nStack trace:\n#0 /srv/shop/wp-includes/hook.php(308): run('jane')\n#1 /srv/shop/wp-content/plugins/demo/b.php(9): go()\n#2 {main}\n  thrown in /srv/shop/wp-includes/x.php on line 55\n",
			LogParser::PHP
		);

		$this->assertSame( LogParser::CRITICAL, $entry['severity'] );
		$this->assertSame( 'Uncaught TypeError: count(): bad value', $entry['message'] );
		$this->assertSame( 55, $entry['line'] );
		$this->assertSame( array( 'plugin', 'demo' ), $this->resolver()->resolve( $entry['file'], $entry['frames'] ) );
		$this->assertSame( array( 'core', '' ), $this->resolver()->resolve( $entry['file'] ) );
	}

	public function test_woocommerce_fatal_matches_the_php_entry(): void {
		$entry = LogParser::parse(
			'2026-12-18T05:19:10+00:00 CRITICAL Class "X" not found CONTEXT: {"error":{"type":1,"file":"/srv/shop/wp-content/themes/t/f.php","line":10}}',
			LogParser::WOOCOMMERCE,
			true
		);

		$this->assertSame( 'Fatal error', $entry['type'] );
		$this->assertSame( 'Class "X" not found', $entry['message'] );
		$this->assertSame( '/srv/shop/wp-content/themes/t/f.php', $entry['file'] );
		$this->assertSame( 10, $entry['line'] );
	}

	public function test_entries_that_are_not_problems_are_skipped(): void {
		$this->assertNull( LogParser::parse( '2026-12-18T05:19:10+00:00 INFO Webhook received', LogParser::WOOCOMMERCE ) );
		$this->assertNull( LogParser::parse( '[24-Dec-2026 01:01:36 UTC] PHP Stack trace:', LogParser::PHP ) );
		$this->assertNull( LogParser::parse( '[24-Dec-2026 01:01:36 UTC] PHP   1. {main}() /srv/a.php:0', LogParser::PHP ) );
		$this->assertNull( LogParser::parse( "[24-Dec-2026 01:01:36 UTC] PHP Warning:  include_once(): Failed opening '/srv/x.php' for inclusion (include_path='.') in /srv/a.php on line 2", LogParser::PHP ) );
		$this->assertFalse( LogParser::starts_entry( '#0 /srv/a.php(1): x()', LogParser::PHP ) );
		$this->assertFalse( LogParser::starts_entry( '[not a date] text', LogParser::PHP ) );
	}

	public function test_database_error(): void {
		$entry = LogParser::parse( "[24-Dec-2026 01:01:36 UTC] WordPress database error Table 'a.b' doesn't exist for query SELECT 1", LogParser::PHP );

		$this->assertSame( 'Database error', $entry['type'] );
		$this->assertSame( LogParser::ERROR, $entry['severity'] );
	}

	public function test_redactor_hides_private_details(): void {
		$text = Redactor::clean(
			'jane@example.com 203.0.113.7 /srv/shop/wp-login.php api_key=abc123 "password":"hunter2" Bearer abcdefgh1234 sk_live_abcdefgh123',
			array( '/srv/shop/' )
		);

		foreach ( array( 'jane', '203.0', '/srv', 'abc123', 'hunter2', 'abcdefgh' ) as $private ) {
			$this->assertStringNotContainsString( $private, $text );
		}

		$this->assertStringContainsString( '/wp-login.php', $text );
		$this->assertSame( 'syntax error, unexpected token "<"', Redactor::clean( 'syntax error, unexpected token "<"', array() ) );
	}
}
