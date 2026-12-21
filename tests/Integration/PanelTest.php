<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Integration;

use AIAdminAssistant\Admin\AdminMenu;
use AIAdminAssistant\Admin\AdminPage;
use AIAdminAssistant\Settings\OpenRouterConnect;
use AIAdminAssistant\Settings\Settings;
use AIAdminAssistant\Settings\SettingsPage;

/**
 * The assistant panel on other admin screens, its toolbar item, and the
 * screen context it sends.
 */
final class PanelTest extends IntegrationTestCase {

	private function menu(): AdminMenu {
		$settings = new Settings();

		return new AdminMenu( $settings, new SettingsPage( $settings ), new OpenRouterConnect( $settings ) );
	}

	private function panel_html( AdminMenu $menu ): string {
		ob_start();
		$menu->render_panel();

		return (string) ob_get_clean();
	}

	protected function tearDown(): void {
		wp_dequeue_script( 'ai-admin-assistant-panel' );
		wp_dequeue_script( 'ai-admin-assistant-admin' );
		set_current_screen( 'front' );

		parent::tearDown();
	}

	public function test_panel_is_printed_on_other_screens_for_allowed_users(): void {
		$this->act_as( 'administrator' );
		set_current_screen( 'edit' );
		update_option(
			Settings::OPTION_NAME,
			array(
				'provider'       => 'openai',
				'openai_api_key' => 'sk-test',
			)
		);

		$menu = $this->menu();
		$menu->enqueue_assets( 'edit.php' );
		$html = $this->panel_html( $menu );

		$this->assertTrue( wp_script_is( 'ai-admin-assistant-panel' ) );
		$this->assertStringContainsString( 'id="ai-admin-assistant-panel"', $html );
		$this->assertStringContainsString( 'id="ai-admin-assistant-form"', $html );
		$this->assertStringNotContainsString( 'ai-admin-assistant-recent', $html, 'The conversation list is only on the full screen.' );
	}

	public function test_panel_shows_setup_link_when_not_configured(): void {
		$this->act_as( 'administrator' );
		set_current_screen( 'edit' );
		delete_option( Settings::OPTION_NAME );

		$menu = $this->menu();
		$menu->enqueue_assets( 'edit.php' );
		$html = $this->panel_html( $menu );

		$this->assertStringContainsString( 'ai-admin-assistant__panel-setup', $html );
		$this->assertStringNotContainsString( 'id="ai-admin-assistant-form"', $html );
	}

	public function test_no_panel_without_access_or_when_filtered_off(): void {
		$this->act_as( 'editor' );
		set_current_screen( 'edit' );
		$menu = $this->menu();
		$menu->enqueue_assets( 'edit.php' );
		$this->assertSame( '', $this->panel_html( $menu ) );

		$this->act_as( 'administrator' );
		add_filter( 'ai_admin_assistant_show_panel', '__return_false' );
		$menu = $this->menu();
		$menu->enqueue_assets( 'edit.php' );
		remove_filter( 'ai_admin_assistant_show_panel', '__return_false' );
		$this->assertSame( '', $this->panel_html( $menu ) );
	}

	public function test_toolbar_item_only_in_admin_for_allowed_users(): void {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		set_current_screen( 'edit' );

		$this->act_as( 'administrator' );
		$bar = new \WP_Admin_Bar();
		$this->menu()->add_admin_bar_item( $bar );
		$this->assertNotNull( $bar->get_node( 'ai-admin-assistant' ) );

		$this->act_as( 'subscriber' );
		$bar = new \WP_Admin_Bar();
		$this->menu()->add_admin_bar_item( $bar );
		$this->assertNull( $bar->get_node( 'ai-admin-assistant' ) );
	}

	public function test_screen_context_reaches_the_system_prompt(): void {
		$this->act_as( 'administrator' );
		update_option(
			Settings::OPTION_NAME,
			array(
				'provider'       => 'openai',
				'openai_api_key' => 'sk-test',
				'openai_model'   => 'gpt-test',
			)
		);

		$sent = array();
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$sent ) {
				if ( 'https://api.openai.com/v1/responses' !== $url ) {
					return $pre;
				}

				$sent[] = json_decode( $args['body'], true );

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode(
						array(
							'output' => array(
								array(
									'type'    => 'message',
									'content' => array(
										array(
											'type' => 'output_text',
											'text' => 'OK',
										),
									),
								),
							),
						)
					),
					'response' => array( 'code' => 200 ),
					'cookies'  => array(),
				);
			},
			0,
			3
		);

		$request = new \WP_REST_Request( 'POST', '/ai-assistant/v1/chat' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'message' => 'What is on this screen?',
					'screen'  => 'Posts <script>x</script> — /wp-admin/edit.php',
				)
			)
		);
		$this->assertSame( 200, rest_do_request( $request )->get_status() );

		$prompt = $sent[0]['instructions'];
		$this->assertStringContainsString( 'admin screen', $prompt );
		$this->assertStringContainsString( '/wp-admin/edit.php', $prompt );
		$this->assertStringNotContainsString( '<script>', $prompt );
	}

	public function test_full_screen_keeps_the_conversation_list(): void {
		$this->act_as( 'administrator' );

		ob_start();
		( new AdminPage( new Settings() ) )->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'id="ai-admin-assistant-recent"', $html );
		$this->assertSame( 1, substr_count( $html, 'id="ai-admin-assistant-form"' ) );
	}
}
