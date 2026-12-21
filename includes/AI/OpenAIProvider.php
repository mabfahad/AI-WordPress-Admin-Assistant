<?php
/**
 * OpenAI provider.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Talks to the OpenAI Responses API.
 *
 * Requests are stateless (store: false): the continuation state keeps the
 * input items plus every output item, and reasoning items carry their
 * encrypted content so they can be passed back with tool outputs.
 */
class OpenAIProvider extends AbstractProvider {

	public const DEFAULT_MODEL = 'gpt-6.2-sol';

	private const API_URL    = 'https://api.openai.com/v1/responses';
	private const MAX_TOKENS = 16000;

	/**
	 * Chat-capable models of the account.
	 *
	 * @return string[]
	 */
	public function list_models(): array {
		$this->require_api_key();

		$data = $this->get_json( 'https://api.openai.com/v1/models', array( 'Authorization' => 'Bearer ' . $this->api_key ) );
		$ids  = array_filter( array_column( (array) ( $data['data'] ?? array() ), 'id' ), 'is_string' );

		// The list also holds embedding, speech, image and moderation models.
		return array_values( preg_grep( '/embedding|tts|whisper|dall-e|moderation|audio|realtime|image|transcribe|search|babbage|davinci/', $ids, PREG_GREP_INVERT ) );
	}

	/**
	 * Get provider identifier.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'openai';
	}

	/**
	 * Get provider name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'OpenAI';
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

		$instructions = '';
		$input        = array();

		foreach ( $messages as $message ) {
			$role = $message['role'] ?? '';

			if ( 'system' === $role ) {
				$instructions .= ( '' === $instructions ? '' : "\n\n" ) . (string) $message['content'];
				continue;
			}

			if ( in_array( $role, array( 'user', 'assistant' ), true ) ) {
				$input[] = array(
					'role'    => $role,
					'content' => (string) $message['content'],
				);
			}
		}

		return $this->send(
			array(
				'model'        => $this->model_from( $options, self::DEFAULT_MODEL ),
				'instructions' => $instructions,
				'input'        => $input,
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

		if ( empty( $state['input'] ) ) {
			throw new ProviderException( esc_html( __( 'The OpenAI conversation state is missing.', 'ai-admin-assistant' ) ) );
		}

		$added = 0;

		foreach ( $tool_results as $tool_result ) {
			if ( ! $tool_result instanceof AIToolResult ) {
				continue;
			}

			$state['input'][] = array(
				'type'    => 'function_call_output',
				'call_id' => $tool_result->get_call_id(),
				'output'  => $tool_result->to_json(),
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
	 * @param array $state   Array with model, instructions and input.
	 * @param array $options Provider options.
	 *
	 * @return AIResponse
	 *
	 * @throws ProviderException When the response cannot be used.
	 */
	private function send( array $state, array $options ): AIResponse {
		$body = array(
			'model'             => $state['model'],
			'input'             => $state['input'],
			'store'             => false,
			'include'           => array( 'reasoning.encrypted_content' ),
			'max_output_tokens' => isset( $options['max_tokens'] ) ? absint( $options['max_tokens'] ) : self::MAX_TOKENS,
		);

		if ( '' !== $state['instructions'] ) {
			$body['instructions'] = $state['instructions'];
		}

		if ( ! empty( $options['tools'] ) ) {
			$body['tools'] = $options['tools'];
		}

		if ( isset( $options['temperature'] ) ) {
			$body['temperature'] = (float) $options['temperature'];
		}

		$data = $this->post_json(
			self::API_URL,
			array( 'Authorization' => 'Bearer ' . $this->api_key ),
			$body
		);

		$output     = isset( $data['output'] ) && is_array( $data['output'] ) ? $data['output'] : array();
		$text       = '';
		$tool_calls = array();

		foreach ( $output as $item ) {
			$type = $item['type'] ?? '';

			if ( 'message' === $type ) {
				foreach ( $item['content'] ?? array() as $part ) {
					if ( 'output_text' === ( $part['type'] ?? '' ) && isset( $part['text'] ) ) {
						$text .= $part['text'];
					} elseif ( 'refusal' === ( $part['type'] ?? '' ) && isset( $part['refusal'] ) ) {
						$text .= $part['refusal'];
					}
				}
			} elseif ( 'function_call' === $type ) {
				$tool_calls[] = new AIToolCall(
					(string) ( $item['call_id'] ?? '' ),
					(string) ( $item['name'] ?? '' ),
					$this->decode_arguments( $item['arguments'] ?? '' )
				);
			}
		}

		if ( '' === $text && empty( $tool_calls ) ) {
			throw new ProviderException( esc_html( __( 'OpenAI returned an empty response.', 'ai-admin-assistant' ) ) );
		}

		// Output items, reasoning included, are replayed with the tool outputs.
		foreach ( $output as $item ) {
			$state['input'][] = $item;
		}

		return new AIResponse(
			content: $text,
			provider: $this->get_id(),
			model: $data['model'] ?? $state['model'],
			raw_response: $data,
			tool_calls: $tool_calls,
			state: $state
		);
	}
}
