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
					printf(
						/* translators: 1: provider name, 2: model name. */
						esc_html__( 'Ask questions about your site. Using %1$s (%2$s). The assistant can read site data but cannot change anything.', 'ai-admin-assistant' ),
						esc_html( $providers[ $provider ] ?? $provider ),
						esc_html( $this->settings->get_model( $provider ) )
					);
					?>
				</p>
			</div>

			<?php if ( ! $configured ) : ?>
				<div class="notice notice-warning inline">
					<p>
						<?php
						if ( current_user_can( 'manage_options' ) ) {
							printf(
								wp_kses(
									/* translators: 1: provider name, 2: settings page URL. */
									__( 'Add your %1$s API key on the <a href="%2$s">settings page</a> to start chatting.', 'ai-admin-assistant' ),
									array( 'a' => array( 'href' => array() ) )
								),
								esc_html( $providers[ $provider ] ?? $provider ),
								esc_url( admin_url( 'admin.php?page=' . Plugin::SETTINGS_SLUG ) )
							);
						} else {
							esc_html_e( 'The AI assistant has not been set up yet. Ask an administrator to add an API key.', 'ai-admin-assistant' );
						}
						?>
					</p>
					<?php if ( null !== $this->openrouter && current_user_can( 'manage_options' ) ) : ?>
						<p>
							<a class="button button-primary aiaa-connect" href="<?php echo esc_url( $this->openrouter->connect_url() ); ?>">
								<?php echo OpenRouterConnect::icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup. ?>
								<?php esc_html_e( 'Connect with OpenRouter', 'ai-admin-assistant' ); ?>
							</a>
							<span class="description"><?php esc_html_e( 'One click, no key to copy.', 'ai-admin-assistant' ); ?></span>
						</p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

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
							<ul>
								<li><?php esc_html_e( 'Which plugins have updates available?', 'ai-admin-assistant' ); ?></li>
								<li><?php esc_html_e( 'How many draft posts do I have, and what are the newest ones?', 'ai-admin-assistant' ); ?></li>
								<li><?php esc_html_e( 'Are there comments waiting for moderation?', 'ai-admin-assistant' ); ?></li>
								<?php if ( class_exists( 'WooCommerce' ) ) : ?>
									<li><?php esc_html_e( 'How much revenue did the store make in the last 7 days?', 'ai-admin-assistant' ); ?></li>
								<?php endif; ?>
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
						<button type="button" id="ai-admin-assistant-clear" class="button">
							<?php esc_html_e( 'New conversation', 'ai-admin-assistant' ); ?>
						</button>
					</div>
				</form>
			</div>
		</div>
		<?php
	}
}
