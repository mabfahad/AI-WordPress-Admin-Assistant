<?php
/**
 * Plugin settings store.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Settings;

use AIAdminAssistant\AI\AnthropicProvider;
use AIAdminAssistant\AI\GeminiProvider;
use AIAdminAssistant\AI\LocalProvider;
use AIAdminAssistant\AI\OpenAIProvider;
use AIAdminAssistant\AI\OpenRouterProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the plugin's single settings option.
 *
 * API keys can also be defined in wp-config.php, which keeps them out of the
 * database:
 *
 *     define( 'AI_ADMIN_ASSISTANT_OPENAI_API_KEY', '...' );
 *     define( 'AI_ADMIN_ASSISTANT_ANTHROPIC_API_KEY', '...' );
 *     define( 'AI_ADMIN_ASSISTANT_GEMINI_API_KEY', '...' );
 *     define( 'AI_ADMIN_ASSISTANT_OPENROUTER_API_KEY', '...' );
 *     define( 'AI_ADMIN_ASSISTANT_LOCAL_API_KEY', '...' );
 *
 * A defined constant takes precedence over the stored value.
 */
class Settings {

	public const OPTION_NAME = 'ai_admin_assistant_settings';

	/**
	 * Provider used until an administrator picks one. OpenRouter connects in
	 * one click, so it is the easiest way to start.
	 */
	public const DEFAULT_PROVIDER = 'openrouter';

	/**
	 * Get the default settings.
	 *
	 * Temperature is empty by default, meaning the provider's own default is
	 * used; some current models reject a custom temperature.
	 *
	 * @return array
	 */
	public static function defaults(): array {
		return array(
			'provider'           => self::DEFAULT_PROVIDER,
			'openai_api_key'     => '',
			'openai_model'       => OpenAIProvider::DEFAULT_MODEL,
			'anthropic_api_key'  => '',
			'anthropic_model'    => AnthropicProvider::DEFAULT_MODEL,
			'gemini_api_key'     => '',
			'gemini_model'       => GeminiProvider::DEFAULT_MODEL,
			'openrouter_api_key' => '',
			'openrouter_model'   => OpenRouterProvider::DEFAULT_MODEL,
			'local_base_url'     => '',
			'local_api_key'      => '',
			'local_model'        => LocalProvider::DEFAULT_MODEL,
			'temperature'        => '',
			'roles'              => array(),
			'retention_days'     => 90,
			'report_recipients'  => '',
			'report_user'        => 0,
			'daily_brief'        => true,
			'admin_home'         => false,
		);
	}

	/**
	 * Get all settings merged over the defaults.
	 *
	 * @return array
	 */
	public function all(): array {
		$settings = get_option( self::OPTION_NAME, array() );

		return wp_parse_args( is_array( $settings ) ? $settings : array(), self::defaults() );
	}

	/**
	 * Get a setting.
	 *
	 * @param string $key           Setting key.
	 * @param mixed  $default_value Value when the key is unknown.
	 *
	 * @return mixed
	 */
	public function get( string $key, mixed $default_value = null ): mixed {
		return $this->all()[ $key ] ?? $default_value;
	}

	/**
	 * Merge values into the stored settings.
	 *
	 * @param array $settings Settings to change.
	 *
	 * @return bool
	 */
	public function update( array $settings ): bool {
		return update_option( self::OPTION_NAME, array_merge( $this->all(), $settings ) );
	}

	/**
	 * Get the available providers.
	 *
	 * @return array<string, string> Provider ID => label.
	 */
	public function get_providers(): array {
		return array(
			'openai'     => 'OpenAI',
			'anthropic'  => 'Anthropic (Claude)',
			'gemini'     => 'Google Gemini',
			'openrouter' => 'OpenRouter',
			'local'      => __( 'Local model (Ollama, LM Studio)', 'ai-admin-assistant' ),
		);
	}

	/**
	 * Get the selected provider ID.
	 *
	 * @return string
	 */
	public function get_provider(): string {
		$provider = (string) $this->get( 'provider', self::DEFAULT_PROVIDER );

		return array_key_exists( $provider, $this->get_providers() ) ? $provider : self::DEFAULT_PROVIDER;
	}

	/**
	 * Get the API key for a provider, preferring a wp-config.php constant.
	 *
	 * @param string $provider Provider ID.
	 *
	 * @return string
	 */
	public function get_api_key( string $provider ): string {
		$constant = self::api_key_constant( $provider );

		if ( defined( $constant ) && is_string( constant( $constant ) ) ) {
			return trim( constant( $constant ) );
		}

		return trim( (string) $this->get( $provider . '_api_key', '' ) );
	}

	/**
	 * Whether a provider's key comes from a wp-config.php constant.
	 *
	 * @param string $provider Provider ID.
	 *
	 * @return bool
	 */
	public function is_api_key_constant( string $provider ): bool {
		return defined( self::api_key_constant( $provider ) );
	}

	/**
	 * Name of the constant that can hold a provider's key.
	 *
	 * @param string $provider Provider ID.
	 *
	 * @return string
	 */
	public static function api_key_constant( string $provider ): string {
		return 'AI_ADMIN_ASSISTANT_' . strtoupper( $provider ) . '_API_KEY';
	}

	/**
	 * Get the model for a provider.
	 *
	 * @param string $provider Provider ID.
	 *
	 * @return string
	 */
	public function get_model( string $provider ): string {
		$model = trim( (string) $this->get( $provider . '_model', '' ) );

		return '' !== $model ? $model : (string) ( self::defaults()[ $provider . '_model' ] ?? '' );
	}

	/**
	 * Get the temperature, or null to use the provider default.
	 *
	 * @return float|null
	 */
	public function get_temperature(): ?float {
		$temperature = $this->get( 'temperature', '' );

		return ( '' === $temperature || null === $temperature ) ? null : (float) $temperature;
	}

	/**
	 * Roles, besides administrators, that may use the assistant.
	 *
	 * @return string[] Role slugs.
	 */
	public function get_roles(): array {
		return array_values( array_filter( (array) $this->get( 'roles', array() ), 'is_string' ) );
	}

	/**
	 * E-mail addresses that get the weekly report. Empty means it is off.
	 *
	 * @return string[]
	 */
	public function get_report_recipients(): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', (string) $this->get( 'report_recipients', '' ) ) ) ) );
	}

	/**
	 * ID of the administrator the weekly report runs as.
	 *
	 * @return int
	 */
	public function get_report_user(): int {
		return (int) $this->get( 'report_user', 0 );
	}

	/**
	 * Whether the dashboard opens with an AI-written brief.
	 *
	 * @return bool
	 */
	public function has_daily_brief(): bool {
		return (bool) $this->get( 'daily_brief', true );
	}

	/**
	 * Whether administrators land on the AI dashboard after logging in.
	 *
	 * @return bool
	 */
	public function is_admin_home(): bool {
		return (bool) $this->get( 'admin_home', false );
	}

	/**
	 * Address of the local model server, or empty.
	 *
	 * @return string
	 */
	public function get_local_base_url(): string {
		return trim( (string) $this->get( 'local_base_url', '' ) );
	}

	/**
	 * Whether a provider has what it needs to be used: an API key, or for a
	 * local server its address.
	 *
	 * @param string $provider Provider ID.
	 *
	 * @return bool
	 */
	public function is_provider_ready( string $provider ): bool {
		return 'local' === $provider
			? '' !== $this->get_local_base_url()
			: '' !== $this->get_api_key( $provider );
	}

	/**
	 * Whether the selected provider is ready to use.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return $this->is_provider_ready( $this->get_provider() );
	}
}
