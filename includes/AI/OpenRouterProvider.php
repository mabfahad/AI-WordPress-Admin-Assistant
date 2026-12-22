<?php
/**
 * OpenRouter provider.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Talks to OpenRouter's Chat Completions API.
 *
 * OpenRouter routes to models from many vendors (OpenAI, Anthropic, Google,
 * Meta, Mistral, DeepSeek and others) behind one OpenAI-compatible API. The
 * key is usually obtained with the "Connect with OpenRouter" OAuth flow.
 */
class OpenRouterProvider extends ChatCompletionsProvider {

	public const DEFAULT_MODEL = 'openai/gpt-5.2';

	/**
	 * Models that support tool calling, from OpenRouter's public list.
	 *
	 * @return string[]
	 */
	public function list_models(): array {
		$data = $this->get_json( 'https://openrouter.ai/api/v1/models?supported_parameters=tools', array() );

		return array_values( array_filter( array_column( (array) ( $data['data'] ?? array() ), 'id' ), 'is_string' ) );
	}

	/**
	 * Get provider identifier.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'openrouter';
	}

	/**
	 * Get provider name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'OpenRouter';
	}

	/**
	 * Chat completions endpoint.
	 *
	 * @return string
	 */
	protected function completions_url(): string {
		return 'https://openrouter.ai/api/v1/chat/completions';
	}

	/**
	 * Default model.
	 *
	 * @return string
	 */
	protected function default_model(): string {
		return self::DEFAULT_MODEL;
	}

	/**
	 * Request headers, with optional app attribution shown in the user's
	 * OpenRouter activity.
	 *
	 * @return array
	 */
	protected function request_headers(): array {
		return array(
			'Authorization'      => 'Bearer ' . $this->api_key,
			'HTTP-Referer'       => home_url( '/' ),
			'X-OpenRouter-Title' => 'AI Admin Assistant',
		);
	}
}
