<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Integration;

use AIAdminAssistant\Settings\Settings;

/**
 * The test-connection endpoint, with the OpenAI API answered by a filter.
 */
final class ConnectionEndpointTest extends IntegrationTestCase {

	private array $sent = array();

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

	public function test_provider_error_is_returned_readably(): void {
		$this->act_as( 'administrator' );
		$this->mock_openai( 401, array( 'error' => array( 'message' => "Incorrect API key provided. You can't use it." ) ) );

		$response = $this->request( 'openai' );

		$this->assertSame( 502, $response->get_status() );
		$this->assertStringContainsString( "You can't use it.", $response->get_data()['message'] );
	}
}
