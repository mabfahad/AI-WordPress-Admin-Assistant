<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Integration;

use AIAdminAssistant\Tools\ToolException;
use AIAdminAssistant\Tools\ToolRegistry;

final class ToolsTest extends IntegrationTestCase {

	private ToolRegistry $registry;

	protected function setUp(): void {
		parent::setUp();
		$this->registry = new ToolRegistry();
		$this->registry->register_defaults();
	}

	public function test_admin_gets_every_core_tool(): void {
		$this->act_as( 'administrator' );

		$names = array_column( $this->registry->get_definitions(), 'name' );

		foreach ( array( 'get_site_info', 'get_posts', 'get_plugins', 'get_themes', 'get_updates', 'get_users', 'get_comments' ) as $tool ) {
			$this->assertContains( $tool, $names );
		}

		// Definitions must be valid JSON with object-typed properties.
		foreach ( $this->registry->get_definitions() as $definition ) {
			$this->assertStringContainsString( '"properties":{', wp_json_encode( $definition['parameters'] ), $definition['name'] );
		}
	}

	public function test_subscriber_gets_no_tools_and_cannot_run_them(): void {
		$this->act_as( 'subscriber' );

		$this->assertSame( array(), $this->registry->get_definitions() );

		$this->expectException( ToolException::class );
		$this->registry->execute( 'get_users' );
	}

	public function test_editor_gets_only_content_tools(): void {
		$this->act_as( 'editor' );

		$names = array_column( $this->registry->get_definitions(), 'name' );

		$this->assertContains( 'get_posts', $names );
		$this->assertContains( 'get_comments', $names );
		$this->assertNotContains( 'get_plugins', $names );
		$this->assertNotContains( 'get_users', $names );
		$this->assertNotContains( 'get_site_info', $names );
	}

	public function test_site_info(): void {
		$this->act_as( 'administrator' );

		$info = $this->registry->execute( 'get_site_info' );

		$this->assertSame( get_bloginfo( 'version' ), $info['wordpress_version'] );
		$this->assertSame( PHP_VERSION, $info['php_version'] );
		$this->assertNotEmpty( $info['active_theme']['name'] );
	}

	public function test_plugins_lists_this_plugin(): void {
		$this->act_as( 'administrator' );

		$result = $this->registry->execute( 'get_plugins', array( 'status' => 'all' ) );
		$files  = array_column( $result['plugins'], 'file' );

		$this->assertContains( 'ai-admin-assistant/ai-admin-assistant.php', $files );
		$this->assertSame( $result['total_installed'], $result['active'] + $result['inactive'] );
	}

	public function test_posts_search_finds_draft(): void {
		$this->act_as( 'administrator' );

		$title            = 'AIAA integration draft ' . wp_generate_password( 8, false );
		$this->post_ids[] = wp_insert_post(
			array(
				'post_title'  => $title,
				'post_status' => 'draft',
			)
		);

		$result = $this->registry->execute(
			'get_posts',
			array(
				'status' => 'draft',
				'search' => $title,
				'limit'  => 5,
			)
		);

		$this->assertSame( 1, $result['matching'] );
		$this->assertSame( $title, $result['items'][0]['title'] );
		$this->assertNull( $result['items'][0]['url'], 'Drafts have no public URL.' );
		$this->assertGreaterThanOrEqual( 1, $result['counts']['draft'] );
	}

	public function test_posts_rejects_unknown_post_type(): void {
		$this->act_as( 'administrator' );

		$this->expectException( ToolException::class );
		$this->registry->execute( 'get_posts', array( 'post_type' => 'no_such_type' ) );
	}

	public function test_users_never_include_email(): void {
		$this->act_as( 'administrator' );
		$this->make_user( 'author' );

		$result = $this->registry->execute( 'get_users', array( 'limit' => 50 ) );

		$this->assertGreaterThan( 0, $result['total'] );
		$this->assertStringNotContainsString( '@', wp_json_encode( $result['users'] ) );
	}

	public function test_comments_list_pending_without_personal_data(): void {
		$this->act_as( 'administrator' );

		$this->post_ids[]    = wp_insert_post(
			array(
				'post_title'  => 'AIAA comment host',
				'post_status' => 'publish',
			)
		);
		$this->comment_ids[] = wp_insert_comment(
			array(
				'comment_post_ID'      => end( $this->post_ids ),
				'comment_author'       => 'AIAA Tester',
				'comment_author_email' => 'commenter@example.test',
				'comment_author_IP'    => '203.0.113.9',
				'comment_content'      => 'Pending comment for the integration test.',
				'comment_approved'     => 0,
			)
		);

		$result  = $this->registry->execute(
			'get_comments',
			array(
				'status' => 'hold',
				'limit'  => 50,
			)
		);
		$authors = array_column( $result['comments'], 'author' );
		$json    = wp_json_encode( $result );

		$this->assertContains( 'AIAA Tester', $authors );
		$this->assertGreaterThanOrEqual( 1, $result['counts']['pending'] );
		$this->assertStringNotContainsString( 'commenter@example.test', $json );
		$this->assertStringNotContainsString( '203.0.113.9', $json );
	}

	public function test_themes_and_updates(): void {
		$this->act_as( 'administrator' );

		$themes = $this->registry->execute( 'get_themes' );
		$this->assertSame( get_stylesheet(), $themes['active_theme'] );
		$this->assertContains( true, array_column( $themes['themes'], 'active' ) );

		$updates = $this->registry->execute( 'get_updates' );
		$this->assertArrayHasKey( 'plugin_updates', $updates );
		$this->assertIsArray( $updates['plugin_updates'] );
	}

	public function test_site_health_reports_issues_as_plain_text(): void {
		$this->act_as( 'administrator' );

		$result = $this->registry->execute( 'get_site_health' );

		$this->assertIsArray( $result['checks'] );
		foreach ( $result['checks'] as $check ) {
			$this->assertContains( $check['status'], array( 'critical', 'recommended' ) );
			$this->assertStringNotContainsString( '<', $check['description'] );
			$this->assertStringNotContainsString( '&#', $check['description'] );
		}
	}

	public function test_error_log_reports_state_and_redacts(): void {
		$this->act_as( 'administrator' );

		$result = $this->registry->execute( 'get_error_log', array( 'lines' => 5 ) );

		$this->assertIsBool( $result['found'] );
		if ( $result['found'] ) {
			$this->assertLessThanOrEqual( 5, count( $result['lines'] ) );
			$this->assertStringNotContainsString( untrailingslashit( ABSPATH ), implode( "\n", $result['lines'] ) );
		}

		$redact = new \ReflectionMethod( \AIAdminAssistant\Tools\GetErrorLogTool::class, 'redact' );
		$line   = $redact->invoke( new \AIAdminAssistant\Tools\GetErrorLogTool(), 'Login failed for jane@example.com from 203.0.113.7 in ' . ABSPATH . 'wp-login.php' );

		$this->assertSame( 'Login failed for [email] from [ip] in /wp-login.php', $line );
	}

	public function test_cron_flags_overdue_events_without_arguments(): void {
		$this->act_as( 'administrator' );
		$args = array( 'jane@example.com' );
		wp_schedule_single_event( time() - HOUR_IN_SECONDS, 'aiaa_test_overdue_event', $args );

		try {
			$result = $this->registry->execute(
				'get_cron_events',
				array(
					'search'       => 'aiaa_test_overdue',
					'overdue_only' => true,
				)
			);
		} finally {
			wp_clear_scheduled_hook( 'aiaa_test_overdue_event', $args );
		}

		$this->assertCount( 1, $result['events'] );
		$this->assertTrue( $result['events'][0]['overdue'] );
		$this->assertSame( 1, $result['events'][0]['argument_count'] );
		$this->assertStringNotContainsString( 'jane@example.com', wp_json_encode( $result ) );
	}

	public function test_seo_overview(): void {
		$this->act_as( 'administrator' );

		$this->post_ids[] = wp_insert_post(
			array(
				'post_title'  => 'AIAA SEO test post',
				'post_status' => 'publish',
			)
		);

		$result = $this->registry->execute( 'get_seo_overview', array( 'limit' => 50 ) );

		$this->assertIsBool( $result['search_engines_discouraged'] );
		foreach ( $result['seo_plugins'] as $plugin ) {
			$this->assertGreaterThanOrEqual( 1, $plugin['missing_meta_description'] );
			$this->assertContains( 'AIAA SEO test post', array_column( $plugin['items_missing_meta_description'], 'title' ) );
		}

		$this->expectException( ToolException::class );
		$this->registry->execute( 'get_seo_overview', array( 'post_type' => 'nav_menu_item' ) );
	}

	public function test_new_tools_are_admin_only_or_editor_safe(): void {
		$this->act_as( 'editor' );
		$names = array_column( $this->registry->get_definitions(), 'name' );

		$this->assertNotContains( 'get_error_log', $names );
		$this->assertNotContains( 'get_cron_events', $names );
		$this->assertNotContains( 'get_site_health', $names );
		$this->assertContains( 'get_seo_overview', $names, 'Editors manage content SEO.' );
	}

	public function test_woocommerce_tools(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}

		$this->act_as( 'administrator' );

		$stats = $this->registry->execute( 'get_woocommerce_stats', array( 'days' => 30 ) );
		$this->assertSame( get_woocommerce_currency(), $stats['currency'] );
		$this->assertIsNumeric( $stats['revenue'] );

		$orders = $this->registry->execute( 'get_woocommerce_orders', array( 'limit' => 5 ) );
		$this->assertLessThanOrEqual( 5, count( $orders['orders'] ) );
		$this->assertStringNotContainsString( '@', wp_json_encode( $orders['orders'] ), 'No customer e-mails.' );

		$products = $this->registry->execute(
			'get_woocommerce_products',
			array(
				'limit'   => 3,
				'orderby' => 'popularity',
			)
		);
		$this->assertLessThanOrEqual( 3, count( $products['products'] ) );
	}
}
