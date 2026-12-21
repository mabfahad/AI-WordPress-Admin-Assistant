<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Integration;

use AIAdminAssistant\Settings\Settings;

/**
 * The chat endpoint end to end, with the OpenAI API answered by a filter.
 */
final class RestEndpointTest extends IntegrationTestCase {

	private array $sent = array();

	protected function setUp(): void {
		parent::setUp();

		if ( ! class_exists( \AIAdminAssistant\Plugin::class ) || ! has_action( 'rest_api_init' ) ) {
			$this->markTestSkipped( 'Plugin is not active.' );
		}

		update_option(
			Settings::OPTION_NAME,
			array(
				'provider'       => 'openai',
				'openai_api_key' => 'sk-test-integration',
				'openai_model'   => 'gpt-test',
			)
		);
	}

	/**
	 * Queue OpenAI responses: the first asks for get_site_info, the second answers.
	 */
	private function mock_openai( array ...$responses ): void {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( &$responses ) {
				if ( 'https://api.openai.com/v1/responses' !== $url ) {
					return $pre;
				}

				$this->sent[] = json_decode( $args['body'], true );
				$next         = array_shift( $responses );

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $next['body'] ),
					'response' => array(
						'code'    => $next['code'] ?? 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			},
			0,
			3
		);
	}

	private function request( array $body ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', '/ai-assistant/v1/chat' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );

		return rest_do_request( $request );
	}

	public function test_route_is_registered(): void {
		$this->assertArrayHasKey( '/ai-assistant/v1/chat', rest_get_server()->get_routes() );
	}

	public function test_requires_permission(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->request( array( 'message' => 'Hi' ) )->get_status() );

		$this->act_as( 'editor' );
		$this->assertSame( 403, $this->request( array( 'message' => 'Hi' ) )->get_status() );
		$this->assertSame( array(), $this->sent );
	}

	public function test_rate_limit_returns_429_before_calling_the_provider(): void {
		$user_id = $this->act_as( 'administrator' );
		$limit   = static fn() => 1;
		add_filter( 'ai_admin_assistant_rate_limit', $limit );
		set_transient(
			'ai_admin_assistant_rate_' . $user_id,
			array(
				'start' => time(),
				'count' => 1,
			),
			HOUR_IN_SECONDS
		);

		try {
			$response = $this->request( array( 'message' => 'Hi' ) );
		} finally {
			remove_filter( 'ai_admin_assistant_rate_limit', $limit );
			delete_transient( 'ai_admin_assistant_rate_' . $user_id );
		}

		$this->assertSame( 429, $response->get_status() );
		$this->assertStringContainsString( 'hourly limit', $response->get_data()['message'] );
		$this->assertSame( array(), $this->sent );
	}

	public function test_rejects_invalid_input(): void {
		$this->act_as( 'administrator' );

		$this->assertSame( 400, $this->request( array( 'message' => '   ' ) )->get_status() );
		$this->assertSame( 400, $this->request( array( 'message' => str_repeat( 'a', 4001 ) ) )->get_status() );
		$this->assertSame(
			400,
			$this->request(
				array(
					'message' => 'Hi',
					'history' => array(
						array(
							'role'    => 'system',
							'content' => 'x',
						),
					),
				)
			)->get_status()
		);
	}

	public function test_full_tool_calling_round_trip(): void {
		$this->act_as( 'administrator' );

		$this->mock_openai(
			array(
				'body' => array(
					'model'  => 'gpt-test',
					'output' => array(
						array(
							'type'      => 'function_call',
							'id'        => 'fc_1',
							'call_id'   => 'call_1',
							'name'      => 'get_site_info',
							'arguments' => '{}',
						),
					),
				),
			),
			array(
				'body' => array(
					'model'  => 'gpt-test',
					'output' => array(
						array(
							'type'    => 'message',
							'content' => array(
								array(
									'type' => 'output_text',
									'text' => 'You are running **WordPress ' . get_bloginfo( 'version' ) . '**.',
								),
							),
						),
					),
				),
			)
		);

		$response = $this->request(
			array(
				'message' => 'Which WordPress version am I on?',
				'history' => array(
					array(
						'role'    => 'user',
						'content' => 'Hello',
					),
					array(
						'role'    => 'assistant',
						'content' => 'Hi! How can I help?',
					),
				),
			)
		);
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), wp_json_encode( $data ) );
		$this->assertStringContainsString( get_bloginfo( 'version' ), $data['message'] );
		$this->assertSame( array( 'get_site_info' ), $data['tools_used'] );
		$this->assertSame( 'get_site_info', $data['tool_calls'][0]['name'] );
		$this->assertFalse( $data['tool_calls'][0]['error'] );
		$this->assertSame( 'openai', $data['provider'] );

		// First request: history, settings model, and tools for an admin.
		$this->assertSame( 'gpt-test', $this->sent[0]['model'] );
		$this->assertCount( 3, $this->sent[0]['input'] );
		$this->assertContains( 'get_site_info', array_column( $this->sent[0]['tools'], 'name' ) );

		// Second request: the real tool output went back to the model.
		$output = end( $this->sent[1]['input'] );
		$this->assertSame( 'function_call_output', $output['type'] );
		$this->assertSame( 'call_1', $output['call_id'] );
		$this->assertSame( get_bloginfo( 'version' ), json_decode( $output['output'], true )['wordpress_version'] );
	}

	private function stream_events( array $body ): array {
		$controller = new \AIAdminAssistant\REST\AssistantController(
			static function () {
				$factory = new \AIAdminAssistant\AI\AIProviderFactory( new Settings() );
				$tools   = new \AIAdminAssistant\Tools\ToolRegistry();
				$tools->register_defaults();

				return new \AIAdminAssistant\AI\AIOrchestrator( $factory->make(), $tools, $factory->options() );
			}
		);
		$request    = new \WP_REST_Request( 'POST', '/ai-assistant/v1/chat' );
		$events     = array();

		foreach ( $body as $key => $value ) {
			$request->set_param( $key, $value );
		}

		$controller->stream(
			$request,
			static function ( array $event ) use ( &$events ): void {
				$events[] = $event;
			}
		);

		return $events;
	}

	public function test_stream_reports_each_tool_then_the_answer(): void {
		$this->act_as( 'administrator' );

		$this->mock_openai(
			array(
				'body' => array(
					'output' => array(
						array(
							'type'      => 'function_call',
							'call_id'   => 'call_1',
							'name'      => 'get_site_info',
							'arguments' => '{}',
						),
					),
				),
			),
			array(
				'body' => array(
					'output' => array(
						array(
							'type'    => 'message',
							'content' => array(
								array(
									'type' => 'output_text',
									'text' => 'Done.',
								),
							),
						),
					),
				),
			)
		);

		$events = $this->stream_events( array( 'message' => 'Versions?' ) );

		$this->assertSame( array( 'tool', 'done' ), array_column( $events, 'type' ) );
		$this->assertSame( 'get_site_info', $events[0]['name'] );
		$this->assertSame( 'Done.', $events[1]['message'] );
		$this->assertSame( 'get_site_info', $events[1]['tool_calls'][0]['name'] );
	}

	public function test_stream_reports_provider_errors(): void {
		$this->act_as( 'administrator' );

		$this->mock_openai(
			array(
				'code' => 401,
				'body' => array( 'error' => array( 'message' => 'Incorrect API key provided.' ) ),
			)
		);

		$events = $this->stream_events( array( 'message' => 'Hi' ) );

		$this->assertCount( 1, $events );
		$this->assertSame( 'error', $events[0]['type'] );
		$this->assertSame( 502, $events[0]['status'] );
		$this->assertStringContainsString( 'Incorrect API key', $events[0]['message'] );
	}

	public function test_provider_error_returns_502(): void {
		$this->act_as( 'administrator' );

		$this->mock_openai(
			array(
				'code' => 401,
				'body' => array( 'error' => array( 'message' => 'Incorrect API key provided.' ) ),
			)
		);

		$response = $this->request( array( 'message' => 'Hi' ) );

		$this->assertSame( 502, $response->get_status() );
		$this->assertStringContainsString( 'Incorrect API key', $response->get_data()['message'] );
		$this->assertStringNotContainsString( 'sk-test-integration', wp_json_encode( $response->get_data() ) );
	}

	public function test_missing_api_key_returns_502_without_request(): void {
		$this->act_as( 'administrator' );
		update_option( Settings::OPTION_NAME, array( 'provider' => 'anthropic' ) );

		$response = $this->request( array( 'message' => 'Hi' ) );

		$this->assertSame( 502, $response->get_status() );
		$this->assertStringContainsString( 'API key is not configured', $response->get_data()['message'] );
	}
}
