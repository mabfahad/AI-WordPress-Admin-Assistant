<?php
/**
 * REST controller for testing a provider connection.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\REST;

use AIAdminAssistant\AI\AbstractProvider;
use AIAdminAssistant\AI\AIProviderFactory;
use AIAdminAssistant\AI\ProviderException;
use AIAdminAssistant\Settings\Settings;
use AIAdminAssistant\Settings\SettingsPage;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * POST /ai-assistant/v1/test-connection { "provider": string, "api_key"?: string, "model"?: string }
 *   Sends one short request with the saved key and model of a provider, so an
 *   administrator can check them without leaving the settings screen. A key or
 *   model typed in the form can be tested before it is saved; neither is stored.
 *
 * GET /ai-assistant/v1/models?provider=string
 *   Lists the provider's model IDs for the model field, cached for 12 hours.
 */
class ConnectionController {

	private const MODELS_TRANSIENT = 'ai_admin_assistant_models_';

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( private readonly Settings $settings ) {
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			AssistantController::NAMESPACE,
			'/models',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'models' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => array(
					'provider' => array(
						'description' => __( 'Provider whose models to list.', 'ai-admin-assistant' ),
						'type'        => 'string',
						'required'    => true,
						'enum'        => array_keys( $this->settings->get_providers() ),
					),
				),
			)
		);

		register_rest_route(
			AssistantController::NAMESPACE,
			'/test-connection',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'test' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => array(
					'provider' => array(
						'description' => __( 'Provider to test.', 'ai-admin-assistant' ),
						'type'        => 'string',
						'required'    => true,
						'enum'        => array_keys( $this->settings->get_providers() ),
					),
					'api_key'  => array(
						'description' => __( 'Key to test instead of the saved one. It is not stored.', 'ai-admin-assistant' ),
						'type'        => 'string',
						'maxLength'   => 500,
					),
					'model'    => array(
						'description' => __( 'Model to test instead of the saved one.', 'ai-admin-assistant' ),
						'type'        => 'string',
						'maxLength'   => 200,
					),
				),
			)
		);
	}

	/**
	 * Only administrators manage providers.
	 *
	 * @return bool|WP_Error
	 */
	public function permission_check() {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to manage the AI Assistant.', 'ai-admin-assistant' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * List a provider's models.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function models( WP_REST_Request $request ) {
		$id = (string) $request->get_param( 'provider' );

		// Keyed by the key and server address too, so a new connection gets a fresh list.
		$connection = $this->settings->get_api_key( $id ) . ( 'local' === $id ? $this->settings->get_local_base_url() : '' );
		$cache      = self::MODELS_TRANSIENT . $id . '_' . substr( md5( $connection ), 0, 8 );
		$models     = get_transient( $cache );

		if ( ! is_array( $models ) ) {
			try {
				$provider = ( new AIProviderFactory( $this->settings ) )->make( $id );
				$models   = $provider instanceof AbstractProvider ? $provider->list_models() : array();
			} catch ( ProviderException $exception ) {
				return new WP_Error(
					'ai_admin_assistant_provider_error',
					wp_specialchars_decode( $exception->getMessage(), ENT_QUOTES ),
					array( 'status' => 502 )
				);
			}

			$models = array_values( array_unique( $models ) );
			natcasesort( $models );
			$models = array_values( $models );
			set_transient( $cache, $models, 12 * HOUR_IN_SECONDS );
		}

		return new WP_REST_Response( array( 'models' => $models ), 200 );
	}

	/**
	 * Send a minimal request to the provider.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function test( WP_REST_Request $request ) {
		$id    = (string) $request->get_param( 'provider' );
		$label = $this->settings->get_providers()[ $id ] ?? $id;

		// Cleaned the same way as when the form is saved, so the test uses what would be stored.
		$typed_key = trim( sanitize_text_field( (string) $request->get_param( 'api_key' ) ) );

		if ( ! $this->settings->is_provider_ready( $id ) && ( '' === $typed_key || 'local' === $id ) ) {
			return new WP_Error(
				'ai_admin_assistant_no_key',
				'local' === $id
					? __( 'No server address is saved yet. Save one first.', 'ai-admin-assistant' )
					/* translators: %s: provider name. */
					: sprintf( __( 'No %s API key is saved yet. Save one first.', 'ai-admin-assistant' ), $label ),
				array( 'status' => 400 )
			);
		}

		$factory = new AIProviderFactory( $this->settings );
		$model   = SettingsPage::sanitize_model( (string) $request->get_param( 'model' ) );
		$model   = '' !== $model ? $model : $this->settings->get_model( $id );

		try {
			$factory->make( $id, '' !== $typed_key ? $typed_key : null )->chat(
				array(
					array(
						'role'    => 'user',
						'content' => 'Reply with the single word OK.',
					),
				),
				array( 'model' => $model )
			);
		} catch ( ProviderException $exception ) {
			return new WP_Error(
				'ai_admin_assistant_provider_error',
				// Messages are escaped when thrown; the client shows them as text.
				wp_specialchars_decode( $exception->getMessage(), ENT_QUOTES ),
				array( 'status' => 502 )
			);
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => sprintf(
					'' !== $typed_key
						/* translators: 1: provider name, 2: model ID. */
						? __( 'This key works. %1$s answered with %2$s. Click Save Changes to keep it.', 'ai-admin-assistant' )
						/* translators: 1: provider name, 2: model ID. */
						: __( 'Connected. %1$s answered with %2$s.', 'ai-admin-assistant' ),
					$label,
					$model
				),
			),
			200
		);
	}
}
