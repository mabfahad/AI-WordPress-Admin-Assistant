<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Integration;

use AIAdminAssistant\Admin\DashboardPage;
use AIAdminAssistant\Dashboard\Dashboard;
use AIAdminAssistant\Settings\Settings;
use AIAdminAssistant\Settings\SettingsPage;

/**
 * Dashboard data, hidden items and the daily brief.
 */
final class DashboardTest extends IntegrationTestCase {

	private array $sent = array();

	protected function tearDown(): void {
		foreach ( $this->user_ids as $id ) {
			delete_transient( 'ai_admin_assistant_dashboard_' . $id );
			delete_transient( 'ai_admin_assistant_brief_' . $id );
		}
		remove_all_filters( 'ai_admin_assistant_attention_items' );
		remove_action( 'ai_admin_assistant_register_tools', array( $this, 'remove_site_health' ) );

		parent::tearDown();
	}

	/**
	 * Site Health is slow and not needed by tests of other parts.
	 */
	private function skip_site_health(): void {
		add_action( 'ai_admin_assistant_register_tools', array( $this, 'remove_site_health' ) );
	}

	public function remove_site_health( \AIAdminAssistant\Tools\ToolRegistry $registry ): void {
		$registry->unregister( 'get_site_health' );
	}

	private function request( string $method, string $path = '', array $params = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( $method, '/ai-assistant/v1/dashboard' . $path );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_do_request( $request );
	}

	private function add_test_item( string $id = 'test-item' ): void {
		add_filter(
			'ai_admin_assistant_attention_items',
			static function ( array $items ) use ( $id ): array {
				$items[] = array(
					'id'     => $id,
					'level'  => 'critical',
					'title'  => 'Test problem',
					'detail' => 'Test',
					'time'   => '',
					'url'    => '',
					'prompt' => 'Explain the test problem',
				);
				$items[] = array( 'id' => 'incomplete' );

				return $items;
			}
		);
	}

	private function mock_provider( int $status = 200 ): void {
		$this->skip_site_health();
		update_option(
			Settings::OPTION_NAME,
			array(
				'provider'       => 'openai',
				'openai_api_key' => 'sk-test',
				'openai_model'   => 'gpt-test',
			)
		);
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $status ) {
				if ( 'https://api.openai.com/v1/responses' !== $url ) {
					return $pre;
				}

				$this->sent[] = json_decode( $args['body'], true );
				$ok           = '{"output":[{"type":"message","content":[{"type":"output_text","text":"All good today."}]}]}';

				return array(
					'headers'  => array(),
					'body'     => 200 === $status ? $ok : '{"error":{"message":"No credit"}}',
					'response' => array( 'code' => $status ),
					'cookies'  => array(),
				);
			},
			0,
			3
		);
	}

	public function test_administrator_gets_cards_without_a_provider(): void {
		$this->act_as( 'administrator' );
		delete_option( Settings::OPTION_NAME );
		$this->add_test_item();

		$response = $this->request( 'GET', '', array( 'refresh' => true ) );
		$data     = $response->get_data();
		$cards    = array_column( $data['cards'], 'id' );

		$this->assertSame( 200, $response->get_status() );
		foreach ( array( 'errors', 'updates', 'health', 'content' ) as $card ) {
			$this->assertContains( $card, $cards );
		}

		$ids = array_column( $data['items'], 'id' );
		$this->assertContains( 'test-item', $ids );
		$this->assertNotContains( 'incomplete', $ids );

		$order  = array_map( static fn( $item ) => array_search( $item['level'], array( 'critical', 'warning', 'info' ), true ), $data['items'] );
		$sorted = $order;
		sort( $sorted );
		$this->assertSame( $sorted, $order, 'Most serious first.' );

		foreach ( $data['items'] as $item ) {
			$this->assertLessThanOrEqual( 4000, strlen( $item['prompt'] ), 'The chat accepts the question.' );
			$this->assertStringNotContainsString( untrailingslashit( ABSPATH ), $item['prompt'] );
		}
	}

	public function test_an_editor_only_gets_what_their_role_allows(): void {
		$user = get_userdata( $this->act_as( 'editor' ) );
		update_option( Settings::OPTION_NAME, array( 'roles' => array( 'editor' ) ) );
		$this->assertSame( array( 'editor' ), $user->roles );

		$data = $this->request( 'GET' )->get_data();

		$this->assertSame( array( 'content' ), array_column( $data['cards'], 'id' ) );
		$this->assertSame( array(), array_filter( $data['items'], static fn( $item ) => str_starts_with( $item['id'], 'error-' ) ) );
	}

	public function test_losing_a_role_does_not_leave_a_stored_copy(): void {
		$this->skip_site_health();
		$user = get_userdata( $this->act_as( 'administrator' ) );
		update_option( Settings::OPTION_NAME, array( 'roles' => array( 'editor' ) ) );
		$this->assertGreaterThan( 1, count( $this->request( 'GET' )->get_data()['cards'] ) );

		$user->set_role( 'editor' );
		wp_set_current_user( 0 );
		wp_set_current_user( $user->ID );
		$this->assertCount( 1, $this->request( 'GET' )->get_data()['cards'] );
	}

	public function test_no_access_without_the_capability(): void {
		$this->act_as( 'subscriber' );
		$this->assertSame( 403, $this->request( 'GET' )->get_status() );
		$this->assertSame( 403, $this->request( 'POST', '/brief' )->get_status() );
		$this->assertSame( 403, $this->request( 'POST', '/hidden', array( 'id' => 'x' ) )->get_status() );
		$this->assertSame( 403, $this->request( 'DELETE', '/hidden' )->get_status() );
	}

	public function test_items_can_be_hidden_and_shown_again(): void {
		$this->skip_site_health();
		$this->act_as( 'administrator' );
		$this->add_test_item();

		$data = $this->request( 'POST', '/hidden', array( 'id' => 'test-item' ) )->get_data();
		$this->assertNotContains( 'test-item', array_column( $data['items'], 'id' ) );
		$this->assertSame( 1, $data['hidden'] );

		update_user_meta( get_current_user_id(), Dashboard::HIDDEN_META, array( 'test-item' => time() - 1 ) );
		$this->assertContains( 'test-item', array_column( $this->request( 'GET' )->get_data()['items'], 'id' ), 'Hiding ends.' );

		$this->request( 'POST', '/hidden', array( 'id' => 'test-item' ) );
		$data = $this->request( 'DELETE', '/hidden' )->get_data();
		$this->assertContains( 'test-item', array_column( $data['items'], 'id' ) );
		$this->assertSame( 0, $data['hidden'] );

		$this->assertSame( 400, $this->request( 'POST', '/hidden', array( 'id' => '<b>' ) )->get_status() );
	}

	public function test_brief_is_written_once_a_day_without_tools(): void {
		$this->act_as( 'administrator' );
		$this->mock_provider();

		$first = $this->request( 'POST', '/brief' );
		$this->assertSame( 200, $first->get_status() );
		$this->assertSame( 'All good today.', $first->get_data()['text'] );
		$this->request( 'POST', '/brief' );
		$this->assertCount( 1, $this->sent, 'The stored brief is used.' );
		$this->assertArrayNotHasKey( 'tools', $this->sent[0] );
		$this->assertStringContainsString( 'needs_attention', (string) wp_json_encode( $this->sent[0] ) );

		$this->request( 'POST', '/brief', array( 'refresh' => true ) );
		$this->assertCount( 2, $this->sent );
	}

	public function test_a_failed_brief_is_not_retried_on_every_page_load(): void {
		$this->act_as( 'administrator' );
		$this->mock_provider( 402 );

		$this->assertSame( 502, $this->request( 'POST', '/brief' )->get_status() );
		$sent = count( $this->sent );
		$this->assertSame( 502, $this->request( 'POST', '/brief' )->get_status() );
		$this->assertCount( $sent, $this->sent );
	}

	public function test_brief_can_be_turned_off(): void {
		$this->act_as( 'administrator' );
		$this->mock_provider();
		( new Settings() )->update( array( 'daily_brief' => false ) );

		$this->assertSame( 409, $this->request( 'POST', '/brief' )->get_status() );
		$this->assertSame( array(), $this->sent );
	}

	private function screen(): string {
		ob_start();
		( new DashboardPage( new Settings() ) )->render();

		return (string) ob_get_clean();
	}

	public function test_screen_offers_questions_only_with_a_provider(): void {
		$this->act_as( 'administrator' );
		delete_option( Settings::OPTION_NAME );
		$html = $this->screen();
		$this->assertStringContainsString( 'data-aiaa-cards', $html );
		$this->assertStringContainsString( 'page=ai-admin-assistant-chat', $html );
		$this->assertStringNotContainsString( 'data-aiaa-ask', $html );

		$this->mock_provider();
		$html = $this->screen();
		$this->assertStringContainsString( 'data-aiaa-ask', $html );
		$this->assertStringContainsString( 'data-aiaa-brief', $html );

		( new Settings() )->update( array( 'daily_brief' => false ) );
		$this->assertStringNotContainsString( 'data-aiaa-brief', $this->screen() );
	}

	public function test_login_goes_to_the_dashboard_only_when_turned_on(): void {
		$page   = new DashboardPage( new Settings() );
		$admin  = get_userdata( $this->make_user( 'administrator' ) );
		$editor = get_userdata( $this->make_user( 'editor' ) );
		$ours   = admin_url( 'admin.php?page=ai-admin-assistant' );

		delete_option( Settings::OPTION_NAME );
		$this->assertSame( admin_url(), $page->login_redirect( admin_url(), '', $admin ) );

		update_option( Settings::OPTION_NAME, array( 'admin_home' => true ) );
		$this->assertSame( $ours, $page->login_redirect( admin_url(), '', $admin ) );
		$this->assertSame( $ours, $page->login_redirect( admin_url(), admin_url(), $admin ) );
		$this->assertSame( admin_url( 'edit.php' ), $page->login_redirect( admin_url( 'edit.php' ), admin_url( 'edit.php' ), $admin ) );
		$this->assertSame( admin_url(), $page->login_redirect( admin_url(), '', $editor ) );
		$this->assertSame( admin_url(), $page->login_redirect( admin_url(), '', new \WP_Error() ) );
	}

	public function test_dashboard_settings_are_kept_when_not_sent(): void {
		$this->act_as( 'administrator' );
		$page = new SettingsPage( new Settings() );
		update_option( Settings::OPTION_NAME, array( 'admin_home' => true ) );

		$this->assertTrue( $page->sanitize( array() )['admin_home'] );
		$this->assertTrue( $page->sanitize( array() )['daily_brief'] );

		$saved = $page->sanitize(
			array(
				'admin_home'  => '0',
				'daily_brief' => '0',
			)
		);
		$this->assertFalse( $saved['admin_home'] );
		$this->assertFalse( $saved['daily_brief'] );
	}
}
