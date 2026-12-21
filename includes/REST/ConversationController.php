<?php
/**
 * REST controller for saved conversations.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\REST;

use AIAdminAssistant\Data\ConversationStore;
use AIAdminAssistant\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * GET    /ai-assistant/v1/conversations       The current user's conversations.
 * GET    /ai-assistant/v1/conversations/{id}  One of them, with messages.
 * DELETE /ai-assistant/v1/conversations/{id}  Delete one of them.
 *
 * Users only ever see their own conversations, administrators included.
 */
class ConversationController {

	/**
	 * Constructor.
	 *
	 * @param ConversationStore $store Conversation store.
	 */
	public function __construct( private readonly ConversationStore $store ) {
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			AssistantController::NAMESPACE,
			'/conversations',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_items' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => array(
					'page' => array(
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
					),
				),
			)
		);

		register_rest_route(
			AssistantController::NAMESPACE,
			'/conversations/(?P<id>\d+)',
			array(
				'args' => array(
					'id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'permission_check' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'permission_check' ),
				),
			)
		);
	}

	/**
	 * Only users who can open the assistant have conversations.
	 *
	 * @return bool|WP_Error
	 */
	public function permission_check() {
		if ( current_user_can( Plugin::capability() ) ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to use the AI assistant.', 'ai-admin-assistant' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * List the current user's conversations.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response
	 */
	public function list_items( WP_REST_Request $request ): WP_REST_Response {
		$per_page = 30;
		$offset   = ( (int) $request->get_param( 'page' ) - 1 ) * $per_page;

		return new WP_REST_Response( $this->store->list_for_user( get_current_user_id(), $per_page, $offset ), 200 );
	}

	/**
	 * One conversation.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		$conversation = $this->store->get( (int) $request['id'], get_current_user_id() );

		return null === $conversation ? $this->not_found() : new WP_REST_Response( $conversation, 200 );
	}

	/**
	 * Delete one conversation.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( WP_REST_Request $request ) {
		if ( ! $this->store->delete( (int) $request['id'], get_current_user_id() ) ) {
			return $this->not_found();
		}

		return new WP_REST_Response( array( 'deleted' => true ), 200 );
	}

	/**
	 * 404 for a conversation that does not exist or is someone else's.
	 *
	 * @return WP_Error
	 */
	private function not_found(): WP_Error {
		return new WP_Error(
			'ai_admin_assistant_conversation_not_found',
			__( 'Conversation not found.', 'ai-admin-assistant' ),
			array( 'status' => 404 )
		);
	}
}
