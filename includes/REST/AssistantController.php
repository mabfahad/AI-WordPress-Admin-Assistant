<?php
/**
 * REST controller for the chat endpoint.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\REST;

use AIAdminAssistant\AI\AIOrchestrator;
use AIAdminAssistant\AI\ProviderException;
use AIAdminAssistant\Data\ConversationStore;
use AIAdminAssistant\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * POST /ai-assistant/v1/chat
 *
 * Body: { "message": string, "history": [ { "role": "user"|"assistant", "content": string } ],
 *         "conversation_id": int }
 *
 * The exchange is saved to the user's conversation (a new one when
 * conversation_id is 0 or not theirs) and its ID is returned.
 *
 * With "stream": true the reply is newline-delimited JSON instead: a
 * { "type": "tool", "name": ... } line as each tool starts, then one
 * { "type": "done", ...reply } or { "type": "error", "message", "status" } line.
 */
class AssistantController {

	public const NAMESPACE = 'ai-assistant/v1';

	/**
	 * Longest accepted message, in characters.
	 */
	public const MAX_MESSAGE_LENGTH = 4000;

	/**
	 * Rate limiter.
	 *
	 * @var RateLimiter
	 */
	private RateLimiter $rate_limiter;

	/**
	 * Conversation store, or null to save nothing.
	 *
	 * @var ConversationStore|null
	 */
	private ?ConversationStore $conversations;

	/**
	 * Constructor.
	 *
	 * @param \Closure               $orchestrator_factory Returns an AIOrchestrator. Built per request
	 *                                                    so the provider is only created when used.
	 * @param RateLimiter|null       $rate_limiter         Per-user request limit.
	 * @param ConversationStore|null $conversations        Where exchanges are saved; null saves nothing.
	 */
	public function __construct( private readonly \Closure $orchestrator_factory, ?RateLimiter $rate_limiter = null, ?ConversationStore $conversations = null ) {
		$this->rate_limiter  = $rate_limiter ?? new RateLimiter();
		$this->conversations = $conversations;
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
					'message'         => array(
						'description'       => __( 'The user message.', 'ai-admin-assistant' ),
						'type'              => 'string',
						'required'          => true,
						'minLength'         => 1,
						'maxLength'         => self::MAX_MESSAGE_LENGTH,
						'sanitize_callback' => 'sanitize_textarea_field',
						'validate_callback' => array( $this, 'validate_message' ),
					),
					'screen'          => array(
						'description'       => __( 'Title and address of the admin screen the user asked from.', 'ai-admin-assistant' ),
						'type'              => 'string',
						'default'           => '',
						'maxLength'         => 500,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'stream'          => array(
						'description' => __( 'Send progress as newline-delimited JSON while the answer is prepared.', 'ai-admin-assistant' ),
						'type'        => 'boolean',
						'default'     => false,
					),
					'conversation_id' => array(
						'description' => __( 'Saved conversation to add this exchange to; 0 starts a new one.', 'ai-admin-assistant' ),
						'type'        => 'integer',
						'default'     => 0,
						'minimum'     => 0,
					),
					'history'         => array(
						'description' => __( 'Earlier messages in the conversation.', 'ai-admin-assistant' ),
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
			__( 'Sorry, you are not allowed to use the AI assistant.', 'ai-admin-assistant' ),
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
				__( 'Message cannot be empty.', 'ai-admin-assistant' ),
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
		$retry_after = $this->rate_limiter->hit( get_current_user_id() );

		if ( $retry_after > 0 ) {
			return new WP_Error(
				'ai_admin_assistant_rate_limited',
				sprintf(
					/* translators: %d: minutes until more questions can be sent. */
					_n(
						'You have reached the hourly limit for questions. Please try again in %d minute.',
						'You have reached the hourly limit for questions. Please try again in %d minutes.',
						(int) ceil( $retry_after / MINUTE_IN_SECONDS ),
						'ai-admin-assistant'
					),
					(int) ceil( $retry_after / MINUTE_IN_SECONDS )
				),
				array(
					'status'      => 429,
					'retry_after' => $retry_after,
				)
			);
		}

		if ( $request->get_param( 'stream' ) ) {
			$this->start_stream();
			$this->stream(
				$request,
				static function ( array $event ): void {
					echo wp_json_encode( $event ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON body, not HTML.
					flush();
				}
			);
			exit;
		}

		$result = $this->answer( $request );

		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Answer a request, sending progress events to $emit.
	 *
	 * @internal Public for tests; the chat endpoint calls it with an emitter that writes to the response.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param callable        $emit    Receives each event array.
	 *
	 * @return void
	 */
	public function stream( WP_REST_Request $request, callable $emit ): void {
		$progress = static function ( string $name ) use ( $emit ): void {
			$emit(
				array(
					'type' => 'tool',
					'name' => $name,
				)
			);
		};

		add_action( 'ai_admin_assistant_tool_started', $progress );
		$result = $this->answer( $request );
		remove_action( 'ai_admin_assistant_tool_started', $progress );

		if ( is_wp_error( $result ) ) {
			$emit(
				array(
					'type'    => 'error',
					'message' => $result->get_error_message(),
					'status'  => (int) ( $result->get_error_data()['status'] ?? 500 ),
				)
			);

			return;
		}

		$emit( array( 'type' => 'done' ) + $result );
	}

	/**
	 * Send streaming headers and switch off output buffering.
	 *
	 * @return void
	 */
	private function start_stream(): void {
		// Compression and buffering would hold progress lines back until the end.
		ini_set( 'zlib.output_compression', '0' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Needed to stream; reset at the end of the request.

		while ( ob_get_level() > 0 ) {
			ob_end_flush();
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: application/x-ndjson; charset=' . get_option( 'blog_charset' ) );
		header( 'X-Accel-Buffering: no' );
	}

	/**
	 * Ask the assistant and save the exchange.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return array|WP_Error Reply data.
	 *
	 * @throws ProviderException Caught here and returned as a 502 error.
	 */
	private function answer( WP_REST_Request $request ) {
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
				throw new ProviderException( esc_html( __( 'The assistant is not available.', 'ai-admin-assistant' ) ) );
			}

			$message = (string) $request->get_param( 'message' );
			$reply   = $orchestrator->respond( $message, $history, (string) $request->get_param( 'screen' ) );
			$data    = array_merge( array( 'success' => true ), $reply->to_array() );

			$data['conversation_id'] = $this->save( (int) $request->get_param( 'conversation_id' ), $message, $data );

			return $data;
		} catch ( ProviderException $exception ) {
			return new WP_Error(
				'ai_admin_assistant_provider_error',
				// Messages are escaped when thrown; the client shows them as text.
				wp_specialchars_decode( $exception->getMessage(), ENT_QUOTES ),
				array( 'status' => 502 )
			);
		} catch ( \Throwable $exception ) {
			return new WP_Error(
				'ai_admin_assistant_error',
				__( 'The assistant hit an unexpected error. Please try again.', 'ai-admin-assistant' ),
				array( 'status' => 500 )
			);
		}//end try
	}

	/**
	 * Save the exchange to the user's conversation.
	 *
	 * @param int    $conversation_id Conversation ID, or 0.
	 * @param string $message         Question.
	 * @param array  $reply           Reply data.
	 *
	 * @return int Conversation ID, or 0 when nothing was saved.
	 */
	private function save( int $conversation_id, string $message, array $reply ): int {
		/**
		 * Filters whether conversations are saved for the user.
		 *
		 * @param bool $save    Whether to save. Default true.
		 * @param int  $user_id User ID.
		 */
		if ( null === $this->conversations || ! apply_filters( 'ai_admin_assistant_save_conversations', true, get_current_user_id() ) ) {
			return 0;
		}

		$messages = array(
			array(
				'role'    => 'user',
				'content' => $message,
			),
			array(
				'role'    => 'assistant',
				'content' => (string) ( $reply['message'] ?? '' ),
				'tools'   => $reply['tool_calls'] ?? array(),
			),
		);

		$user_id = get_current_user_id();
		$id      = $conversation_id > 0 ? $this->conversations->append( $conversation_id, $user_id, $messages ) : 0;

		// A missing or foreign ID starts a new conversation rather than failing the reply.
		return $id > 0 ? $id : $this->conversations->append( 0, $user_id, $messages );
	}
}
