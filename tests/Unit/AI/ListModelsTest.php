<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Unit\AI;

use AIAdminAssistant\AI\AnthropicProvider;
use AIAdminAssistant\AI\GeminiProvider;
use AIAdminAssistant\AI\OpenAIProvider;
use AIAdminAssistant\AI\OpenRouterProvider;
use AIAdminAssistant\AI\ProviderException;
use AIAdminAssistant\Tests\Unit\TestCase;

/**
 * Model lists for the settings screen.
 */
final class ListModelsTest extends TestCase {

	public function test_openrouter_lists_tool_capable_models_without_a_key(): void {
		$this->queue_http( array( 'data' => array( array( 'id' => 'openai/gpt-5.2' ), array( 'id' => 'qwen/qwen3' ), array( 'name' => 'no id' ) ) ) );

		$models = ( new OpenRouterProvider( '' ) )->list_models();

		$this->assertSame( array( 'openai/gpt-5.2', 'qwen/qwen3' ), $models );
		$this->assertStringContainsString( 'supported_parameters=tools', $this->requests()[0]['url'] );
	}

	public function test_openai_drops_non_chat_models(): void {
		$this->queue_http(
			array(
				'data' => array(
					array( 'id' => 'gpt-6.2-sol' ),
					array( 'id' => 'text-embedding-3-large' ),
					array( 'id' => 'tts-1' ),
					array( 'id' => 'o5-mini' ),
				),
			)
		);

		$models = ( new OpenAIProvider( 'sk-test' ) )->list_models();

		$this->assertSame( array( 'gpt-6.2-sol', 'o5-mini' ), $models );
		$this->assertSame( 'Bearer sk-test', $this->requests()[0]['args']['headers']['Authorization'] );
	}

	public function test_anthropic_lists_models(): void {
		$this->queue_http( array( 'data' => array( array( 'id' => 'claude-opus-5-5' ) ) ) );

		$this->assertSame( array( 'claude-opus-5-5' ), ( new AnthropicProvider( 'sk-ant' ) )->list_models() );
		$this->assertSame( 'sk-ant', $this->requests()[0]['args']['headers']['x-api-key'] );
	}

	public function test_gemini_keeps_generate_content_models_without_prefix(): void {
		$this->queue_http(
			array(
				'models' => array(
					array(
						'name'                       => 'models/gemini-3.6-flash',
						'supportedGenerationMethods' => array( 'generateContent', 'countTokens' ),
					),
					array(
						'name'                       => 'models/text-embedding-004',
						'supportedGenerationMethods' => array( 'embedContent' ),
					),
				),
			)
		);

		$this->assertSame( array( 'gemini-3.6-flash' ), ( new GeminiProvider( 'g-key' ) )->list_models() );
	}

	public function test_keyed_providers_need_a_key(): void {
		$this->expectException( ProviderException::class );

		( new OpenAIProvider( '' ) )->list_models();
	}

	public function test_http_errors_throw(): void {
		$this->queue_http( array( 'error' => array( 'message' => 'Invalid key' ) ), 401 );
		$this->expectException( ProviderException::class );

		( new AnthropicProvider( 'bad' ) )->list_models();
	}
}
