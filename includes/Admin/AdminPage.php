<?php
/**
 * Chat page.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Admin;

use AIAdminAssistant\Plugin;
use AIAdminAssistant\Settings\OpenRouterConnect;
use AIAdminAssistant\Settings\Settings;
use AIAdminAssistant\Tools\ToolRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the chat interface.
 */
class AdminPage {

	/**
	 * Constructor.
	 *
	 * @param Settings               $settings   Settings.
	 * @param OpenRouterConnect|null $openrouter OpenRouter connection flow.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly ?OpenRouterConnect $openrouter = null
	) {
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'ai-admin-assistant' ) );
		}

		$providers  = $this->settings->get_providers();
		$provider   = $this->settings->get_provider();
		$configured = $this->settings->is_configured();
		?>
		<div class="wrap ai-admin-assistant">
			<div class="ai-admin-assistant__header">
				<h1><?php esc_html_e( 'AI Assistant', 'ai-admin-assistant' ); ?></h1>
				<p>
					<?php
					if ( $configured ) {
						printf(
							/* translators: 1: provider name, 2: model name. */
							esc_html__( 'Ask questions about your site. Using %1$s (%2$s). The assistant can read site data but cannot change anything.', 'ai-admin-assistant' ),
							esc_html( $providers[ $provider ] ?? $provider ),
							esc_html( $this->settings->get_model( $provider ) )
						);
					} else {
						esc_html_e( 'Ask questions about your site. The assistant can read site data but cannot change anything.', 'ai-admin-assistant' );
					}
					?>
				</p>
			</div>

			<?php $this->render_connect_result(); ?>

			<?php if ( ! $configured ) : ?>
				<div class="notice notice-warning inline">
					<?php if ( ! current_user_can( 'manage_options' ) ) : ?>
						<p><?php esc_html_e( 'The AI assistant has not been set up yet. Ask an administrator to connect an AI provider.', 'ai-admin-assistant' ); ?></p>
					<?php elseif ( 'openrouter' === $provider && null !== $this->openrouter ) : ?>
						<p><?php esc_html_e( 'Connect an AI provider to start chatting. Pick a model, sign in at OpenRouter, click Authorize, and you are back here ready to go.', 'ai-admin-assistant' ); ?></p>
						<?php $this->openrouter->render_choices( OpenRouterConnect::RETURN_TO_CHAT ); ?>
						<p>
							<a class="aiaa-connect" href="<?php echo esc_url( $this->openrouter->connect_url( OpenRouterConnect::RETURN_TO_CHAT ) ); ?>">
								<?php echo OpenRouterConnect::icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup. ?>
								<?php esc_html_e( 'Connect with OpenRouter and choose a model later', 'ai-admin-assistant' ); ?>
							</a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Plugin::SETTINGS_SLUG ) ); ?>"><?php esc_html_e( 'Use another provider', 'ai-admin-assistant' ); ?></a>
						</p>
					<?php else : ?>
						<p>
							<?php
							printf(
								wp_kses(
									/* translators: 1: provider name, 2: settings page URL. */
									__( 'Add your %1$s API key on the <a href="%2$s">settings page</a> to start chatting.', 'ai-admin-assistant' ),
									array( 'a' => array( 'href' => array() ) )
								),
								esc_html( $providers[ $provider ] ?? $provider ),
								esc_url( admin_url( 'admin.php?page=' . Plugin::SETTINGS_SLUG ) )
							);
							?>
						</p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="ai-admin-assistant__layout">
			<?php $this->render_chat( $configured ); ?>

			<?php if ( self::saves_conversations() ) : ?>
				<nav class="ai-admin-assistant__recent" aria-labelledby="ai-admin-assistant-recent-title">
					<h2 id="ai-admin-assistant-recent-title"><?php esc_html_e( 'Recent conversations', 'ai-admin-assistant' ); ?></h2>
					<ul id="ai-admin-assistant-recent"></ul>
					<p class="ai-admin-assistant__recent-empty description"><?php esc_html_e( 'Your conversations are saved here.', 'ai-admin-assistant' ); ?></p>
				</nav>
			<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the conversation and the message form.
	 *
	 * @param bool $configured Whether a provider is set up.
	 *
	 * @return void
	 */
	private function render_chat( bool $configured ): void {
		?>
			<div class="ai-admin-assistant__chat">
				<div
					id="ai-admin-assistant-messages"
					class="ai-admin-assistant__messages"
					role="log"
					aria-live="polite"
					aria-label="<?php esc_attr_e( 'Conversation', 'ai-admin-assistant' ); ?>"
				>
					<div class="ai-admin-assistant__message ai-admin-assistant__message--assistant">
						<strong><?php esc_html_e( 'Assistant', 'ai-admin-assistant' ); ?></strong>
						<div class="ai-admin-assistant__content">
							<p><?php esc_html_e( 'Hello! Ask me about your site, for example:', 'ai-admin-assistant' ); ?></p>
							<ul class="ai-admin-assistant__suggestions">
								<?php foreach ( $this->suggestions() as $suggestion ) : ?>
									<li>
										<button type="button" class="button ai-admin-assistant__suggestion" data-prompt="<?php echo esc_attr( $suggestion ); ?>" <?php disabled( ! $configured ); ?>>
											<?php echo esc_html( $suggestion ); ?>
										</button>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					</div>
				</div>

				<form id="ai-admin-assistant-form" class="ai-admin-assistant__form">
					<label for="ai-admin-assistant-input" class="screen-reader-text">
						<?php esc_html_e( 'Message', 'ai-admin-assistant' ); ?>
					</label>
					<textarea
						id="ai-admin-assistant-input"
						name="message"
						rows="3"
						maxlength="4000"
						placeholder="<?php esc_attr_e( 'Ask something… (Enter to send, Shift+Enter for a new line)', 'ai-admin-assistant' ); ?>"
						<?php disabled( ! $configured ); ?>
					></textarea>

					<div class="ai-admin-assistant__actions">
						<button type="submit" class="button button-primary" <?php disabled( ! $configured ); ?>>
							<?php esc_html_e( 'Send', 'ai-admin-assistant' ); ?>
						</button>
						<button type="button" id="ai-admin-assistant-stop" class="button" hidden>
							<?php esc_html_e( 'Stop', 'ai-admin-assistant' ); ?>
						</button>
						<button type="button" id="ai-admin-assistant-clear" class="button">
							<?php esc_html_e( 'New conversation', 'ai-admin-assistant' ); ?>
						</button>
					</div>
				</form>
			</div>
		<?php
	}

	/**
	 * Render the slide-over panel shown on other admin screens.
	 *
	 * @return void
	 */
	public function render_panel(): void {
		$configured = $this->settings->is_configured();
		?>
		<div
			id="ai-admin-assistant-panel"
			class="ai-admin-assistant ai-admin-assistant--panel"
			role="dialog"
			aria-labelledby="ai-admin-assistant-panel-title"
			hidden
		>
			<div class="ai-admin-assistant__panel-header">
				<h2 id="ai-admin-assistant-panel-title"><?php esc_html_e( 'AI Assistant', 'ai-admin-assistant' ); ?></h2>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Plugin::CHAT_SLUG ) ); ?>">
					<?php esc_html_e( 'Full screen', 'ai-admin-assistant' ); ?>
				</a>
				<button type="button" class="ai-admin-assistant__panel-close" aria-label="<?php esc_attr_e( 'Close the assistant', 'ai-admin-assistant' ); ?>">
					<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
				</button>
			</div>

			<?php if ( $configured ) : ?>
				<?php $this->render_chat( true ); ?>
			<?php else : ?>
				<p class="ai-admin-assistant__panel-setup">
					<?php esc_html_e( 'The assistant is not set up yet.', 'ai-admin-assistant' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Plugin::CHAT_SLUG ) ); ?>"><?php esc_html_e( 'Open the assistant', 'ai-admin-assistant' ); ?></a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Whether the current user's conversations are saved.
	 *
	 * @return bool
	 */
	public static function saves_conversations(): bool {
		/** This filter is documented in includes/REST/AssistantController.php */
		return (bool) apply_filters( 'ai_admin_assistant_save_conversations', true, get_current_user_id() );
	}

	/**
	 * Example questions for the tools the current user can use.
	 *
	 * @return string[]
	 */
	public function suggestions(): array {
		$by_tool = array(
			'get_updates'              => __( 'Which plugins have updates available?', 'ai-admin-assistant' ),
			'get_comments'             => __( 'Are there comments waiting for moderation?', 'ai-admin-assistant' ),
			'get_posts'                => __( 'How many draft posts do I have, and what are the newest ones?', 'ai-admin-assistant' ),
			'get_woocommerce_stats'    => __( 'How much revenue did the store make in the last 7 days?', 'ai-admin-assistant' ),
			'get_woocommerce_products' => __( 'Which products are low on stock or sold out?', 'ai-admin-assistant' ),
			'get_site_health'          => __( 'Are there Site Health issues I should fix?', 'ai-admin-assistant' ),
			'get_error_log'            => __( 'Were there any PHP errors recently?', 'ai-admin-assistant' ),
			'get_seo_overview'         => __( 'Which posts are missing a meta description?', 'ai-admin-assistant' ),
		);

		$tools = new ToolRegistry();
		$tools->register_defaults();

		$suggestions = array();

		foreach ( $by_tool as $tool => $prompt ) {
			if ( $tools->current_user_can_use( $tool ) ) {
				$suggestions[] = $prompt;
			}
		}

		/**
		 * Filters the example questions shown on the chat screen.
		 *
		 * @param string[] $suggestions Questions; each one is sent as typed when clicked.
		 */
		$suggestions = apply_filters( 'ai_admin_assistant_suggestions', $suggestions );

		$suggestions = array_filter(
			(array) $suggestions,
			static fn( $suggestion ) => is_string( $suggestion ) && '' !== trim( $suggestion )
		);

		return array_values( $suggestions );
	}

	/**
	 * Confirm a connection made from this screen.
	 *
	 * @return void
	 */
	private function render_connect_result(): void {
		// Display only: compared with a fixed value.
		$result = isset( $_GET[ OpenRouterConnect::RESULT_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ OpenRouterConnect::RESULT_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'connected' !== $result ) {
			return;
		}

		wp_admin_notice(
			OpenRouterConnect::result_messages()['connected'][1],
			array(
				'type'               => 'success',
				'dismissible'        => true,
				'additional_classes' => array( 'inline' ),
			)
		);
	}
}
