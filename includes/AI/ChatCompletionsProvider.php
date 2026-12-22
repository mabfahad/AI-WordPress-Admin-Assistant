<?php
/**
 * Base for providers that speak the OpenAI-compatible Chat Completions API.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Shared request and response handling for Chat Completions APIs, used by
 * OpenRouter and by local servers such as Ollama and LM Studio.
 *
 * Requests are stateless: the continuation state keeps the messages,
 * including the assistant message with its tool_calls.
 */
abstract class ChatCompletionsProvider extends AbstractProvider {

	protected const MAX_TOKENS = 16000;

	/**
	 * Full URL of the chat completions endpoint.
	 *
	 * @return string
	 */
	abstract protected function completions_url(): string;

	/**
	 * Model used when none is configured.
	 *
	 * @return string
	 */
	abstract protected function default_model(): string;

	/**
	 * Request headers, without Content-Type.
	 *
	 * @return array
	 */
	protected function request_headers(): array {
		return array( 'Authorization' => 'Bearer ' . $this->api_key );
	}

	/**
	 * Throw when the provider cannot be used yet.
	 *
	 * @return void
	 *
	 * @throws ProviderException When it is not configured.
	 */
	protected function ensure_ready(): void {
		$this->require_api_key();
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
		$this->ensure_ready();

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
				'model'    => $this->model_from( $options, $this->default_model() ),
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
		$this->ensure_ready();

		$state = $response->get_state();

		if ( empty( $state['messages'] ) ) {
			throw new ProviderException(
				esc_html(
					sprintf(
						/* translators: %s: AI provider name. */
						__( 'The %s conversation state is missing.', 'ai-admin-assistant' ),
						$this->get_name()
					)
				)
			);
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
			'max_tokens' => isset( $options['max_tokens'] ) ? absint( $options['max_tokens'] ) : static::MAX_TOKENS,
		);

		// Tools are sent on every request, including tool-result follow-ups.
		$tools = $this->convert_tools( $options['tools'] ?? array() );

		if ( ! empty( $tools ) ) {
			$body['tools'] = $tools;
		}

		if ( isset( $options['temperature'] ) ) {
			$body['temperature'] = (float) $options['temperature'];
		}

		$data = $this->post_json( $this->completions_url(), $this->request_headers(), $body );

		$choice  = $data['choices'][0] ?? array();
		$message = isset( $choice['message'] ) && is_array( $choice['message'] ) ? $choice['message'] : array();

		if ( 'error' === ( $choice['finish_reason'] ?? '' ) || isset( $choice['error'] ) ) {
			throw new ProviderException(
				esc_html(
					sprintf(
						/* translators: 1: AI provider name, 2: error message from the provider. */
						__( '%1$s could not complete the request: %2$s', 'ai-admin-assistant' ),
						$this->get_name(),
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
			throw new ProviderException(
				esc_html(
					sprintf(
						/* translators: %s: AI provider name. */
						__( '%s returned an empty response.', 'ai-admin-assistant' ),
						$this->get_name()
					)
				)
			);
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
