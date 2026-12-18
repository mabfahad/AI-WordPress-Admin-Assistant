<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Unit\AI;

use AIAdminAssistant\AI\AIProviderFactory;
use AIAdminAssistant\AI\AIToolResult;
use AIAdminAssistant\AI\OpenRouterProvider;
use AIAdminAssistant\AI\ProviderException;
use AIAdminAssistant\Settings\Settings;
use AIAdminAssistant\Tests\Unit\TestCase;

final class OpenRouterProviderTest extends TestCase {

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

	private function tool_call_response(): array {
		return array(
			'model'   => 'openai/gpt-5.2',
			'choices' => array(
				array(
					'finish_reason' => 'tool_calls',
					'message'       => array(
						'role'       => 'assistant',
						'content'    => null,
						'tool_calls' => array(
							array(
								'id'       => 'call_1',
								'type'     => 'function',
								'function' => array(
									'name'      => 'get_plugins',
									'arguments' => '{"status":"active"}',
								),
							),
						),
					),
				),
			),
		);
	}

	public function test_request_format(): void {
		$this->queue_http( $this->tool_call_response() );

		( new OpenRouterProvider( 'or-key' ) )->chat(
			$this->messages(),
			array(
				'tools'       => $this->tools(),
				'temperature' => 0.2,
				'model'       => 'anthropic/claude-opus-5-5',
			)
		);

		$request = $this->requests()[0];
		$body    = $request['body'];
		$headers = $request['args']['headers'];

		$this->assertSame( 'https://openrouter.ai/api/v1/chat/completions', $request['url'] );
		$this->assertSame( 'Bearer or-key', $headers['Authorization'] );
		$this->assertSame( 'AI Admin Assistant', $headers['X-OpenRouter-Title'] );
		$this->assertSame( 'https://example.test/', $headers['HTTP-Referer'] );
		$this->assertSame( 'anthropic/claude-opus-5-5', $body['model'] );
		$this->assertSame( 'system', $body['messages'][0]['role'] );
		$this->assertSame( 0.2, $body['temperature'] );
		$this->assertSame( 'function', $body['tools'][0]['type'] );
		$this->assertSame( 'get_plugins', $body['tools'][0]['function']['name'] );
		$this->assertStringContainsString( '"parameters":{"type":"object","properties":{}}', $request['args']['body'] );
	}

	public function test_tool_loop(): void {
		$this->queue_http( $this->tool_call_response() );
		$this->queue_http(
			array(
				'choices' => array(
					array(
						'finish_reason' => 'stop',
						'message'       => array(
							'role'    => 'assistant',
							'content' => 'Three active.',
						),
					),
				),
			)
		);

		$provider = new OpenRouterProvider( 'or-key' );
		$first    = $provider->chat( $this->messages(), array( 'tools' => $this->tools() ) );

		$this->assertSame( 'call_1', $first->get_tool_calls()[0]->get_id() );
		$this->assertSame( array( 'status' => 'active' ), $first->get_tool_calls()[0]->get_arguments() );

		$final = $provider->continue_with_tool_results(
			$first,
			array( new AIToolResult( 'call_1', 'get_plugins', array( 'active' => 3 ) ) ),
			array( 'tools' => $this->tools() )
		);

		$this->assertSame( 'Three active.', $final->get_content() );

		$body     = $this->requests()[1]['body'];
		$messages = $body['messages'];

		$this->assertNotEmpty( $body['tools'], 'Tools are required on every request.' );
		$this->assertSame( 'assistant', $messages[2]['role'] );
		$this->assertSame( 'call_1', $messages[2]['tool_calls'][0]['id'] );
		$this->assertSame(
			array(
				'role'         => 'tool',
				'tool_call_id' => 'call_1',
				'content'      => '{"active":3}',
			),
			$messages[3]
		);
	}

	public function test_choice_error_throws(): void {
		$this->queue_http(
			array(
				'choices' => array(
					array(
						'finish_reason' => 'error',
						'error'         => array( 'message' => 'Upstream provider unavailable' ),
						'message'       => array( 'content' => '' ),
					),
				),
			)
		);

		$this->expectException( ProviderException::class );
		$this->expectExceptionMessage( 'Upstream provider unavailable' );
		( new OpenRouterProvider( 'or-key' ) )->chat( $this->messages() );
	}

	public function test_credit_error_reports_message(): void {
		$this->queue_http( array( 'error' => array( 'message' => 'Insufficient credits' ) ), 402 );

		$this->expectException( ProviderException::class );
		$this->expectExceptionMessage( 'Insufficient credits' );
		( new OpenRouterProvider( 'or-key' ) )->chat( $this->messages() );
	}

	public function test_factory_selects_openrouter(): void {
		$GLOBALS['ai_admin_assistant_test']['options'][ Settings::OPTION_NAME ] = array(
			'provider'           => 'openrouter',
			'openrouter_api_key' => 'or-key',
		);

		$factory = new AIProviderFactory( new Settings() );

		$this->assertInstanceOf( OpenRouterProvider::class, $factory->make() );
		$this->assertSame( OpenRouterProvider::DEFAULT_MODEL, $factory->options()['model'] );
	}
}
