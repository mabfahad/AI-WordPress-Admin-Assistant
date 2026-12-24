<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Integration;

use AIAdminAssistant\Settings\OpenRouterConnect;
use AIAdminAssistant\Settings\Settings;
use AIAdminAssistant\Settings\SettingsPage;

/**
 * The "Connect with OpenRouter" OAuth PKCE flow, with OpenRouter answered by a filter.
 */
final class OpenRouterConnectTest extends IntegrationTestCase {

	private OpenRouterConnect $connect;
	private array $exchanges = array();

	protected function setUp(): void {
		parent::setUp();

		update_option(
			Settings::OPTION_NAME,
			array(
				'provider'           => 'openai',
				'openai_api_key'     => 'sk-existing',
				'openrouter_api_key' => '',
			)
		);

		// admin-post.php runs admin_init, which registers the settings sanitizer.
		( new SettingsPage( new Settings() ) )->register();

		$this->act_as( 'administrator' );
		$this->connect   = new OpenRouterConnect( new Settings() );
		$this->exchanges = array();
		delete_transient( OpenRouterConnect::KEY_INFO_TRANSIENT );
	}

	/**
	 * Answer the key exchange with the given status and body.
	 */
	private function mock_exchange( int $status, array $body ): void {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $status, $body ) {
				if ( 'https://openrouter.ai/api/v1/auth/keys' !== $url ) {
					return $pre;
				}

				$this->exchanges[] = array(
					'method' => $args['method'] ?? '',
					'body'   => json_decode( $args['body'], true ),
				);

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $body ),
					'response' => array(
						'code'    => $status,
						'message' => '',
					),
					'cookies'  => array(),
				);
			},
			5,
			3
		);
	}

	/**
	 * Start the flow and return the query arguments sent to OpenRouter.
	 */
	private function begin(): array {
		$url = $this->connect->begin();

		$this->assertStringStartsWith( 'https://openrouter.ai/auth?', $url );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		return $query;
	}

	public function test_code_challenge_matches_rfc_7636_example(): void {
		$this->assertSame(
			'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
			OpenRouterConnect::code_challenge( 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk' )
		);
	}

	public function test_authorization_url(): void {
		$query = $this->begin();

		$this->assertSame( 'S256', $query['code_challenge_method'] );
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9_-]{43}$/', $query['code_challenge'] );
		$this->assertSame( 32, strlen( $query['state'] ) );
		$this->assertStringContainsString( 'AI Admin Assistant', $query['key_label'] );

		parse_str( (string) wp_parse_url( $query['callback_url'], PHP_URL_QUERY ), $callback );
		$this->assertSame( OpenRouterConnect::CALLBACK_ACTION, $callback['action'] );
		$this->assertSame( 1, wp_verify_nonce( $callback['_wpnonce'], OpenRouterConnect::CALLBACK_ACTION ) );
	}

	public function test_connect_url_can_return_to_the_chat(): void {
		$this->assertStringNotContainsString( 'return_to', $this->connect->connect_url() );
		$this->assertStringContainsString( 'return_to=chat', $this->connect->connect_url( OpenRouterConnect::RETURN_TO_CHAT ) );
		$this->assertStringNotContainsString( 'return_to', $this->connect->connect_url( 'evil' ) );
	}

	public function test_begin_remembers_only_a_known_return_target(): void {
		$transient = 'ai_admin_assistant_openrouter_pkce_' . get_current_user_id();

		$this->connect->begin( OpenRouterConnect::RETURN_TO_CHAT );
		$this->assertSame( 'chat', get_transient( $transient )['return_to'] );

		$this->connect->begin( 'https://evil.example' );
		$this->assertSame( '', get_transient( $transient )['return_to'] );
	}

	public function test_successful_exchange_stores_key_and_activates_openrouter(): void {
		$query = $this->begin();
		$this->mock_exchange( 200, array( 'key' => 'sk-or-v1-test' ) );

		$this->assertSame( 'connected', $this->connect->complete( 'auth-code', $query['state'] ) );

		$settings = new Settings();
		$this->assertSame( 'sk-or-v1-test', $settings->get_api_key( 'openrouter' ) );
		$this->assertSame( 'openrouter', $settings->get_provider() );
		$this->assertSame( 'sk-existing', $settings->get_api_key( 'openai' ), 'Other keys are kept.' );

		$this->assertCount( 1, $this->exchanges );
		$this->assertSame( 'POST', $this->exchanges[0]['method'] );
		$this->assertSame( 'auth-code', $this->exchanges[0]['body']['code'] );
		$this->assertSame( 'S256', $this->exchanges[0]['body']['code_challenge_method'] );
		$this->assertSame(
			$query['code_challenge'],
			OpenRouterConnect::code_challenge( $this->exchanges[0]['body']['code_verifier'] ),
			'The verifier sent matches the challenge OpenRouter saw.'
		);
	}

	public function test_choosing_a_model_connects_and_selects_it(): void {
		parse_str( (string) wp_parse_url( $this->connect->begin( '', 'claude' ), PHP_URL_QUERY ), $query );
		$this->mock_exchange( 200, array( 'key' => 'sk-or-v1-test' ) );

		$this->assertSame( 'connected', $this->connect->complete( 'auth-code', $query['state'] ) );
		$this->assertSame( OpenRouterConnect::MODELS['claude']['model'], ( new Settings() )->get_model( 'openrouter' ) );
	}

	public function test_connecting_without_a_choice_keeps_the_saved_model(): void {
		( new Settings() )->update( array( 'openrouter_model' => 'mistralai/some-model' ) );
		$query = $this->begin();
		$this->mock_exchange( 200, array( 'key' => 'sk-or-v1-test' ) );
		$this->connect->complete( 'auth-code', $query['state'] );

		$this->assertSame( 'mistralai/some-model', ( new Settings() )->get_model( 'openrouter' ) );
	}

	public function test_switching_needs_a_connection_and_a_known_choice(): void {
		$this->assertFalse( $this->connect->switch_model( 'gemini' ), 'Not connected yet.' );
		$this->assertSame( 'openai', ( new Settings() )->get_provider() );

		( new Settings() )->update( array( 'openrouter_api_key' => 'sk-or-v1-test' ) );
		$this->assertFalse( $this->connect->switch_model( 'evil' ) );
		$this->assertTrue( $this->connect->switch_model( 'gemini' ) );

		$settings = new Settings();
		$this->assertSame( 'openrouter', $settings->get_provider() );
		$this->assertSame( OpenRouterConnect::MODELS['gemini']['model'], $settings->get_model( 'openrouter' ) );
		$this->assertSame( 'sk-or-v1-test', $settings->get_api_key( 'openrouter' ) );
	}

	public function test_buttons_say_openrouter_and_mark_the_model_in_use(): void {
		ob_start();
		$this->connect->render_choices( OpenRouterConnect::RETURN_TO_CHAT );
		$html = (string) ob_get_clean();

		$this->assertSame( 3, substr_count( $html, 'via OpenRouter' ) );
		$this->assertStringContainsString( 'model=claude', $html );
		$this->assertStringContainsString( 'return_to=chat', $html );

		( new Settings() )->update( array( 'openrouter_api_key' => 'sk-or-v1-test' ) );
		$this->connect->switch_model( 'claude' );
		ob_start();
		$this->connect->render_choices();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Claude is in use', $html );
		$this->assertSame( 2, substr_count( $html, 'via OpenRouter' ) );
	}

	public function test_state_mismatch_is_rejected_without_exchange(): void {
		$this->begin();
		$this->mock_exchange( 200, array( 'key' => 'sk-or-v1-test' ) );

		$this->assertSame( 'state', $this->connect->complete( 'auth-code', 'forged-state' ) );
		$this->assertCount( 0, $this->exchanges );
		$this->assertSame( '', ( new Settings() )->get_api_key( 'openrouter' ) );
	}

	public function test_verifier_is_single_use(): void {
		$query = $this->begin();
		$this->mock_exchange( 200, array( 'key' => 'sk-or-v1-test' ) );

		$this->assertSame( 'connected', $this->connect->complete( 'auth-code', $query['state'] ) );
		$this->assertSame( 'expired', $this->connect->complete( 'auth-code', $query['state'] ) );
		$this->assertCount( 1, $this->exchanges );
	}

	public function test_flow_is_per_user(): void {
		$query = $this->begin();
		$this->act_as( 'administrator' );

		$this->assertSame( 'expired', $this->connect->complete( 'auth-code', $query['state'] ) );
	}

	public function test_missing_code_means_denied(): void {
		$query = $this->begin();

		$this->assertSame( 'denied', $this->connect->complete( '', $query['state'] ) );
	}

	public function test_failed_exchange_stores_nothing(): void {
		$query = $this->begin();
		$this->mock_exchange( 403, array( 'error' => array( 'message' => 'Invalid code or code_verifier' ) ) );

		$this->assertSame( 'exchange', $this->connect->complete( 'bad-code', $query['state'] ) );
		$this->assertSame( '', ( new Settings() )->get_api_key( 'openrouter' ) );
		$this->assertSame( 'openai', ( new Settings() )->get_provider() );
	}

	public function test_disconnect_removes_key_through_the_settings_sanitizer(): void {
		$query = $this->begin();
		$this->mock_exchange( 200, array( 'key' => 'sk-or-v1-test' ) );
		$this->connect->complete( 'auth-code', $query['state'] );

		$this->connect->disconnect();

		$stored = get_option( Settings::OPTION_NAME );
		$this->assertSame( '', ( new Settings() )->get_api_key( 'openrouter' ) );
		$this->assertSame( 'sk-existing', ( new Settings() )->get_api_key( 'openai' ) );
		$this->assertArrayNotHasKey( 'clear_openrouter_api_key', $stored, 'The clear flag is not stored.' );
	}
}
