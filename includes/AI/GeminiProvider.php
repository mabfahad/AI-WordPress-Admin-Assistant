<?php
/**
 * Google Gemini provider.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Talks to the Gemini Interactions API.
 *
 * Interactions are stored by Gemini, so tool results are sent back with
 * previous_interaction_id instead of replaying the conversation. Tools are
 * interaction-scoped and are sent on every request.
 */
class GeminiProvider extends AbstractProvider {

	public const DEFAULT_MODEL = 'gemini-3.6-flash';

	private const API_URL = 'https://generativelanguage.googleapis.com/v1beta/interactions';

	/**
	 * Models that can generate content.
	 *
	 * @return string[]
	 */
	public function list_models(): array {
		$this->require_api_key();

		$data   = $this->get_json( 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=1000', array( 'x-goog-api-key' => $this->api_key ) );
		$models = array();

		foreach ( (array) ( $data['models'] ?? array() ) as $model ) {
			if ( is_array( $model ) && is_string( $model['name'] ?? null ) && in_array( 'generateContent', (array) ( $model['supportedGenerationMethods'] ?? array() ), true ) ) {
				$models[] = preg_replace( '#^models/#', '', $model['name'] );
			}
		}

		return $models;
	}

	/**
	 * Get provider identifier.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'gemini';
	}

	/**
	 * Get provider name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'Google Gemini';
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

		$model              = $this->model_from( $options, self::DEFAULT_MODEL );
		$system_instruction = '';
		$input              = array();

		foreach ( $messages as $message ) {
			$role = $message['role'] ?? '';

			if ( 'system' === $role ) {
				$system_instruction .= ( '' === $system_instruction ? '' : "\n\n" ) . (string) $message['content'];
				continue;
			}

			if ( ! in_array( $role, array( 'user', 'assistant' ), true ) ) {
				continue;
			}

			$input[] = array(
				'role'    => 'assistant' === $role ? 'model' : 'user',
				'content' => array(
					array(
						'type' => 'text',
						'text' => (string) $message['content'],
					),
				),
			);
		}//end foreach

		// A single user turn can be sent as a plain string.
		if ( 1 === count( $input ) ) {
			$input = $input[0]['content'][0]['text'];
		}

		$body = array(
			'model' => $model,
			'input' => $input,
			// Stored so the interaction can continue after tools run.
			'store' => true,
		);

		if ( '' !== $system_instruction ) {
			$body['system_instruction'] = $system_instruction;
		}

		return $this->send( $body, $options, $model );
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
	 * @throws ProviderException When the interaction ID or results are missing.
	 */
	public function continue_with_tool_results( AIResponse $response, array $tool_results, array $options = array() ): AIResponse {
		$this->require_api_key();

		$interaction_id = $response->get_interaction_id();

		if ( empty( $interaction_id ) ) {
			throw new ProviderException( esc_html( __( 'The Gemini interaction ID is missing.', 'ai-admin-assistant' ) ) );
		}

		$input = array();

		foreach ( $tool_results as $tool_result ) {
			if ( ! $tool_result instanceof AIToolResult ) {
				continue;
			}

			$input[] = array(
				'type'    => 'function_result',
				'call_id' => $tool_result->get_call_id(),
				'name'    => $tool_result->get_name(),
				'result'  => array(
					array(
						'type' => 'text',
						'text' => $tool_result->to_json(),
					),
				),
			);
		}

		if ( empty( $input ) ) {
			throw new ProviderException( esc_html( __( 'No tool results were provided.', 'ai-admin-assistant' ) ) );
		}

		$model = (string) ( $response->get_model() ?? $this->model_from( $options, self::DEFAULT_MODEL ) );

		$body = array(
			'model'                   => $model,
			'previous_interaction_id' => $interaction_id,
			'input'                   => $input,
			'store'                   => true,
		);

		return $this->send( $body, $options, $model );
	}

	/**
	 * Add shared options, send the request and parse the interaction.
	 *
	 * @param array  $body    Request body.
	 * @param array  $options Provider options.
	 * @param string $model   Model ID.
	 *
	 * @return AIResponse
	 *
	 * @throws ProviderException When the response cannot be used.
	 */
	private function send( array $body, array $options, string $model ): AIResponse {
		if ( ! empty( $options['tools'] ) ) {
			$body['tools'] = $options['tools'];
		}

		$generation_config = array();

		if ( isset( $options['temperature'] ) ) {
			$generation_config['temperature'] = (float) $options['temperature'];
		}

		if ( isset( $options['max_tokens'] ) ) {
			$generation_config['max_output_tokens'] = absint( $options['max_tokens'] );
		}

		if ( ! empty( $generation_config ) ) {
			$body['generation_config'] = $generation_config;
		}

		$data = $this->post_json( self::API_URL, array( 'x-goog-api-key' => $this->api_key ), $body );

		$interaction_id = isset( $data['id'] ) ? (string) $data['id'] : null;
		$tool_calls     = $this->extract_tool_calls( $data );
		$text           = $this->extract_text( $data );

		if ( ! empty( $tool_calls ) && empty( $interaction_id ) ) {
			throw new ProviderException( esc_html( __( 'Gemini requested a tool without returning an interaction ID.', 'ai-admin-assistant' ) ) );
		}

		if ( '' === $text && empty( $tool_calls ) ) {
			throw new ProviderException( esc_html( __( 'Gemini returned an empty response.', 'ai-admin-assistant' ) ) );
		}

		return new AIResponse(
			content: $text,
			provider: $this->get_id(),
			model: $data['model'] ?? $model,
			raw_response: $data,
			tool_calls: $tool_calls,
			interaction_id: $interaction_id
		);
	}

	/**
	 * Collect text from model_output steps.
	 *
	 * @param array $data Interaction.
	 *
	 * @return string
	 */
	private function extract_text( array $data ): string {
		$text = '';

		foreach ( $data['steps'] ?? array() as $step ) {
			if ( 'model_output' !== ( $step['type'] ?? '' ) ) {
				continue;
			}

			foreach ( $step['content'] ?? array() as $content ) {
				if ( 'text' === ( $content['type'] ?? '' ) && isset( $content['text'] ) ) {
					$text .= $content['text'];
				}
			}
		}

		return $text;
	}

	/**
	 * Collect function_call steps.
	 *
	 * @param array $data Interaction.
	 *
	 * @return AIToolCall[]
	 */
	private function extract_tool_calls( array $data ): array {
		$tool_calls = array();

		foreach ( $data['steps'] ?? array() as $step ) {
			if ( 'function_call' !== ( $step['type'] ?? '' ) ) {
				continue;
			}

			$tool_calls[] = new AIToolCall(
				(string) ( $step['id'] ?? '' ),
				(string) ( $step['name'] ?? '' ),
				$this->decode_arguments( $step['arguments'] ?? array() )
			);
		}

		return $tool_calls;
	}
}
