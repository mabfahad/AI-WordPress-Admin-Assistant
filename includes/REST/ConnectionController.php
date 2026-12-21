<?php
/**
 * REST controller for testing a provider connection.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\REST;

use AIAdminAssistant\AI\AIProviderFactory;
use AIAdminAssistant\AI\ProviderException;
use AIAdminAssistant\Settings\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * POST /ai-assistant/v1/test-connection
 *
 * Body: { "provider": string }
 *
 * Sends one short request with the saved key and model of a provider, so an
 * administrator can check them without leaving the settings screen.
 */
class ConnectionController {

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
	 * Send a minimal request to the provider.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function test( WP_REST_Request $request ) {
		$id    = (string) $request->get_param( 'provider' );
		$label = $this->settings->get_providers()[ $id ] ?? $id;

		if ( '' === $this->settings->get_api_key( $id ) ) {
			return new WP_Error(
				'ai_admin_assistant_no_key',
				/* translators: %s: provider name. */
				sprintf( __( 'No %s API key is saved yet. Save one first.', 'ai-admin-assistant' ), $label ),
				array( 'status' => 400 )
			);
		}

		$factory = new AIProviderFactory( $this->settings );
		$model   = $this->settings->get_model( $id );

		try {
			$factory->make( $id )->chat(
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
					/* translators: 1: provider name, 2: model ID. */
					__( 'Connected. %1$s answered with %2$s.', 'ai-admin-assistant' ),
					$label,
					$model
				),
			),
			200
		);
	}
}
