<?php
/**
 * Provider factory.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\AI;

use AIAdminAssistant\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the provider selected in the settings.
 */
class AIProviderFactory {

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( private readonly Settings $settings ) {
	}

	/**
	 * Create an AI provider.
	 *
	 * @param string|null $id      Provider ID. Defaults to the selected provider.
	 * @param string|null $api_key Key to use instead of the saved one, e.g. to test it before saving.
	 *
	 * @return AIProviderInterface
	 *
	 * @throws ProviderException When a filtered provider is invalid.
	 */
	public function make( ?string $id = null, ?string $api_key = null ): AIProviderInterface {
		$id      = $id ?? $this->settings->get_provider();
		$api_key = $api_key ?? $this->settings->get_api_key( $id );

		$provider = match ( $id ) {
			'anthropic'  => new AnthropicProvider( $api_key ),
			'gemini'     => new GeminiProvider( $api_key ),
			'openrouter' => new OpenRouterProvider( $api_key ),
			'local'      => new LocalProvider( $this->settings->get_local_base_url(), $api_key ),
			default      => new OpenAIProvider( $api_key ),
		};

		/**
		 * Filters the AI provider instance, e.g. to add a custom provider.
		 *
		 * @param AIProviderInterface $provider Provider.
		 * @param string              $id       Selected provider ID.
		 * @param string              $api_key  API key for that provider.
		 */
		$provider = apply_filters( 'ai_admin_assistant_provider', $provider, $id, $api_key );

		if ( ! $provider instanceof AIProviderInterface ) {
			throw new ProviderException( esc_html( __( 'The AI provider is not valid.', 'ai-admin-assistant' ) ) );
		}

		return $provider;
	}

	/**
	 * Provider options taken from the settings.
	 *
	 * @param string|null $id Provider ID. Defaults to the selected provider.
	 *
	 * @return array
	 */
	public function options( ?string $id = null ): array {
		$options = array(
			'model' => $this->settings->get_model( $id ?? $this->settings->get_provider() ),
		);

		$temperature = $this->settings->get_temperature();

		if ( null !== $temperature ) {
			$options['temperature'] = $temperature;
		}

		return $options;
	}
}
