<?php

declare(strict_types=1);

namespace AIWordPressAssistant\Tests\Unit\AI;

use AIWordPressAssistant\AI\AIToolResult;
use AIWordPressAssistant\AI\OpenAIProvider;
use AIWordPressAssistant\AI\ProviderException;
use AIWordPressAssistant\Tests\Unit\TestCase;

final class OpenAIProviderTest extends TestCase {

	private function messages(): array {
		return array(
			array(
				'role'    => 'system',
				'content' => 'Be helpful.',
			),
			array(
				'role'    => 'user',
				'content' => 'List plugins',
			),
		);
	}

	private function function_call_response(): array {
		return array(
			'model'  => 'gpt-6.2-sol',
			'output' => array(
				array(
					'type'              => 'reasoning',
					'id'                => 'rs_1',
					'encrypted_content' => 'xyz',
					'summary'           => array(),
				),
				array(
					'type'      => 'function_call',
					'id'        => 'fc_1',
					'call_id'   => 'call_1',
					'name'      => 'get_plugins',
					'arguments' => '{"status":"inactive"}',
				),
			),
		);
	}

	public function test_request_format(): void {
		$this->queue_http( $this->function_call_response() );

		( new OpenAIProvider( 'sk-test' ) )->chat(
			$this->messages(),
			array(
				'tools'       => $this->tools(),
				'temperature' => 0.3,
				'model'       => 'gpt-6.2-sol',
			)
		);

		$request = $this->requests()[0];
		$body    = $request['body'];

		$this->assertSame( 'https://api.openai.com/v1/responses', $request['url'] );
		$this->assertSame( 'Bearer sk-test', $request['args']['headers']['Authorization'] );
		$this->assertSame( 'Be helpful.', $body['instructions'] );
		$this->assertSame(
			array(
				array(
					'role'    => 'user',
					'content' => 'List plugins',
				),
			),
			$body['input']
		);
		$this->assertFalse( $body['store'] );
		$this->assertSame( array( 'reasoning.encrypted_content' ), $body['include'] );
		$this->assertSame( 0.3, $body['temperature'] );
		$this->assertSame( 'get_plugins', $body['tools'][0]['name'] );
		$this->assertSame( 'function', $body['tools'][0]['type'] );
	}

	public function test_temperature_is_omitted_when_not_set(): void {
		$this->queue_http(
			array(
				'output' => array(
					array(
						'type'    => 'message',
						'content' => array(
							array(
								'type' => 'output_text',
								'text' => 'Hi',
							),
						),
					),
				),
			)
		);

		$response = ( new OpenAIProvider( 'sk-test' ) )->chat( $this->messages() );

		$this->assertSame( 'Hi', $response->get_content() );
		$this->assertArrayNotHasKey( 'temperature', $this->requests()[0]['body'] );
		$this->assertSame( OpenAIProvider::DEFAULT_MODEL, $this->requests()[0]['body']['model'] );
	}

	public function test_continuation_replays_output_and_adds_function_outputs(): void {
		$this->queue_http( $this->function_call_response() );
		$this->queue_http(
			array(
				'output' => array(
					array(
						'type'    => 'message',
						'content' => array(
							array(
								'type' => 'output_text',
								'text' => 'Two inactive.',
							),
						),
					),
				),
			)
		);

		$provider = new OpenAIProvider( 'sk-test' );
		$first    = $provider->chat( $this->messages() );

		$this->assertSame( 'call_1', $first->get_tool_calls()[0]->get_id() );
		$this->assertSame( array( 'status' => 'inactive' ), $first->get_tool_calls()[0]->get_arguments() );

		$final = $provider->continue_with_tool_results( $first, array( new AIToolResult( 'call_1', 'get_plugins', array( 'inactive' => 2 ) ) ) );

		$this->assertSame( 'Two inactive.', $final->get_content() );

		$input = $this->requests()[1]['body']['input'];
		$this->assertCount( 4, $input );
		$this->assertSame( 'reasoning', $input[1]['type'] );
		$this->assertSame( 'function_call', $input[2]['type'] );
		$this->assertSame(
			array(
				'type'    => 'function_call_output',
				'call_id' => 'call_1',
				'output'  => '{"inactive":2}',
			),
			$input[3]
		);
	}

	public function test_empty_response_throws(): void {
		$this->queue_http( array( 'output' => array() ) );

		$this->expectException( ProviderException::class );
		( new OpenAIProvider( 'sk-test' ) )->chat( $this->messages() );
	}

	public function test_transport_error_throws(): void {
		$GLOBALS['ai_wp_assistant_test']['http'][] = new \WP_Error( 'http_request_failed', 'cURL error 28: timed out' );

		$this->expectException( ProviderException::class );
		$this->expectExceptionMessage( 'timed out' );
		( new OpenAIProvider( 'sk-test' ) )->chat( $this->messages() );
	}

	public function test_malformed_arguments_become_empty_array(): void {
		$this->queue_http(
			array(
				'output' => array(
					array(
						'type'      => 'function_call',
						'call_id'   => 'c',
						'name'      => 'get_plugins',
						'arguments' => '{not json',
					),
				),
			)
		);

		$response = ( new OpenAIProvider( 'sk-test' ) )->chat( $this->messages() );

		$this->assertSame( array(), $response->get_tool_calls()[0]->get_arguments() );
	}
}
