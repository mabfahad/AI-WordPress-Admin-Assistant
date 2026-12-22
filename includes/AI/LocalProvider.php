<?php
/**
 * Local model provider.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Talks to a self-hosted, OpenAI-compatible server such as Ollama
 * (http://localhost:11434/v1) or LM Studio (http://localhost:1234/v1).
 *
 * The API key is optional: most local servers do not check one.
 */
class LocalProvider extends ChatCompletionsProvider {

	public const DEFAULT_MODEL = 'qwen3';

	/**
	 * Local models on modest hardware can take minutes to answer.
	 */
	protected const TIMEOUT = 300;

	/**
	 * Local servers often have small context windows; keep replies short.
	 */
	protected const MAX_TOKENS = 4000;

	/**
	 * Constructor.
	 *
	 * @param string $base_url Server address ending in /v1.
	 * @param string $api_key  Optional API key.
	 */
	public function __construct( private readonly string $base_url, string $api_key = '' ) {
		parent::__construct( $api_key );
	}

	/**
	 * Models installed on the server.
	 *
	 * @return string[]
	 */
	public function list_models(): array {
		$this->ensure_ready();

		$data = $this->get_json( $this->url( 'models' ), $this->request_headers() );

		return array_values( array_filter( array_column( (array) ( $data['data'] ?? array() ), 'id' ), 'is_string' ) );
	}

	/**
	 * Get provider identifier.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'local';
	}

	/**
	 * Get provider name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return __( 'Local model server', 'ai-admin-assistant' );
	}

	/**
	 * Chat completions endpoint.
	 *
	 * @return string
	 */
	protected function completions_url(): string {
		return $this->url( 'chat/completions' );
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
	 * Send the key only when one is set.
	 *
	 * @return array
	 */
	protected function request_headers(): array {
		return '' === trim( $this->api_key ) ? array() : parent::request_headers();
	}

	/**
	 * A server address is needed; a key is not.
	 *
	 * @return void
	 *
	 * @throws ProviderException When no address is set.
	 */
	protected function ensure_ready(): void {
		if ( '' === trim( $this->base_url ) ) {
			throw new ProviderException( esc_html( __( 'The local model server address is not configured. Add it on the AI Assistant settings page.', 'ai-admin-assistant' ) ) );
		}
	}

	/**
	 * Build an endpoint URL from the base address.
	 *
	 * @param string $path Path below the base address.
	 *
	 * @return string
	 */
	private function url( string $path ): string {
		return untrailingslashit( $this->base_url ) . '/' . $path;
	}
}
