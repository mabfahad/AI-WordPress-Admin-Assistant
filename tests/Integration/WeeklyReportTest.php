<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Integration;

use AIAdminAssistant\AI\AIOrchestrator;
use AIAdminAssistant\AI\AIProviderFactory;
use AIAdminAssistant\Data\ActivityLog;
use AIAdminAssistant\Settings\Settings;
use AIAdminAssistant\Settings\SettingsPage;
use AIAdminAssistant\Tools\ToolRegistry;
use AIAdminAssistant\WeeklyReport;

final class WeeklyReportTest extends IntegrationTestCase {

	private array $mails = array();

	private array $sent = array();

	private int $admin;

	protected function setUp(): void {
		parent::setUp();

		$this->admin = $this->make_user( 'administrator' );
		wp_set_current_user( 0 );

		update_option(
			Settings::OPTION_NAME,
			array(
				'provider'          => 'openai',
				'openai_api_key'    => 'sk-test-integration',
				'openai_model'      => 'gpt-test',
				'report_recipients' => 'owner@example.test, ops@example.test',
				'report_user'       => $this->admin,
			)
		);

		add_filter( 'pre_wp_mail', array( $this, 'capture_mail' ), 10, 2 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'capture_mail' ), 10 );
		wp_clear_scheduled_hook( WeeklyReport::HOOK );

		parent::tearDown();
	}

	public function capture_mail( $result, array $atts ) {
		$this->mails[] = $atts;

		return true;
	}

	private function report(): WeeklyReport {
		$settings = new Settings();

		return new WeeklyReport(
			$settings,
			static function () use ( $settings ): AIOrchestrator {
				$factory = new AIProviderFactory( $settings );
				$tools   = new ToolRegistry();
				$tools->register_defaults();

				return new AIOrchestrator( $factory->make(), $tools, $factory->options() );
			}
		);
	}

	/**
	 * The model first looks up plugins (administrators only), then answers.
	 */
	private function mock_openai(): void {
		$responses = array(
			array(
				'output' => array(
					array(
						'type'      => 'function_call',
						'id'        => 'fc_1',
						'call_id'   => 'call_1',
						'name'      => 'get_plugins',
						'arguments' => '{}',
					),
				),
			),
			array(
				'output' => array(
					array(
						'type'    => 'message',
						'content' => array(
							array(
								'type' => 'output_text',
								'text' => "Nothing needs attention.\n\n## Updates\n- None",
							),
						),
					),
				),
			),
		);

		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( &$responses ) {
				if ( 'https://api.openai.com/v1/responses' !== $url ) {
					return $pre;
				}

				$this->sent[] = json_decode( $args['body'], true );

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( array( 'model' => 'gpt-test' ) + array_shift( $responses ) ),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			},
			0,
			3
		);
	}

	public function test_sends_the_report_as_the_chosen_administrator(): void {
		$this->mock_openai();

		$this->assertTrue( $this->report()->send() );

		$this->assertCount( 1, $this->mails );
		$this->assertSame( array( 'owner@example.test', 'ops@example.test' ), $this->mails[0]['to'] );
		$this->assertStringContainsString( 'Weekly site report', $this->mails[0]['subject'] );
		$this->assertStringStartsWith( 'Nothing needs attention.', $this->mails[0]['message'] );
		$this->assertStringContainsString( 'page=ai-admin-assistant-settings', $this->mails[0]['message'] );

		// The plugin list is only for administrators: it ran, as that administrator.
		$output = end( $this->sent[1]['input'] );
		$this->assertSame( 'function_call_output', $output['type'] );
		$this->assertArrayNotHasKey( 'error', json_decode( $output['output'], true ) );
		$this->assertSame( 1, ( new ActivityLog() )->page( 1, 10, $this->admin )['total'] );

		$this->assertSame( 0, get_current_user_id(), 'The previous user is restored.' );
	}

	public function test_is_not_sent_when_the_user_is_no_longer_an_administrator(): void {
		( new \WP_User( $this->admin ) )->set_role( 'editor' );

		$result = $this->report()->send();

		$this->assertWPErrorCode( 'ai_admin_assistant_report_user', $result );
		$this->assertSame( array(), $this->mails );
		$this->assertSame( array(), $this->sent );
	}

	public function test_provider_errors_send_nothing(): void {
		add_filter(
			'pre_http_request',
			static fn( $pre, $args, $url ) => str_contains( $url, 'api.openai.com' ) ? new \WP_Error( 'down', 'Service down' ) : $pre,
			0,
			3
		);

		$result = $this->report()->send();

		$this->assertWPErrorCode( 'ai_admin_assistant_report_failed', $result );
		$this->assertStringContainsString( 'Service down', $result->get_error_message() );
		$this->assertSame( array(), $this->mails );
		$this->assertSame( 0, get_current_user_id() );
	}

	public function test_schedule_follows_the_recipients(): void {
		$report = $this->report();
		wp_clear_scheduled_hook( WeeklyReport::HOOK );

		$report->schedule();
		$next = wp_next_scheduled( WeeklyReport::HOOK );

		$this->assertIsInt( $next );
		$this->assertSame( '1 08:00', wp_date( 'N H:i', $next ), 'Monday 8:00 site time.' );
		$this->assertSame( 'weekly', wp_get_schedule( WeeklyReport::HOOK ) );

		( new Settings() )->update( array( 'report_recipients' => '' ) );
		$report->schedule();

		$this->assertFalse( wp_next_scheduled( WeeklyReport::HOOK ) );
	}

	public function test_saving_validates_addresses_and_takes_over_the_report(): void {
		$other = $this->make_user( 'administrator' );
		wp_set_current_user( $other );

		$output = ( new SettingsPage( new Settings() ) )->sanitize( array( 'report_recipients' => "a@example.test; not-an-email\nb@example.test, a@example.test" ) );

		$this->assertSame( 'a@example.test, b@example.test', $output['report_recipients'] );
		$this->assertSame( $other, $output['report_user'] );

		$this->act_as( 'editor' );
		$output = ( new SettingsPage( new Settings() ) )->sanitize( array( 'report_recipients' => 'c@example.test' ) );
		$this->assertSame( $this->admin, $output['report_user'], 'Only an administrator can take the report over.' );
	}

	private function assertWPErrorCode( string $code, $result ): void {
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
	}
}
