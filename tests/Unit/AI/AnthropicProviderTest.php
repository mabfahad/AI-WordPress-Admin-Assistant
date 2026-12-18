<?php

declare(strict_types=1);

namespace AIWordPressAssistant\Tests\Unit\AI;

use AIWordPressAssistant\AI\AIToolResult;
use AIWordPressAssistant\AI\AnthropicProvider;
use AIWordPressAssistant\AI\ProviderException;
use AIWordPressAssistant\Tests\Unit\TestCase;

final class AnthropicProviderTest extends TestCase {

	private function messages(): array {
		return array(
			array(
				'role'    => 'system',
				'content' => 'Be helpful.',
			),
			array(
				'role'    => 'user',
				'content' => 'Hi',
			),
			array(
				'role'    => 'assistant',
				'content' => 'Hello!',
			),
			array(
				'role'    => 'user',
				'content' => 'List plugins',
			),
		);
	}

	private function tool_use_response(): array {
		return array(
			'model'       => 'claude-opus-5-5',
			'stop_reason' => 'tool_use',
			'content'     => array(
				array(
					'type'      => 'thinking',
					'thinking'  => '',
					'signature' => 'sig',
				),
				array(
					'type' => 'text',
					'text' => 'Let me check.',
				),
				array(
					'type'  => 'tool_use',
					'id'    => 'toolu_1',
					'name'  => 'get_plugins',
					'input' => array( 'status' => 'active' ),
				),
			),
		);
	}

	public function test_request_format(): void {
		$this->queue_http( $this->tool_use_response() );

		( new AnthropicProvider( 'sk-test' ) )->chat(
			$this->messages(),
			array(
				'tools'       => $this->tools(),
				'temperature' => 0.5,
				'model'       => 'claude-opus-5-5',
			)
		);

		$request = $this->requests()[0];
		$body    = $request['body'];
		$headers = $request['args']['headers'];

		$this->assertSame( 'https://api.anthropic.com/v1/messages', $request['url'] );
		$this->assertSame( 'sk-test', $headers['x-api-key'] );
		$this->assertSame( '2026-10-21', $headers['anthropic-version'] );
		$this->assertSame( 'server-side-fallback-2026-07-01', $headers['anthropic-beta'] );
		$this->assertSame( 'default', $body['fallbacks'] );
		$this->assertSame( 'claude-opus-5-5', $body['model'] );
		$this->assertSame( 'Be helpful.', $body['system'] );
		$this->assertCount( 3, $body['messages'] );
		$this->assertSame( 'user', $body['messages'][0]['role'] );
		$this->assertArrayNotHasKey( 'temperature', $body, 'API version 2026-10-21 rejects temperature.' );
		$this->assertSame( 'get_plugins', $body['tools'][0]['name'] );
		$this->assertArrayHasKey( 'input_schema', $body['tools'][0] );
		$this->assertStringContainsString( '"properties":{}', $request['args']['body'] );
	}

	public function test_models_without_fallback_support_omit_it(): void {
		$this->queue_http(
			array(
				'content' => array(
					array(
						'type' => 'text',
						'text' => 'ok',
					),
				),
			)
		);

		( new AnthropicProvider( 'sk-test' ) )->chat( $this->messages(), array( 'model' => 'claude-haiku-5-5' ) );

		$this->assertArrayNotHasKey( 'fallbacks', $this->requests()[0]['body'] );
		$this->assertArrayNotHasKey( 'anthropic-beta', $this->requests()[0]['args']['headers'] );
	}

	public function test_parses_tool_calls_and_text(): void {
		$this->queue_http( $this->tool_use_response() );

		$response = ( new AnthropicProvider( 'sk-test' ) )->chat( $this->messages() );

		$this->assertSame( 'Let me check.', $response->get_content() );
		$this->assertTrue( $response->has_tool_calls() );
		$call = $response->get_tool_calls()[0];
		$this->assertSame( 'toolu_1', $call->get_id() );
		$this->assertSame( 'get_plugins', $call->get_name() );
		$this->assertSame( array( 'status' => 'active' ), $call->get_arguments() );
	}

	public function test_continuation_replays_content_and_sends_all_results_in_one_message(): void {
		$this->queue_http( $this->tool_use_response() );
		$this->queue_http(
			array(
				'content' => array(
					array(
						'type' => 'text',
						'text' => 'You have 3 plugins.',
					),
				),
			)
		);

		$provider = new AnthropicProvider( 'sk-test' );
		$first    = $provider->chat( $this->messages() );
		$final    = $provider->continue_with_tool_results(
			$first,
			array(
				new AIToolResult( 'toolu_1', 'get_plugins', array( 'total' => 3 ) ),
				new AIToolResult( 'toolu_2', 'nope', array( 'error' => 'Unknown tool' ), true ),
			)
		);

		$this->assertSame( 'You have 3 plugins.', $final->get_content() );

		$messages  = $this->requests()[1]['body']['messages'];
		$assistant = $messages[ count( $messages ) - 2 ];
		$results   = $messages[ count( $messages ) - 1 ];

		$this->assertSame( 'assistant', $assistant['role'] );
		$this->assertSame( $this->tool_use_response()['content'], $assistant['content'], 'Assistant blocks, thinking included, are replayed unchanged.' );
		$this->assertSame( 'user', $results['role'] );
		$this->assertCount( 2, $results['content'] );
		$this->assertSame( 'tool_result', $results['content'][0]['type'] );
		$this->assertSame( 'toolu_1', $results['content'][0]['tool_use_id'] );
		$this->assertSame( '{"total":3}', $results['content'][0]['content'] );
		$this->assertArrayNotHasKey( 'is_error', $results['content'][0] );
		$this->assertTrue( $results['content'][1]['is_error'] );
	}

	public function test_refusal_throws(): void {
		$this->queue_http(
			array(
				'stop_reason' => 'refusal',
				'content'     => array(),
			)
		);

		$this->expectException( ProviderException::class );
		( new AnthropicProvider( 'sk-test' ) )->chat( $this->messages() );
	}

	public function test_http_error_includes_provider_message(): void {
		$this->queue_http( array( 'error' => array( 'message' => 'invalid x-api-key' ) ), 401 );

		$this->expectException( ProviderException::class );
		$this->expectExceptionMessage( 'invalid x-api-key' );
		( new AnthropicProvider( 'sk-bad' ) )->chat( $this->messages() );
	}

	public function test_missing_key_throws_without_request(): void {
		try {
			( new AnthropicProvider( '' ) )->chat( $this->messages() );
			$this->fail( 'Expected exception.' );
		} catch ( ProviderException $e ) {
			$this->assertStringContainsString( 'API key is not configured', $e->getMessage() );
		}

		$this->assertSame( array(), $this->requests() );
	}
}
