<?php
/**
 * REST controller for the chat endpoint.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\REST;

use AIWordPressAssistant\AI\AIOrchestrator;
use AIWordPressAssistant\AI\ProviderException;
use AIWordPressAssistant\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * POST /ai-assistant/v1/chat
 *
 * Body: { "message": string, "history": [ { "role": "user"|"assistant", "content": string } ] }
 */
class AssistantController {

	public const NAMESPACE = 'ai-assistant/v1';

	/**
	 * Longest accepted message, in characters.
	 */
	public const MAX_MESSAGE_LENGTH = 4000;

	/**
	 * Constructor.
	 *
	 * @param \Closure $orchestrator_factory Returns an AIOrchestrator. Built per request
	 *                                       so the provider is only created when used.
	 */
	public function __construct( private readonly \Closure $orchestrator_factory ) {
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/chat',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'chat' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => array(
					'message' => array(
						'description'       => __( 'The user message.', 'ai-wordpress-admin-assistant' ),
						'type'              => 'string',
						'required'          => true,
						'minLength'         => 1,
						'maxLength'         => self::MAX_MESSAGE_LENGTH,
						'sanitize_callback' => 'sanitize_textarea_field',
						'validate_callback' => array( $this, 'validate_message' ),
					),
					'history' => array(
						'description' => __( 'Earlier messages in the conversation.', 'ai-wordpress-admin-assistant' ),
						'type'        => 'array',
						'default'     => array(),
						'maxItems'    => 50,
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'role'    => array(
									'type' => 'string',
									'enum' => array( 'user', 'assistant' ),
								),
								'content' => array(
									'type'      => 'string',
									'maxLength' => 20000,
								),
							),
						),
					),
				),
			)
		);
	}

	/**
	 * Only users who can open the assistant may chat.
	 *
	 * @return bool|WP_Error
	 */
	public function permission_check() {
		if ( current_user_can( Plugin::capability() ) ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to use the AI assistant.', 'ai-wordpress-admin-assistant' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Reject messages that are only whitespace.
	 *
	 * @param mixed           $value   Value.
	 * @param WP_REST_Request $request Request.
	 * @param string          $param   Parameter name.
	 *
	 * @return true|WP_Error
	 */
	public function validate_message( $value, $request, $param ) {
		$valid = rest_validate_request_arg( $value, $request, $param );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		if ( '' === trim( (string) $value ) ) {
			return new WP_Error(
				'rest_invalid_param',
				__( 'Message cannot be empty.', 'ai-wordpress-admin-assistant' ),
				array( 'status' => 400 )
			);
		}

		return true;
	}

	/**
	 * Handle a chat message.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 *
	 * @throws ProviderException Caught here and returned as a 502 error.
	 */
	public function chat( WP_REST_Request $request ) {
		$history = array();

		foreach ( (array) $request->get_param( 'history' ) as $entry ) {
			$history[] = array(
				'role'    => $entry['role'] ?? '',
				'content' => sanitize_textarea_field( (string) ( $entry['content'] ?? '' ) ),
			);
		}

		try {
			$orchestrator = ( $this->orchestrator_factory )();

			if ( ! $orchestrator instanceof AIOrchestrator ) {
				throw new ProviderException( esc_html( __( 'The assistant is not available.', 'ai-wordpress-admin-assistant' ) ) );
			}

			$reply = $orchestrator->respond( (string) $request->get_param( 'message' ), $history );

			return new WP_REST_Response( array_merge( array( 'success' => true ), $reply->to_array() ), 200 );
		} catch ( ProviderException $exception ) {
			return new WP_Error(
				'ai_wp_assistant_provider_error',
				// Messages are escaped when thrown; the client shows them as text.
				wp_specialchars_decode( $exception->getMessage(), ENT_QUOTES ),
				array( 'status' => 502 )
			);
		} catch ( \Throwable $exception ) {
			return new WP_Error(
				'ai_wp_assistant_error',
				__( 'The assistant hit an unexpected error. Please try again.', 'ai-wordpress-admin-assistant' ),
				array( 'status' => 500 )
			);
		}//end try
	}
}
