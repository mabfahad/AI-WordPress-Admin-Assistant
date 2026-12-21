<?php
/**
 * Shared HTTP handling for AI providers.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Base class that sends JSON requests through the WordPress HTTP API and
 * turns failures into ProviderException.
 */
abstract class AbstractProvider implements AIProviderInterface {

	/**
	 * Default request timeout in seconds. Tool-using turns can be slow.
	 */
	protected const TIMEOUT = 120;

	/**
	 * Constructor.
	 *
	 * @param string $api_key API key.
	 */
	public function __construct( protected readonly string $api_key ) {
	}

	/**
	 * Throw when no API key is configured.
	 *
	 * @return void
	 *
	 * @throws ProviderException When the key is empty.
	 */
	protected function require_api_key(): void {
		if ( '' === trim( $this->api_key ) ) {
			throw new ProviderException(
				esc_html(
					sprintf(
						/* translators: %s: AI provider name. */
						__( 'The %s API key is not configured. Add it on the AI Assistant settings page.', 'ai-admin-assistant' ),
						$this->get_name()
					)
				)
			);
		}
	}

	/**
	 * POST a JSON body and return the decoded JSON response.
	 *
	 * @param string $url     Endpoint URL.
	 * @param array  $headers Request headers (Content-Type is added).
	 * @param array  $body    Request body.
	 *
	 * @return array Decoded response.
	 *
	 * @throws ProviderException On transport errors, non-2xx status or invalid JSON.
	 */
	protected function post_json( string $url, array $headers, array $body ): array {
		/**
		 * Filters the timeout, in seconds, for AI provider requests.
		 *
		 * @param int    $timeout  Timeout in seconds.
		 * @param string $provider Provider identifier.
		 */
		$timeout = (int) apply_filters( 'ai_admin_assistant_http_timeout', static::TIMEOUT, $this->get_id() );

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => $timeout,
				'headers' => array_merge( array( 'Content-Type' => 'application/json' ), $headers ),
				'body'    => wp_json_encode( $body ),
			)
		);

		return $this->decode_response( $response );
	}

	/**
	 * GET a URL and return the decoded JSON response.
	 *
	 * @param string $url     Endpoint URL.
	 * @param array  $headers Request headers.
	 *
	 * @return array Decoded response.
	 *
	 * @throws ProviderException On transport errors, non-2xx status or invalid JSON.
	 */
	protected function get_json( string $url, array $headers ): array {
		return $this->decode_response(
			wp_remote_get(
				$url,
				array(
					'timeout' => 15,
					'headers' => $headers,
				)
			)
		);
	}

	/**
	 * Model IDs the account can use, for the settings screen.
	 *
	 * Providers without a list endpoint return an empty list.
	 *
	 * @return string[]
	 *
	 * @throws ProviderException When the provider fails.
	 */
	public function list_models(): array {
		return array();
	}

	/**
	 * Turn an HTTP API response into decoded JSON.
	 *
	 * @param array|\WP_Error $response Response from wp_remote_*().
	 *
	 * @return array
	 *
	 * @throws ProviderException On transport errors, non-2xx status or invalid JSON.
	 */
	private function decode_response( $response ): array {
		if ( is_wp_error( $response ) ) {
			throw new ProviderException(
				esc_html(
					sprintf(
						/* translators: 1: AI provider name, 2: error message. */
						__( 'Could not reach %1$s: %2$s', 'ai-admin-assistant' ),
						$this->get_name(),
						$response->get_error_message()
					)
				)
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $status < 200 || $status >= 300 ) {
			$detail = is_array( $data ) ? $this->extract_error_message( $data ) : '';

			throw new ProviderException(
				esc_html(
					sprintf(
						/* translators: 1: AI provider name, 2: HTTP status code, 3: error message from the provider. */
						__( '%1$s returned HTTP %2$d. %3$s', 'ai-admin-assistant' ),
						$this->get_name(),
						$status,
						$detail
					)
				)
			);
		}

		if ( ! is_array( $data ) ) {
			throw new ProviderException(
				esc_html(
					sprintf(
						/* translators: %s: AI provider name. */
						__( '%s returned a response that is not valid JSON.', 'ai-admin-assistant' ),
						$this->get_name()
					)
				)
			);
		}

		return $data;
	}

	/**
	 * Pull a readable message out of an error response.
	 *
	 * @param array $data Decoded error response.
	 *
	 * @return string
	 */
	protected function extract_error_message( array $data ): string {
		$message = $data['error']['message'] ?? '';

		return is_string( $message ) ? sanitize_text_field( $message ) : '';
	}

	/**
	 * Read the model from options, falling back to a default.
	 *
	 * @param array  $options Provider options.
	 * @param string $fallback Default model.
	 *
	 * @return string
	 */
	protected function model_from( array $options, string $fallback ): string {
		$model = isset( $options['model'] ) && is_string( $options['model'] ) ? trim( $options['model'] ) : '';

		return '' !== $model ? $model : $fallback;
	}

	/**
	 * Decode tool arguments that may arrive as a JSON string.
	 *
	 * Malformed arguments become an empty array: they are never passed to a
	 * tool as-is.
	 *
	 * @param mixed $arguments Raw arguments.
	 *
	 * @return array
	 */
	protected function decode_arguments( mixed $arguments ): array {
		if ( is_string( $arguments ) ) {
			$arguments = '' === $arguments ? array() : json_decode( $arguments, true );
		}

		return is_array( $arguments ) ? $arguments : array();
	}
}
