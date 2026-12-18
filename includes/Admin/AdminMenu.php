<?php
/**
 * Admin menu and assets.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\Admin;

use AIWordPressAssistant\Plugin;
use AIWordPressAssistant\REST\AssistantController;
use AIWordPressAssistant\Settings\Settings;
use AIWordPressAssistant\Settings\SettingsPage;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the AI Assistant menu and loads the chat assets on its page.
 */
class AdminMenu {

	/**
	 * Hook suffix of the chat page.
	 *
	 * @var string
	 */
	private string $chat_hook = '';

	/**
	 * Constructor.
	 *
	 * @param Settings     $settings      Settings.
	 * @param SettingsPage $settings_page Settings page.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly SettingsPage $settings_page
	) {
	}

	/**
	 * Register the menu pages.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->chat_hook = (string) add_menu_page(
			__( 'AI Assistant', 'ai-wordpress-admin-assistant' ),
			__( 'AI Assistant', 'ai-wordpress-admin-assistant' ),
			Plugin::capability(),
			Plugin::MENU_SLUG,
			array( $this, 'render' ),
			'dashicons-format-chat',
			30
		);

		add_submenu_page(
			Plugin::MENU_SLUG,
			__( 'AI Assistant', 'ai-wordpress-admin-assistant' ),
			__( 'Assistant', 'ai-wordpress-admin-assistant' ),
			Plugin::capability(),
			Plugin::MENU_SLUG,
			array( $this, 'render' )
		);

		add_submenu_page(
			Plugin::MENU_SLUG,
			__( 'AI Assistant Settings', 'ai-wordpress-admin-assistant' ),
			__( 'Settings', 'ai-wordpress-admin-assistant' ),
			'manage_options',
			Plugin::SETTINGS_SLUG,
			array( $this->settings_page, 'render' )
		);
	}

	/**
	 * Render the chat page.
	 *
	 * @return void
	 */
	public function render(): void {
		( new AdminPage( $this->settings ) )->render();
	}

	/**
	 * Enqueue the chat assets on the chat page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 *
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( '' === $this->chat_hook || $hook_suffix !== $this->chat_hook ) {
			return;
		}

		wp_enqueue_style(
			'ai-wp-assistant-admin',
			AI_WP_ASSISTANT_URL . 'assets/css/admin.css',
			array(),
			AI_WP_ASSISTANT_VERSION
		);

		wp_enqueue_script(
			'ai-wp-assistant-admin',
			AI_WP_ASSISTANT_URL . 'assets/js/admin.js',
			array(),
			AI_WP_ASSISTANT_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_localize_script(
			'ai-wp-assistant-admin',
			'AIWPAssistant',
			array(
				'restUrl'          => esc_url_raw( rest_url( AssistantController::NAMESPACE . '/chat' ) ),
				'nonce'            => wp_create_nonce( 'wp_rest' ),
				'maxMessageLength' => AssistantController::MAX_MESSAGE_LENGTH,
				'storageKey'       => 'aiWpAssistant:' . get_current_user_id() . ':' . get_current_blog_id(),
				'i18n'             => array(
					'you'          => __( 'You', 'ai-wordpress-admin-assistant' ),
					'assistant'    => __( 'Assistant', 'ai-wordpress-admin-assistant' ),
					'thinking'     => __( 'Thinking…', 'ai-wordpress-admin-assistant' ),
					'error'        => __( 'Something went wrong. Please try again.', 'ai-wordpress-admin-assistant' ),
					'toolsUsed'    => __( 'Checked:', 'ai-wordpress-admin-assistant' ),
					'cleared'      => __( 'Conversation cleared.', 'ai-wordpress-admin-assistant' ),
					'confirmClear' => __( 'Start a new conversation? The current one will be cleared.', 'ai-wordpress-admin-assistant' ),
				),
			)
		);
	}
}
