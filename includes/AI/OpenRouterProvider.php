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
 *
 * Requests are stateless: the continuation state keeps the messages,
 * including the assistant message with its tool_calls.
 */
class OpenRouterProvider extends AbstractProvider {

	public const DEFAULT_MODEL = 'openai/gpt-5.2';

	private const API_URL    = 'https://openrouter.ai/api/v1/chat/completions';
	private const MAX_TOKENS = 16000;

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
	 * Send a conversation.
	 *
	 * @param array $messages Conversation messages.
	 * @param array $options  Provider options.
	 *
	 * @return AIResponse
	 */
	public function chat( array $messages, array $options = array() ): AIResponse {
		$this->require_api_key();

		$conversation = array();

		foreach ( $messages as $message ) {
			if ( in_array( $message['role'] ?? '', array( 'system', 'user', 'assistant' ), true ) ) {
				$conversation[] = array(
					'role'    => $message['role'],
					'content' => (string) $message['content'],
				);
			}
		}

		return $this->send(
			array(
				'model'    => $this->model_from( $options, self::DEFAULT_MODEL ),
				'messages' => $conversation,
			),
			$options
		);
	}

	/**
	 * Send tool results back.
	 *
	 * @param AIResponse     $response     Response that requested tools.
	 * @param AIToolResult[] $tool_results Tool results.
	 * @param array          $options      Provider options.
	 *
	 * @return AIResponse
	 *
	 * @throws ProviderException When the state or results are missing.
	 */
	public function continue_with_tool_results( AIResponse $response, array $tool_results, array $options = array() ): AIResponse {
		$this->require_api_key();

		$state = $response->get_state();

		if ( empty( $state['messages'] ) ) {
			throw new ProviderException( esc_html( __( 'The OpenRouter conversation state is missing.', 'ai-admin-assistant' ) ) );
		}

		$added = 0;

		foreach ( $tool_results as $tool_result ) {
			if ( ! $tool_result instanceof AIToolResult ) {
				continue;
			}

			$state['messages'][] = array(
				'role'         => 'tool',
				'tool_call_id' => $tool_result->get_call_id(),
				'content'      => $tool_result->to_json(),
			);
			++$added;
		}

		if ( 0 === $added ) {
			throw new ProviderException( esc_html( __( 'No tool results were provided.', 'ai-admin-assistant' ) ) );
		}

		return $this->send( $state, $options );
	}

	/**
	 * Send a request built from conversation state.
	 *
	 * @param array $state   Array with model and messages.
	 * @param array $options Provider options.
	 *
	 * @return AIResponse
	 *
	 * @throws ProviderException When the response cannot be used.
	 */
	private function send( array $state, array $options ): AIResponse {
		$body = array(
			'model'      => $state['model'],
			'messages'   => $state['messages'],
			'max_tokens' => isset( $options['max_tokens'] ) ? absint( $options['max_tokens'] ) : self::MAX_TOKENS,
		);

		// Tools are sent on every request, including tool-result follow-ups.
		$tools = $this->convert_tools( $options['tools'] ?? array() );

		if ( ! empty( $tools ) ) {
			$body['tools'] = $tools;
		}

		if ( isset( $options['temperature'] ) ) {
			$body['temperature'] = (float) $options['temperature'];
		}

		$data = $this->post_json(
			self::API_URL,
			array(
				'Authorization'      => 'Bearer ' . $this->api_key,
				// Optional app attribution shown in the user's OpenRouter activity.
				'HTTP-Referer'       => home_url( '/' ),
				'X-OpenRouter-Title' => 'AI Admin Assistant',
			),
			$body
		);

		$choice  = $data['choices'][0] ?? array();
		$message = isset( $choice['message'] ) && is_array( $choice['message'] ) ? $choice['message'] : array();

		if ( 'error' === ( $choice['finish_reason'] ?? '' ) || isset( $choice['error'] ) ) {
			throw new ProviderException(
				esc_html(
					sprintf(
						/* translators: %s: error message from OpenRouter. */
						__( 'OpenRouter could not complete the request: %s', 'ai-admin-assistant' ),
						sanitize_text_field( (string) ( $choice['error']['message'] ?? __( 'unknown error', 'ai-admin-assistant' ) ) )
					)
				)
			);
		}

		$text       = is_string( $message['content'] ?? null ) ? $message['content'] : '';
		$tool_calls = array();

		foreach ( $message['tool_calls'] ?? array() as $call ) {
			$tool_calls[] = new AIToolCall(
				(string) ( $call['id'] ?? '' ),
				(string) ( $call['function']['name'] ?? '' ),
				$this->decode_arguments( $call['function']['arguments'] ?? '' )
			);
		}

		if ( '' === $text && empty( $tool_calls ) ) {
			throw new ProviderException( esc_html( __( 'OpenRouter returned an empty response.', 'ai-admin-assistant' ) ) );
		}

		// Replay the assistant turn, tool calls included, with the results.
		$assistant = array(
			'role'    => 'assistant',
			'content' => $message['content'] ?? null,
		);

		if ( ! empty( $message['tool_calls'] ) ) {
			$assistant['tool_calls'] = $message['tool_calls'];
		}

		$state['messages'][] = $assistant;

		return new AIResponse(
			content: $text,
			provider: $this->get_id(),
			model: $data['model'] ?? $state['model'],
			raw_response: $data,
			tool_calls: $tool_calls,
			state: $state
		);
	}

	/**
	 * Convert registry tool definitions to the Chat Completions format.
	 *
	 * @param array $tools Tool definitions.
	 *
	 * @return array
	 */
	private function convert_tools( array $tools ): array {
		$converted = array();

		foreach ( $tools as $tool ) {
			$converted[] = array(
				'type'     => 'function',
				'function' => array(
					'name'        => $tool['name'],
					'description' => $tool['description'],
					'parameters'  => $tool['parameters'],
				),
			);
		}

		return $converted;
	}
}
