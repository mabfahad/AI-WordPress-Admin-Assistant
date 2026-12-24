<?php
/**
 * Dashboard endpoints.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\REST;

use AIAdminAssistant\Dashboard\Brief;
use AIAdminAssistant\Dashboard\Dashboard;
use AIAdminAssistant\Plugin;
use AIAdminAssistant\Tools\ToolRegistry;
use Closure;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the AI dashboard's data, its daily brief and its hidden items.
 */
class DashboardController {

	/**
	 * Constructor.
	 *
	 * @param Closure $brief_factory Takes a Dashboard and returns a Brief.
	 */
	public function __construct( private readonly Closure $brief_factory ) {
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$refresh = array(
			'refresh' => array(
				'description' => __( 'Look everything up again.', 'ai-admin-assistant' ),
				'type'        => 'boolean',
				'default'     => false,
			),
		);

		register_rest_route(
			AssistantController::NAMESPACE,
			'/dashboard',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => $refresh,
			)
		);

		register_rest_route(
			AssistantController::NAMESPACE,
			'/dashboard/brief',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'brief' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => $refresh,
			)
		);

		register_rest_route(
			AssistantController::NAMESPACE,
			'/dashboard/hidden',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'hide' ),
					'permission_callback' => array( $this, 'permission_check' ),
					'args'                => array(
						'id' => array(
							'description' => __( 'Item to hide for a week.', 'ai-admin-assistant' ),
							'type'        => 'string',
							'required'    => true,
							'pattern'     => '^[A-Za-z0-9_-]{1,100}$',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'show_hidden' ),
					'permission_callback' => array( $this, 'permission_check' ),
				),
			)
		);
	}

	/**
	 * Only users who can open the assistant may see the dashboard.
	 *
	 * @return bool|WP_Error
	 */
	public function permission_check() {
		return current_user_can( Plugin::capability() ) ? true : new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to use the AI assistant.', 'ai-admin-assistant' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Cards and items.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response
	 */
	public function get( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( $this->dashboard()->get( (bool) $request->get_param( 'refresh' ) ) );
	}

	/**
	 * Today's brief.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function brief( WP_REST_Request $request ) {
		$result = ( $this->brief_factory )( $this->dashboard() )->get( (bool) $request->get_param( 'refresh' ) );

		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result );
	}

	/**
	 * Hide an item.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response
	 */
	public function hide( WP_REST_Request $request ): WP_REST_Response {
		$dashboard = $this->dashboard();
		$dashboard->hide( (string) $request->get_param( 'id' ) );

		return new WP_REST_Response( $dashboard->get() );
	}

	/**
	 * Show hidden items again.
	 *
	 * @return WP_REST_Response
	 */
	public function show_hidden(): WP_REST_Response {
		$dashboard = $this->dashboard();
		$dashboard->show_hidden();

		return new WP_REST_Response( $dashboard->get() );
	}

	/**
	 * Dashboard with the registered tools.
	 *
	 * @return Dashboard
	 */
	private function dashboard(): Dashboard {
		$tools = new ToolRegistry();
		$tools->register_defaults();

		return new Dashboard( $tools );
	}
}
