<?php
/**
 * Anthropic (Claude) provider.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Talks to the Anthropic Messages API.
 *
 * The API is stateless: the continuation state holds the whole conversation,
 * including the assistant's content blocks exactly as returned (thinking
 * blocks must be sent back unchanged).
 */
class AnthropicProvider extends AbstractProvider {

	public const DEFAULT_MODEL = 'claude-opus-5-5';

	private const API_URL     = 'https://api.anthropic.com/v1/messages';
	private const API_VERSION = '2026-10-21';
	private const MAX_TOKENS  = 16000;

	/**
	 * Beta that re-runs a declined request on a fallback model.
	 */
	private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

	/**
	 * Model ID prefixes that accept server-side fallbacks.
	 */
	private const FALLBACK_MODELS = array( 'claude-fable-5', 'claude-mythos-5', 'claude-opus-5', 'claude-sonnet-5-5' );

	/**
	 * Models of the account.
	 *
	 * @return string[]
	 */
	public function list_models(): array {
		$this->require_api_key();

		$data = $this->get_json(
			'https://api.anthropic.com/v1/models?limit=100',
			array(
				'x-api-key'         => $this->api_key,
				'anthropic-version' => self::API_VERSION,
			)
		);

		return array_values( array_filter( array_column( (array) ( $data['data'] ?? array() ), 'id' ), 'is_string' ) );
	}

	/**
	 * Get provider identifier.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'anthropic';
	}

	/**
	 * Get provider name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'Anthropic';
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

		$system       = '';
		$conversation = array();

		foreach ( $messages as $message ) {
			$role = $message['role'] ?? '';

			if ( 'system' === $role ) {
				$system .= ( '' === $system ? '' : "\n\n" ) . (string) $message['content'];
				continue;
			}

			if ( in_array( $role, array( 'user', 'assistant' ), true ) ) {
				$conversation[] = array(
					'role'    => $role,
					'content' => (string) $message['content'],
				);
			}
		}

		return $this->send(
			array(
				'model'    => $this->model_from( $options, self::DEFAULT_MODEL ),
				'system'   => $system,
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
			throw new ProviderException( esc_html( __( 'The Anthropic conversation state is missing.', 'ai-admin-assistant' ) ) );
		}

		$blocks = array();

		foreach ( $tool_results as $tool_result ) {
			if ( ! $tool_result instanceof AIToolResult ) {
				continue;
			}

			$block = array(
				'type'        => 'tool_result',
				'tool_use_id' => $tool_result->get_call_id(),
				'content'     => $tool_result->to_json(),
			);

			if ( $tool_result->is_error() ) {
				$block['is_error'] = true;
			}

			$blocks[] = $block;
		}

		if ( empty( $blocks ) ) {
			throw new ProviderException( esc_html( __( 'No tool results were provided.', 'ai-admin-assistant' ) ) );
		}

		// Every result goes back in a single user message.
		$state['messages'][] = array(
			'role'    => 'user',
			'content' => $blocks,
		);

		return $this->send( $state, $options );
	}

	/**
	 * Send a request built from conversation state.
	 *
	 * @param array $state   Array with model, system and messages.
	 * @param array $options Provider options.
	 *
	 * @return AIResponse
	 *
	 * @throws ProviderException When the model declines the request.
	 */
	private function send( array $state, array $options ): AIResponse {
		$model = $state['model'];

		$body = array(
			'model'      => $model,
			'max_tokens' => isset( $options['max_tokens'] ) ? absint( $options['max_tokens'] ) : self::MAX_TOKENS,
			'messages'   => $state['messages'],
		);

		if ( '' !== $state['system'] ) {
			$body['system'] = $state['system'];
		}

		$tools = $this->convert_tools( $options['tools'] ?? array() );

		if ( ! empty( $tools ) ) {
			$body['tools'] = $tools;
		}

		/*
		 * API version 2026-10-21 rejects temperature, so the option is not
		 * sent to Anthropic.
		 */
		$headers = array(
			'x-api-key'         => $this->api_key,
			'anthropic-version' => self::API_VERSION,
		);

		if ( $this->supports_fallbacks( $model ) ) {
			$headers['anthropic-beta'] = self::FALLBACK_BETA;
			$body['fallbacks']         = 'default';
		}

		$data = $this->post_json( self::API_URL, $headers, $body );

		if ( 'refusal' === ( $data['stop_reason'] ?? '' ) ) {
			throw new ProviderException( esc_html( __( 'The model declined to answer this request.', 'ai-admin-assistant' ) ) );
		}

		$content    = isset( $data['content'] ) && is_array( $data['content'] ) ? $data['content'] : array();
		$text       = '';
		$tool_calls = array();

		foreach ( $content as $block ) {
			$type = $block['type'] ?? '';

			if ( 'text' === $type && isset( $block['text'] ) ) {
				$text .= $block['text'];
			} elseif ( 'tool_use' === $type ) {
				$tool_calls[] = new AIToolCall(
					(string) ( $block['id'] ?? '' ),
					(string) ( $block['name'] ?? '' ),
					$this->decode_arguments( $block['input'] ?? array() )
				);
			}
		}

		if ( '' === $text && empty( $tool_calls ) ) {
			throw new ProviderException( esc_html( __( 'Anthropic returned an empty response.', 'ai-admin-assistant' ) ) );
		}

		// Keep the assistant turn exactly as returned so it can be replayed.
		$state['messages'][] = array(
			'role'    => 'assistant',
			'content' => $content,
		);

		return new AIResponse(
			content: $text,
			provider: $this->get_id(),
			model: $data['model'] ?? $model,
			raw_response: $data,
			tool_calls: $tool_calls,
			state: $state
		);
	}

	/**
	 * Convert registry tool definitions to Anthropic's format.
	 *
	 * @param array $tools Tool definitions.
	 *
	 * @return array
	 */
	private function convert_tools( array $tools ): array {
		$converted = array();

		foreach ( $tools as $tool ) {
			$converted[] = array(
				'name'         => $tool['name'],
				'description'  => $tool['description'],
				'input_schema' => $tool['parameters'],
			);
		}

		return $converted;
	}

	/**
	 * Whether the model accepts server-side fallbacks.
	 *
	 * @param string $model Model ID.
	 *
	 * @return bool
	 */
	private function supports_fallbacks( string $model ): bool {
		foreach ( self::FALLBACK_MODELS as $prefix ) {
			if ( str_starts_with( $model, $prefix ) ) {
				return true;
			}
		}

		return false;
	}
}
