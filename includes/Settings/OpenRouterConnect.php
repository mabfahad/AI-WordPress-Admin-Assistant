<?php
/**
 * "Connect with OpenRouter" OAuth flow.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Connects the site to OpenRouter with OAuth PKCE, so an administrator can
 * authorize the plugin in the browser instead of pasting an API key.
 *
 * 1. Connect: a PKCE verifier and a random state are stored for the current
 *    user (10 minutes) and the browser is sent to openrouter.ai/auth with the
 *    S256 challenge, the state and a nonce-protected callback URL.
 * 2. Callback: after the user authorizes, OpenRouter redirects back with a
 *    one-time code. The state is checked, the verifier is used once, and the
 *    code is exchanged for a user-controlled API key, stored server-side.
 * 3. Disconnect removes the stored key. The key itself is revoked from the
 *    user's OpenRouter account.
 */
class OpenRouterConnect {

	public const CONNECT_ACTION    = 'ai_admin_assistant_openrouter_connect';
	public const CALLBACK_ACTION   = 'ai_admin_assistant_openrouter_callback';
	public const DISCONNECT_ACTION = 'ai_admin_assistant_openrouter_disconnect';

	/**
	 * Query argument that carries the result back to the settings page.
	 */
	public const RESULT_ARG = 'ai_admin_assistant_openrouter';

	/**
	 * Value of the return_to argument that sends the user back to the chat.
	 */
	public const RETURN_TO_CHAT = 'chat';

	public const KEY_INFO_TRANSIENT = 'ai_admin_assistant_openrouter_key_info';

	/**
	 * Models behind the "Use Claude / ChatGPT / Gemini" buttons. Each one
	 * supports tools, which the assistant needs to look up site data.
	 */
	public const MODELS = array(
		'claude'  => array(
			'label' => 'Claude',
			'model' => 'anthropic/claude-sonnet-5.6',
		),
		'chatgpt' => array(
			'label' => 'ChatGPT',
			'model' => 'openai/gpt-6.2-sol',
		),
		'gemini'  => array(
			'label' => 'Gemini',
			'model' => 'google/gemini-4-hydrogen',
		),
	);

	private const AUTH_URL          = 'https://openrouter.ai/auth';
	private const KEYS_URL          = 'https://openrouter.ai/api/v1/auth/keys';
	private const KEY_INFO_URL      = 'https://openrouter.ai/api/v1/key';
	private const PKCE_TRANSIENT    = 'ai_admin_assistant_openrouter_pkce_';
	private const PKCE_LIFETIME     = 600;
	private const KEY_INFO_LIFETIME = 600;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( private readonly Settings $settings ) {
	}

	/**
	 * Hook the admin-post handlers.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::CONNECT_ACTION, array( $this, 'handle_connect' ) );
		add_action( 'admin_post_' . self::CALLBACK_ACTION, array( $this, 'handle_callback' ) );
		add_action( 'admin_post_' . self::DISCONNECT_ACTION, array( $this, 'handle_disconnect' ) );
	}

	/**
	 * URL of the Connect button.
	 *
	 * @param string $return_to Where to land after connecting: 'chat', or empty for the settings page.
	 * @param string $choice    Key of MODELS to use after connecting, or empty to keep the saved model.
	 *
	 * @return string
	 */
	public function connect_url( string $return_to = '', string $choice = '' ): string {
		$url = admin_url( 'admin-post.php?action=' . self::CONNECT_ACTION );

		if ( self::RETURN_TO_CHAT === $return_to ) {
			$url = add_query_arg( 'return_to', self::RETURN_TO_CHAT, $url );
		}

		if ( isset( self::MODELS[ $choice ] ) ) {
			$url = add_query_arg( 'model', $choice, $url );
		}

		return wp_nonce_url( $url, self::CONNECT_ACTION );
	}

	/**
	 * URL of the Disconnect button.
	 *
	 * @return string
	 */
	public function disconnect_url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISCONNECT_ACTION ), self::DISCONNECT_ACTION );
	}

	/**
	 * S256 code challenge: base64url( sha256( verifier ) ) without padding.
	 *
	 * @param string $verifier Code verifier.
	 *
	 * @return string
	 */
	public static function code_challenge( string $verifier ): string {
		return self::base64url( hash( 'sha256', $verifier, true ) );
	}

	/**
	 * Start the flow for the current user and return the OpenRouter URL.
	 *
	 * @param string $return_to Where to land after connecting ('chat' or empty).
	 * @param string $choice    Key of MODELS to use after connecting, or empty.
	 *
	 * @return string Authorization URL.
	 */
	public function begin( string $return_to = '', string $choice = '' ): string {
		$verifier = self::base64url( random_bytes( 32 ) );
		$state    = wp_generate_password( 32, false );

		set_transient(
			self::PKCE_TRANSIENT . get_current_user_id(),
			array(
				'verifier'  => $verifier,
				'state'     => $state,
				'return_to' => self::RETURN_TO_CHAT === $return_to ? self::RETURN_TO_CHAT : '',
				'choice'    => isset( self::MODELS[ $choice ] ) ? $choice : '',
			),
			self::PKCE_LIFETIME
		);

		$callback = add_query_arg(
			array(
				'action'   => self::CALLBACK_ACTION,
				'_wpnonce' => wp_create_nonce( self::CALLBACK_ACTION ),
			),
			admin_url( 'admin-post.php' )
		);

		return self::AUTH_URL . '?' . http_build_query(
			array(
				'callback_url'          => $callback,
				'code_challenge'        => self::code_challenge( $verifier ),
				'code_challenge_method' => 'S256',
				'state'                 => $state,
				/* translators: %s: site name. */
				'key_label'             => sprintf( __( 'AI Admin Assistant – %s', 'ai-admin-assistant' ), get_bloginfo( 'name' ) ),
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/**
	 * Finish the flow: check the state and exchange the code for a key.
	 *
	 * @param string $code  Authorization code from OpenRouter.
	 * @param string $state State echoed back by OpenRouter.
	 *
	 * @return string Result code: connected, denied, expired, state or exchange.
	 */
	public function complete( string $code, string $state ): string {
		$transient = self::PKCE_TRANSIENT . get_current_user_id();
		$pending   = get_transient( $transient );

		// The verifier is single-use, whatever happens next.
		delete_transient( $transient );

		if ( '' === $code ) {
			return 'denied';
		}

		if ( ! is_array( $pending ) || empty( $pending['verifier'] ) || empty( $pending['state'] ) ) {
			return 'expired';
		}

		if ( '' === $state || ! hash_equals( (string) $pending['state'], $state ) ) {
			return 'state';
		}

		$response = wp_remote_post(
			self::KEYS_URL,
			array(
				'timeout' => 30,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'code'                  => $code,
						'code_verifier'         => $pending['verifier'],
						'code_challenge_method' => 'S256',
					)
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return 'exchange';
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$key  = is_array( $data ) && isset( $data['key'] ) && is_string( $data['key'] ) ? trim( $data['key'] ) : '';

		if ( '' === $key ) {
			return 'exchange';
		}

		$values = array(
			'openrouter_api_key' => sanitize_text_field( $key ),
			'provider'           => 'openrouter',
		);
		$choice = (string) ( $pending['choice'] ?? '' );

		if ( isset( self::MODELS[ $choice ] ) ) {
			$values['openrouter_model'] = self::MODELS[ $choice ]['model'];
		}

		$this->settings->update( $values );
		delete_transient( self::KEY_INFO_TRANSIENT );

		return 'connected';
	}

	/**
	 * Use one of the MODELS with the key that is already there.
	 *
	 * @param string $choice Key of MODELS.
	 *
	 * @return bool False when the choice is unknown or OpenRouter is not connected.
	 */
	public function switch_model( string $choice ): bool {
		if ( ! isset( self::MODELS[ $choice ] ) || ! $this->settings->is_provider_ready( 'openrouter' ) ) {
			return false;
		}

		$this->settings->update(
			array(
				'provider'         => 'openrouter',
				'openrouter_model' => self::MODELS[ $choice ]['model'],
			)
		);

		return true;
	}

	/**
	 * Print the "Use Claude / ChatGPT / Gemini" buttons.
	 *
	 * @param string $return_to Where to land afterwards: 'chat', or empty for the settings page.
	 *
	 * @return void
	 */
	public function render_choices( string $return_to = '' ): void {
		$in_use = $this->settings->is_provider_ready( 'openrouter' ) && 'openrouter' === $this->settings->get_provider()
			? $this->settings->get_model( 'openrouter' )
			: '';
		?>
		<div class="aiaa-choices">
			<?php foreach ( self::MODELS as $choice => $details ) : ?>
				<?php if ( $details['model'] === $in_use ) : ?>
					<span class="aiaa-choice is-current">
						<?php
						/* translators: %s: AI model family, e.g. Claude. */
						echo esc_html( sprintf( __( '%s is in use', 'ai-admin-assistant' ), $details['label'] ) );
						?>
					</span>
				<?php else : ?>
					<a class="button aiaa-choice" href="<?php echo esc_url( $this->connect_url( $return_to, $choice ) ); ?>">
						<?php
						/* translators: %s: AI model family, e.g. Claude. */
						echo esc_html( sprintf( __( 'Use %s via OpenRouter', 'ai-admin-assistant' ), $details['label'] ) );
						?>
					</a>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
		<p class="description">
			<?php esc_html_e( 'Paid from your OpenRouter credits. A Claude, ChatGPT or Gemini subscription is not used.', 'ai-admin-assistant' ); ?>
		</p>
		<?php
	}

	/**
	 * Remove the stored key.
	 *
	 * @return void
	 */
	public function disconnect(): void {
		$this->settings->update( array( 'openrouter_api_key' => '' ) );
		delete_transient( self::KEY_INFO_TRANSIENT );
	}

	/**
	 * Usage and limit of the connected key, cached for 10 minutes.
	 *
	 * @return array|null The "data" object from GET /api/v1/key, or null.
	 */
	public function key_info(): ?array {
		$api_key = $this->settings->get_api_key( 'openrouter' );

		if ( '' === $api_key ) {
			return null;
		}

		$cached = get_transient( self::KEY_INFO_TRANSIENT );

		if ( is_array( $cached ) ) {
			return $cached['data'] ?? null;
		}

		$response = wp_remote_get(
			self::KEY_INFO_URL,
			array(
				'timeout' => 10,
				'headers' => array( 'Authorization' => 'Bearer ' . $api_key ),
			)
		);

		$data = null;

		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			$data = is_array( $body['data'] ?? null ) ? $body['data'] : null;
		}

		// Failures are cached briefly too, so the settings page never hammers the API.
		set_transient( self::KEY_INFO_TRANSIENT, array( 'data' => $data ), $data ? self::KEY_INFO_LIFETIME : MINUTE_IN_SECONDS );

		return $data;
	}

	/**
	 * Admin-post handler: send the browser to OpenRouter.
	 *
	 * @return void
	 */
	public function handle_connect(): void {
		$this->authorize( self::CONNECT_ACTION );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified in authorize(); only a fixed value is accepted.
		$return_to = isset( $_GET['return_to'] ) ? sanitize_key( wp_unslash( $_GET['return_to'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified in authorize(); matched against MODELS.
		$choice = isset( $_GET['model'] ) ? sanitize_key( wp_unslash( $_GET['model'] ) ) : '';

		if ( $this->switch_model( $choice ) ) {
			$this->redirect_with_result( 'switched', self::RETURN_TO_CHAT === $return_to ? \AIAdminAssistant\Plugin::CHAT_SLUG : \AIAdminAssistant\Plugin::SETTINGS_SLUG );
		}

		add_filter( 'allowed_redirect_hosts', array( $this, 'allow_openrouter_host' ) );
		wp_safe_redirect( $this->begin( $return_to, $choice ) );
		exit;
	}

	/**
	 * Admin-post handler: OpenRouter redirected back.
	 *
	 * @return void
	 */
	public function handle_callback(): void {
		$this->authorize( self::CALLBACK_ACTION );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified in authorize(), plus the PKCE state.
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Read before complete(), which consumes the pending request.
		$pending = get_transient( self::PKCE_TRANSIENT . get_current_user_id() );
		$result  = $this->complete( $code, $state );
		$to_chat = 'connected' === $result && is_array( $pending ) && self::RETURN_TO_CHAT === ( $pending['return_to'] ?? '' );

		$this->redirect_with_result( $result, $to_chat ? \AIAdminAssistant\Plugin::CHAT_SLUG : \AIAdminAssistant\Plugin::SETTINGS_SLUG );
	}

	/**
	 * Admin-post handler: forget the key.
	 *
	 * @return void
	 */
	public function handle_disconnect(): void {
		$this->authorize( self::DISCONNECT_ACTION );
		$this->disconnect();
		$this->redirect_with_result( 'disconnected' );
	}

	/**
	 * Allow redirecting to OpenRouter.
	 *
	 * @param string[] $hosts Allowed hosts.
	 *
	 * @return string[]
	 */
	public function allow_openrouter_host( array $hosts ): array {
		$hosts[] = 'openrouter.ai';

		return $hosts;
	}

	/**
	 * Messages for each result code.
	 *
	 * @return array<string, array{0: string, 1: string}> Code => array( notice type, message ).
	 */
	public static function result_messages(): array {
		return array(
			'connected'    => array( 'success', __( 'Connected to OpenRouter. OpenRouter is now the active provider.', 'ai-admin-assistant' ) ),
			'switched'     => array( 'success', __( 'Model changed. OpenRouter is the active provider.', 'ai-admin-assistant' ) ),
			'disconnected' => array( 'success', __( 'Disconnected from OpenRouter. To revoke the key itself, delete it in your OpenRouter account.', 'ai-admin-assistant' ) ),
			'denied'       => array( 'warning', __( 'OpenRouter did not return an authorization code. The connection was cancelled.', 'ai-admin-assistant' ) ),
			'expired'      => array( 'error', __( 'The connection request expired. Please click Connect with OpenRouter again.', 'ai-admin-assistant' ) ),
			'state'        => array( 'error', __( 'The connection could not be verified (state mismatch). Please try again.', 'ai-admin-assistant' ) ),
			'exchange'     => array( 'error', __( 'OpenRouter did not issue a key. The code may have expired; please try again.', 'ai-admin-assistant' ) ),
		);
	}

	/**
	 * Check capability and nonce for an admin-post action.
	 *
	 * @param string $action Nonce action.
	 *
	 * @return void
	 */
	private function authorize( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the AI Assistant.', 'ai-admin-assistant' ), 403 );
		}

		check_admin_referer( $action );
	}

	/**
	 * Redirect to a plugin screen with a result code.
	 *
	 * @param string $result Result code.
	 * @param string $page   Admin page slug. Defaults to the settings page.
	 *
	 * @return void
	 */
	private function redirect_with_result( string $result, string $page = \AIAdminAssistant\Plugin::SETTINGS_SLUG ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => $page,
					self::RESULT_ARG => $result,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Plug icon used on Connect buttons.
	 *
	 * @return string Static SVG markup.
	 */
	public static function icon(): string {
		return '<svg class="aiaa-connect__icon" width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M16 7V3h-2v4h-4V3H8v4H7a1 1 0 0 0-1 1v4a6 6 0 0 0 5 5.91V21h2v-3.09A6 6 0 0 0 18 12V8a1 1 0 0 0-1-1h-1zm0 5a4 4 0 0 1-8 0V9h8v3z"/></svg>';
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $bytes Raw bytes.
	 *
	 * @return string
	 */
	private static function base64url( string $bytes ): string {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE requires base64url.
	}
}
