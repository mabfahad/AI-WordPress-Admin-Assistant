<?php
/**
 * Plugin bootstrap.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant;

use AIAdminAssistant\Admin\AdminMenu;
use AIAdminAssistant\Admin\DashboardPage;
use AIAdminAssistant\AI\AIOrchestrator;
use AIAdminAssistant\AI\AIProviderFactory;
use AIAdminAssistant\Dashboard\Brief;
use AIAdminAssistant\Dashboard\Dashboard;
use AIAdminAssistant\Data\ActivityLog;
use AIAdminAssistant\Data\ConversationStore;
use AIAdminAssistant\Data\Schema;
use AIAdminAssistant\Errors\LogReader;
use AIAdminAssistant\REST\AssistantController;
use AIAdminAssistant\REST\ConnectionController;
use AIAdminAssistant\REST\ConversationController;
use AIAdminAssistant\REST\DashboardController;
use AIAdminAssistant\Settings\Settings;
use AIAdminAssistant\Settings\OpenRouterConnect;
use AIAdminAssistant\Settings\SettingsPage;
use AIAdminAssistant\Tools\ToolRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin's services into WordPress.
 */
class Plugin {

	// The menu opens on the dashboard; the chat has its own screen.
	public const MENU_SLUG     = 'ai-admin-assistant';
	public const CHAT_SLUG     = 'ai-admin-assistant-chat';
	public const SETTINGS_SLUG = 'ai-admin-assistant-settings';
	public const ACTIVITY_SLUG = 'ai-admin-assistant-activity';

	/**
	 * Capability to use the assistant. Never stored on roles: it is granted
	 * at runtime to administrators and to the roles chosen in the settings.
	 */
	public const USE_CAPABILITY = 'use_ai_admin_assistant';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Capability needed to use the assistant.
	 *
	 * Individual tools additionally check their own capability, so a user
	 * given access only sees data they could already see in the admin.
	 *
	 * @return string
	 */
	public static function capability(): string {
		/**
		 * Filters the capability required to use the AI assistant.
		 *
		 * @param string $capability Capability. Default use_ai_admin_assistant, which
		 *                           administrators and the roles chosen in the settings have.
		 */
		return (string) apply_filters( 'ai_admin_assistant_capability', self::USE_CAPABILITY );
	}

	/**
	 * Grant the use capability to administrators and the allowed roles.
	 *
	 * @param array    $allcaps Capabilities the user has.
	 * @param string[] $caps    Capabilities being checked.
	 * @param array    $args    Arguments of the check.
	 * @param \WP_User $user    User.
	 *
	 * @return array
	 */
	public function grant_use_capability( array $allcaps, array $caps, array $args, $user ): array {
		if ( ! in_array( self::USE_CAPABILITY, $caps, true ) ) {
			return $allcaps;
		}

		$allowed = ! empty( $allcaps['manage_options'] )
			|| ( $user instanceof \WP_User && array_intersect( (array) $user->roles, $this->settings->get_roles() ) );

		if ( $allowed ) {
			$allcaps[ self::USE_CAPABILITY ] = true;
		}

		return $allcaps;
	}

	/**
	 * Hook the plugin into WordPress.
	 *
	 * @return void
	 */
	public function init(): void {
		$this->settings = new Settings();

		$openrouter    = new OpenRouterConnect( $this->settings );
		$settings_page = new SettingsPage( $this->settings, $openrouter );
		$admin_menu    = new AdminMenu( $this->settings, $settings_page, $openrouter );

		( new DashboardPage( $this->settings ) )->register();
		$openrouter->register();
		add_filter( 'user_has_cap', array( $this, 'grant_use_capability' ), 10, 4 );
		( new Privacy() )->register();
		( new Schema() )->register();
		( new ActivityLog() )->register();
		( new LogReader() )->register();
		( new ConversationStore() )->register();
		$report = new WeeklyReport( $this->settings, fn() => $this->make_orchestrator() );
		$report->register();

		add_action( 'admin_menu', array( $admin_menu, 'register' ) );
		add_action( 'admin_init', array( $settings_page, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $admin_menu, 'enqueue_assets' ) );
		add_action( 'admin_footer', array( $admin_menu, 'render_panel' ) );
		add_action( 'admin_bar_menu', array( $admin_menu, 'add_admin_bar_item' ), 80 );
		add_filter( 'plugin_action_links_' . plugin_basename( AI_ADMIN_ASSISTANT_FILE ), array( $this, 'action_links' ) );
		add_action( 'before_woocommerce_init', array( $this, 'declare_woocommerce_compatibility' ) );

		$controller = new AssistantController( fn() => $this->make_orchestrator(), null, new ConversationStore() );

		add_action( 'rest_api_init', array( $controller, 'register_routes' ) );
		add_action( 'rest_api_init', array( new ConnectionController( $this->settings ), 'register_routes' ) );
		add_action( 'rest_api_init', array( new ConversationController( new ConversationStore() ), 'register_routes' ) );

		$dashboard = new DashboardController(
			fn( Dashboard $data ) => new Brief( $this->settings, $data, fn() => $this->make_orchestrator( false ) )
		);
		add_action( 'rest_api_init', array( $dashboard, 'register_routes' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'ai-assistant', new CLI( fn() => $this->make_orchestrator(), $report ) );
		}
	}

	/**
	 * Build the orchestrator for the configured provider.
	 *
	 * @param bool $with_tools Whether the model may look up site data.
	 *
	 * @return AIOrchestrator
	 */
	public function make_orchestrator( bool $with_tools = true ): AIOrchestrator {
		$factory = new AIProviderFactory( $this->settings );
		$tools   = new ToolRegistry();

		if ( $with_tools ) {
			$tools->register_defaults();
		}

		return new AIOrchestrator( $factory->make(), $tools, $factory->options() );
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array $links Action links.
	 *
	 * @return array
	 */
	public function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . self::SETTINGS_SLUG ) ),
				esc_html__( 'Settings', 'ai-admin-assistant' )
			)
		);

		return $links;
	}

	/**
	 * Declare compatibility with WooCommerce High-Performance Order Storage
	 * and the Cart and Checkout blocks.
	 *
	 * @return void
	 */
	public function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', AI_ADMIN_ASSISTANT_FILE, true );
			// The plugin adds nothing to the cart or checkout.
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', AI_ADMIN_ASSISTANT_FILE, true );
		}
	}
}
