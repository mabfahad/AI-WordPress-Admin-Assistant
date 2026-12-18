<?php

declare(strict_types=1);

namespace AIWordPressAssistant\Tests\Unit\AI;

use AIWordPressAssistant\AI\AIToolResult;
use AIWordPressAssistant\AI\GeminiProvider;
use AIWordPressAssistant\AI\ProviderException;
use AIWordPressAssistant\Tests\Unit\TestCase;

final class GeminiProviderTest extends TestCase {

	private function function_call_response(): array {
		return array(
			'id'    => 'int_1',
			'model' => 'gemini-3.6-flash',
			'steps' => array(
				array(
					'type'      => 'function_call',
					'id'        => 'fc_1',
					'name'      => 'get_plugins',
					'arguments' => array( 'status' => 'all' ),
				),
			),
		);
	}

	public function test_single_turn_request(): void {
		$this->queue_http( $this->function_call_response() );

		( new GeminiProvider( 'g-key' ) )->chat(
			array(
				array(
					'role'    => 'system',
					'content' => 'Be helpful.',
				),
				array(
					'role'    => 'user',
					'content' => 'List plugins',
				),
			),
			array( 'tools' => $this->tools() )
		);

		$request = $this->requests()[0];

		$this->assertSame( 'https://generativelanguage.googleapis.com/v1beta/interactions', $request['url'] );
		$this->assertSame( 'g-key', $request['args']['headers']['x-goog-api-key'] );
		$this->assertSame( 'List plugins', $request['body']['input'] );
		$this->assertSame( 'Be helpful.', $request['body']['system_instruction'] );
		$this->assertTrue( $request['body']['store'] );
		$this->assertArrayNotHasKey( 'generation_config', $request['body'] );
	}

	public function test_history_maps_assistant_to_model_role(): void {
		$this->queue_http(
			array(
				'id'    => 'x',
				'steps' => array(
					array(
						'type'    => 'model_output',
						'content' => array(
							array(
								'type' => 'text',
								'text' => 'Sure',
							),
						),
					),
				),
			)
		);

		$response = ( new GeminiProvider( 'g-key' ) )->chat(
			array(
				array(
					'role'    => 'user',
					'content' => 'Hi',
				),
				array(
					'role'    => 'assistant',
					'content' => 'Hello',
				),
				array(
					'role'    => 'user',
					'content' => 'Help',
				),
			),
			array( 'temperature' => 0.2 )
		);

		$input = $this->requests()[0]['body']['input'];

		$this->assertSame( 'Sure', $response->get_content() );
		$this->assertSame( array( 'user', 'model', 'user' ), array_column( $input, 'role' ) );
		$this->assertSame( 0.2, $this->requests()[0]['body']['generation_config']['temperature'] );
	}

	public function test_continuation_uses_previous_interaction(): void {
		$this->queue_http( $this->function_call_response() );
		$this->queue_http(
			array(
				'id'    => 'int_2',
				'steps' => array(
					array(
						'type'    => 'model_output',
						'content' => array(
							array(
								'type' => 'text',
								'text' => 'Done',
							),
						),
					),
				),
			)
		);

		$provider = new GeminiProvider( 'g-key' );
		$first    = $provider->chat(
			array(
				array(
					'role'    => 'user',
					'content' => 'List plugins',
				),
			),
			array( 'tools' => $this->tools() )
		);
		$final    = $provider->continue_with_tool_results( $first, array( new AIToolResult( 'fc_1', 'get_plugins', array( 'total' => 1 ) ) ), array( 'tools' => $this->tools() ) );

		$body = $this->requests()[1]['body'];

		$this->assertSame( 'Done', $final->get_content() );
		$this->assertSame( 'int_1', $body['previous_interaction_id'] );
		$this->assertNotEmpty( $body['tools'], 'Tools are interaction-scoped and resent.' );
		$this->assertSame(
			array(
				'type'    => 'function_result',
				'call_id' => 'fc_1',
				'name'    => 'get_plugins',
				'result'  => array(
					array(
						'type' => 'text',
						'text' => '{"total":1}',
					),
				),
			),
			$body['input'][0]
		);
	}

	public function test_tool_call_without_interaction_id_throws(): void {
		$response = $this->function_call_response();
		unset( $response['id'] );
		$this->queue_http( $response );

		$this->expectException( ProviderException::class );
		( new GeminiProvider( 'g-key' ) )->chat(
			array(
				array(
					'role'    => 'user',
					'content' => 'x',
				),
			)
		);
	}
}
