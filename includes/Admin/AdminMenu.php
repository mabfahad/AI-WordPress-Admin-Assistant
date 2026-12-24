<?php
/**
 * Admin menu and assets.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Admin;

use AIAdminAssistant\Data\ActivityLog;
use AIAdminAssistant\Plugin;
use AIAdminAssistant\REST\AssistantController;
use AIAdminAssistant\Settings\OpenRouterConnect;
use AIAdminAssistant\Settings\Settings;
use AIAdminAssistant\Settings\SettingsPage;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the AI Assistant menu and loads the chat assets on its page.
 */
class AdminMenu {

	/**
	 * Hook suffix of the dashboard page.
	 *
	 * @var string
	 */
	private string $dashboard_hook = '';

	/**
	 * Hook suffix of the chat page.
	 *
	 * @var string
	 */
	private string $chat_hook = '';

	/**
	 * Hook suffix of the settings page.
	 *
	 * @var string
	 */
	private string $settings_hook = '';

	/**
	 * Whether the slide-over panel is printed on this screen.
	 *
	 * @var bool
	 */
	private bool $panel = false;

	/**
	 * Constructor.
	 *
	 * @param Settings               $settings      Settings.
	 * @param SettingsPage           $settings_page Settings page.
	 * @param OpenRouterConnect|null $openrouter    OpenRouter connection flow.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly SettingsPage $settings_page,
		private readonly ?OpenRouterConnect $openrouter = null
	) {
	}

	/**
	 * Register the menu pages.
	 *
	 * @return void
	 */
	public function register(): void {
		$dashboard = new DashboardPage( $this->settings );

		$this->dashboard_hook = (string) add_menu_page(
			__( 'AI Dashboard', 'ai-admin-assistant' ),
			__( 'AI Assistant', 'ai-admin-assistant' ),
			Plugin::capability(),
			Plugin::MENU_SLUG,
			array( $dashboard, 'render' ),
			'dashicons-format-chat',
			30
		);

		add_submenu_page(
			Plugin::MENU_SLUG,
			__( 'AI Dashboard', 'ai-admin-assistant' ),
			__( 'Dashboard', 'ai-admin-assistant' ),
			Plugin::capability(),
			Plugin::MENU_SLUG,
			array( $dashboard, 'render' )
		);

		$this->chat_hook = (string) add_submenu_page(
			Plugin::MENU_SLUG,
			__( 'AI Assistant', 'ai-admin-assistant' ),
			__( 'Assistant', 'ai-admin-assistant' ),
			Plugin::capability(),
			Plugin::CHAT_SLUG,
			array( $this, 'render' )
		);

		add_submenu_page(
			Plugin::MENU_SLUG,
			__( 'AI Assistant Activity', 'ai-admin-assistant' ),
			__( 'Activity', 'ai-admin-assistant' ),
			'manage_options',
			Plugin::ACTIVITY_SLUG,
			array( new ActivityPage( new ActivityLog() ), 'render' )
		);

		$this->settings_hook = (string) add_submenu_page(
			Plugin::MENU_SLUG,
			__( 'AI Assistant Settings', 'ai-admin-assistant' ),
			__( 'Settings', 'ai-admin-assistant' ),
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
		( new AdminPage( $this->settings, $this->openrouter ) )->render();
	}

	/**
	 * Enqueue assets: the chat on its page, the settings script on the
	 * settings page, and the slide-over panel on every other screen.
	 *
	 * @param string $hook_suffix Current admin page.
	 *
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( '' !== $this->settings_hook && $hook_suffix === $this->settings_hook ) {
			$this->enqueue_settings_assets();

			return;
		}

		if ( '' !== $this->chat_hook && $hook_suffix === $this->chat_hook ) {
			$this->enqueue_chat_assets();

			return;
		}

		$is_dashboard = '' !== $this->dashboard_hook && $hook_suffix === $this->dashboard_hook;

		if ( $is_dashboard || ( 'index.php' === $hook_suffix && current_user_can( Plugin::capability() ) ) ) {
			( new DashboardPage( $this->settings ) )->enqueue_assets();
		}

		// The AI dashboard's questions are answered in the panel, so it is always there.
		if ( ! $is_dashboard && ! $this->shows_panel() ) {
			return;
		}

		$this->enqueue_chat_assets();

		// The WordPress command palette (Ctrl/Cmd+K) gets an "Ask the AI assistant" command.
		$deps = wp_script_is( 'wp-commands', 'registered' ) ? array( 'wp-commands', 'wp-data' ) : array();

		wp_enqueue_script(
			'ai-admin-assistant-panel',
			AI_ADMIN_ASSISTANT_URL . 'assets/js/panel.js',
			$deps,
			AI_ADMIN_ASSISTANT_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_localize_script(
			'ai-admin-assistant-panel',
			'AIAdminAssistantPanel',
			array(
				'command' => __( 'Ask the AI assistant', 'ai-admin-assistant' ),
			)
		);

		$this->panel = true;
	}

	/**
	 * Print the slide-over panel in the admin footer.
	 *
	 * @return void
	 */
	public function render_panel(): void {
		if ( $this->panel ) {
			( new AdminPage( $this->settings, $this->openrouter ) )->render_panel();
		}
	}

	/**
	 * Add an "AI Assistant" item to the admin toolbar.
	 *
	 * @param \WP_Admin_Bar $admin_bar Toolbar.
	 *
	 * @return void
	 */
	public function add_admin_bar_item( \WP_Admin_Bar $admin_bar ): void {
		if ( ! is_admin() || ! current_user_can( Plugin::capability() ) ) {
			return;
		}

		$admin_bar->add_node(
			array(
				'id'    => 'ai-admin-assistant',
				'title' => '<span class="ab-icon dashicons-format-chat" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'AI Assistant', 'ai-admin-assistant' ) . '</span>',
				'href'  => admin_url( 'admin.php?page=' . Plugin::CHAT_SLUG ),
			)
		);
	}

	/**
	 * Whether to offer the slide-over panel on this screen.
	 *
	 * @return bool
	 */
	private function shows_panel(): bool {
		if ( ! current_user_can( Plugin::capability() ) ) {
			return false;
		}

		/**
		 * Filters whether the assistant panel is offered on this admin screen.
		 *
		 * @param bool            $show   Whether to show it. Default true.
		 * @param \WP_Screen|null $screen Current screen.
		 */
		return (bool) apply_filters( 'ai_admin_assistant_show_panel', true, get_current_screen() );
	}

	/**
	 * Enqueue the chat's style, script and settings.
	 *
	 * @return void
	 */
	private function enqueue_chat_assets(): void {
		wp_enqueue_style(
			'ai-admin-assistant-admin',
			AI_ADMIN_ASSISTANT_URL . 'assets/css/admin.css',
			array(),
			AI_ADMIN_ASSISTANT_VERSION
		);

		wp_enqueue_script(
			'ai-admin-assistant-admin',
			AI_ADMIN_ASSISTANT_URL . 'assets/js/admin.js',
			array(),
			AI_ADMIN_ASSISTANT_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_localize_script(
			'ai-admin-assistant-admin',
			'AIAdminAssistant',
			array(
				'restUrl'           => esc_url_raw( rest_url( AssistantController::NAMESPACE . '/chat' ) ),
				'nonce'             => wp_create_nonce( 'wp_rest' ),
				'maxMessageLength'  => AssistantController::MAX_MESSAGE_LENGTH,
				'conversationsUrl'  => esc_url_raw( rest_url( AssistantController::NAMESPACE . '/conversations' ) ),
				'saveConversations' => AdminPage::saves_conversations(),
				'storageKey'        => 'aiAdminAssistant:' . get_current_user_id() . ':' . get_current_blog_id(),
				'i18n'              => array(
					'you'           => __( 'You', 'ai-admin-assistant' ),
					'assistant'     => __( 'Assistant', 'ai-admin-assistant' ),
					'thinking'      => __( 'Thinking…', 'ai-admin-assistant' ),
					/* translators: %s: what the assistant is looking up, e.g. "plugins" or "site health". */
					'lookingUp'     => __( 'Looking up %s…', 'ai-admin-assistant' ),
					'error'         => __( 'Something went wrong. Please try again.', 'ai-admin-assistant' ),
					'toolsUsed'     => __( 'Checked:', 'ai-admin-assistant' ),
					'cleared'       => __( 'Conversation cleared.', 'ai-admin-assistant' ),
					'confirmClear'  => __( 'Start a new conversation? The current one will be cleared.', 'ai-admin-assistant' ),
					/* translators: %s: conversation title. */
					'deleteLabel'   => __( 'Delete conversation: %s', 'ai-admin-assistant' ),
					'confirmDelete' => __( 'Delete this conversation? This cannot be undone.', 'ai-admin-assistant' ),
					'loadError'     => __( 'The conversation could not be loaded.', 'ai-admin-assistant' ),
					'untitled'      => __( '(untitled)', 'ai-admin-assistant' ),
					'copy'          => __( 'Copy', 'ai-admin-assistant' ),
					'copied'        => __( 'Copied', 'ai-admin-assistant' ),
					'downloadCsv'   => __( 'Download CSV', 'ai-admin-assistant' ),
					'retry'         => __( 'Try again', 'ai-admin-assistant' ),
					'stopped'       => __( 'Stopped. The question was not answered.', 'ai-admin-assistant' ),
					'toolFailed'    => __( '(failed)', 'ai-admin-assistant' ),
				),
			)
		);
	}

	/**
	 * Enqueue the settings screen's assets.
	 *
	 * @return void
	 */
	private function enqueue_settings_assets(): void {
		wp_enqueue_style(
			'ai-admin-assistant-settings',
			AI_ADMIN_ASSISTANT_URL . 'assets/css/settings.css',
			array(),
			AI_ADMIN_ASSISTANT_VERSION
		);

		wp_enqueue_script(
			'ai-admin-assistant-settings',
			AI_ADMIN_ASSISTANT_URL . 'assets/js/settings.js',
			array( 'wp-api-fetch' ),
			AI_ADMIN_ASSISTANT_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_localize_script(
			'ai-admin-assistant-settings',
			'AIAdminAssistantSettings',
			array(
				'path'       => '/' . AssistantController::NAMESPACE . '/test-connection',
				'modelsPath' => '/' . AssistantController::NAMESPACE . '/models',
				'i18n'       => array(
					'testing' => __( 'Testing…', 'ai-admin-assistant' ),
					'error'   => __( 'The test failed. Please try again.', 'ai-admin-assistant' ),
				),
			)
		);
	}
}
