<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Unit\AI;

use AIAdminAssistant\AI\AIToolResult;
use AIAdminAssistant\AI\LocalProvider;
use AIAdminAssistant\AI\ProviderException;
use AIAdminAssistant\Tests\Unit\TestCase;

final class LocalProviderTest extends TestCase {

	private function messages(): array {
		return array(
			array(
				'role'    => 'user',
				'content' => 'List plugins',
			),
		);
	}

	public function test_posts_to_the_server_address_without_a_key(): void {
		$this->queue_http(
			array(
				'model'   => 'qwen3',
				'choices' => array( array( 'message' => array( 'content' => 'Hi' ) ) ),
			)
		);

		$response = ( new LocalProvider( 'http://localhost:11434/v1/' ) )->chat( $this->messages(), array( 'tools' => $this->tools() ) );
		$request  = $this->requests()[0];

		$this->assertSame( 'Hi', $response->get_content() );
		$this->assertSame( 'local', $response->get_provider() );
		$this->assertSame( 'http://localhost:11434/v1/chat/completions', $request['url'] );
		$this->assertArrayNotHasKey( 'Authorization', $request['args']['headers'] );
		$this->assertSame( 'qwen3', $request['body']['model'] );
		$this->assertSame( 'get_plugins', $request['body']['tools'][0]['function']['name'] );
		$this->assertSame( 300, $request['args']['timeout'] );
	}

	public function test_sends_the_key_when_set(): void {
		$this->queue_http( array( 'choices' => array( array( 'message' => array( 'content' => 'Hi' ) ) ) ) );

		( new LocalProvider( 'http://10.0.0.5:1234/v1', 'lm-key' ) )->chat( $this->messages(), array( 'model' => 'llama-3.3' ) );

		$this->assertSame( 'Bearer lm-key', $this->requests()[0]['args']['headers']['Authorization'] );
		$this->assertSame( 'llama-3.3', $this->requests()[0]['body']['model'] );
	}

	public function test_tool_round_trip(): void {
		$this->queue_http(
			array(
				'choices' => array(
					array(
						'message' => array(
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
			)
		);
		$this->queue_http( array( 'choices' => array( array( 'message' => array( 'content' => 'Two plugins.' ) ) ) ) );

		$provider = new LocalProvider( 'http://localhost:11434/v1' );
		$first    = $provider->chat( $this->messages() );

		$this->assertSame( array( 'status' => 'active' ), $first->get_tool_calls()[0]->get_arguments() );

		$second = $provider->continue_with_tool_results( $first, array( new AIToolResult( 'call_1', 'get_plugins', array( 'total' => 2 ) ) ) );
		$sent   = $this->requests()[1]['body']['messages'];

		$this->assertSame( 'Two plugins.', $second->get_content() );
		$this->assertSame( 'tool', end( $sent )['role'] );
		$this->assertSame( 'call_1', end( $sent )['tool_call_id'] );
	}

	public function test_requires_a_server_address(): void {
		$this->expectException( ProviderException::class );
		$this->expectExceptionMessage( 'server address is not configured' );

		( new LocalProvider( '' ) )->chat( $this->messages() );
	}

	public function test_lists_installed_models(): void {
		$this->queue_http( array( 'data' => array( array( 'id' => 'qwen3:8b' ), array( 'id' => 'llama3.2' ) ) ) );

		$this->assertSame( array( 'qwen3:8b', 'llama3.2' ), ( new LocalProvider( 'http://localhost:11434/v1' ) )->list_models() );
		$this->assertSame( 'http://localhost:11434/v1/models', $this->requests()[0]['url'] );
	}
}
