<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Integration;

use AIAdminAssistant\Settings\Settings;

/**
 * The test-connection endpoint, with the OpenAI API answered by a filter.
 */
final class ConnectionEndpointTest extends IntegrationTestCase {

	private array $sent = array();
	private array $keys = array();

	protected function setUp(): void {
		parent::setUp();

		if ( ! class_exists( \AIAdminAssistant\Plugin::class ) || ! has_action( 'rest_api_init' ) ) {
			$this->markTestSkipped( 'Plugin is not active.' );
		}

		update_option(
			Settings::OPTION_NAME,
			array(
				'provider'       => 'openrouter',
				'openai_api_key' => 'sk-test-integration',
				'openai_model'   => 'gpt-test',
			)
		);
	}

	private function mock_openai( int $code, array $body ): void {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $code, $body ) {
				if ( 'https://api.openai.com/v1/responses' !== $url ) {
					return $pre;
				}

				$this->sent[] = json_decode( $args['body'], true );
				$this->keys[] = $args['headers']['Authorization'] ?? '';

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $body ),
					'response' => array(
						'code'    => $code,
						'message' => '',
					),
					'cookies'  => array(),
				);
			},
			0,
			3
		);
	}

	private function request( string $provider ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', '/ai-assistant/v1/test-connection' );
		$request->set_param( 'provider', $provider );

		return rest_do_request( $request );
	}

	public function test_requires_manage_options(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->request( 'openai' )->get_status() );

		$this->act_as( 'editor' );
		$this->assertSame( 403, $this->request( 'openai' )->get_status() );
		$this->assertSame( array(), $this->sent );
	}

	public function test_rejects_unknown_provider(): void {
		$this->act_as( 'administrator' );

		$this->assertSame( 400, $this->request( 'not-a-provider' )->get_status() );
	}

	public function test_missing_key_is_reported_without_a_request(): void {
		$this->act_as( 'administrator' );

		$response = $this->request( 'anthropic' );

		$this->assertSame( 400, $response->get_status() );
		$this->assertStringContainsString( 'Anthropic', $response->get_data()['message'] );
	}

	public function test_tests_a_provider_other_than_the_selected_one(): void {
		$this->act_as( 'administrator' );
		$this->mock_openai(
			200,
			array(
				'model'  => 'gpt-test',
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
		);

		$response = $this->request( 'openai' );

		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertStringContainsString( 'gpt-test', $response->get_data()['message'] );
		$this->assertCount( 1, $this->sent );
		$this->assertSame( 'gpt-test', $this->sent[0]['model'] );
		$this->assertArrayNotHasKey( 'tools', $this->sent[0], 'The test sends no site data or tools.' );
	}

	public function test_a_typed_key_is_tested_but_not_saved(): void {
		$this->act_as( 'administrator' );
		$this->mock_openai(
			200,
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
		);
		$before = get_option( Settings::OPTION_NAME );

		$request = new \WP_REST_Request( 'POST', '/ai-assistant/v1/test-connection' );
		$request->set_param( 'provider', 'openai' );
		$request->set_param( 'api_key', ' sk-typed ' );
		$request->set_param( 'model', 'gpt-typed' );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertStringNotContainsString( 'sk-typed', $response->get_data()['message'] );
		$this->assertSame( array( 'Bearer sk-typed' ), $this->keys );
		$this->assertSame( 'gpt-typed', $this->sent[0]['model'] );
		$this->assertSame( $before, get_option( Settings::OPTION_NAME ) );
	}

	public function test_models_are_listed_and_cached(): void {
		$this->act_as( 'administrator' );
		$calls = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$calls ) {
				if ( 'https://api.openai.com/v1/models' !== $url ) {
					return $pre;
				}
				++$calls;

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( array( 'data' => array( array( 'id' => 'gpt-b' ), array( 'id' => 'gpt-a' ) ) ) ),
					'response' => array( 'code' => 200 ),
					'cookies'  => array(),
				);
			},
			0,
			3
		);

		$request = new \WP_REST_Request( 'GET', '/ai-assistant/v1/models' );
		$request->set_param( 'provider', 'openai' );

		try {
			$first  = rest_do_request( $request );
			$second = rest_do_request( $request );
		} finally {
			delete_transient( 'ai_admin_assistant_models_openai_' . substr( md5( 'sk-test-integration' ), 0, 8 ) );
		}

		$this->assertSame( 200, $first->get_status() );
		$this->assertSame( array( 'gpt-a', 'gpt-b' ), $first->get_data()['models'] );
		$this->assertSame( $first->get_data(), $second->get_data() );
		$this->assertSame( 1, $calls, 'The second request is served from the cache.' );
	}

	public function test_models_require_manage_options(): void {
		$this->act_as( 'editor' );

		$request = new \WP_REST_Request( 'GET', '/ai-assistant/v1/models' );
		$request->set_param( 'provider', 'openrouter' );

		$this->assertSame( 403, rest_do_request( $request )->get_status() );
	}

	public function test_provider_error_is_returned_readably(): void {
		$this->act_as( 'administrator' );
		$this->mock_openai( 401, array( 'error' => array( 'message' => "Incorrect API key provided. You can't use it." ) ) );

		$response = $this->request( 'openai' );

		$this->assertSame( 502, $response->get_status() );
		$this->assertStringContainsString( "You can't use it.", $response->get_data()['message'] );
	}
}
