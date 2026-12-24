<?php
/**
 * AI dashboard screen and widget.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Admin;

use AIAdminAssistant\Plugin;
use AIAdminAssistant\REST\AssistantController;
use AIAdminAssistant\Settings\Settings;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the dashboard's frame; dashboard.js fills it from the REST API, so
 * slow lookups never hold up the page.
 */
class DashboardPage {

	public const WIDGET_ID = 'ai_admin_assistant_attention';

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( private readonly Settings $settings ) {
	}

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'add_widget' ) );
		add_filter( 'login_redirect', array( $this, 'login_redirect' ), 20, 3 );
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'ai-admin-assistant' ) );
		}

		$configured = $this->settings->is_configured();
		?>
		<div class="wrap aiaa-dashboard" data-aiaa-dashboard>
			<div class="aiaa-dashboard__header">
				<h1><?php esc_html_e( 'AI Dashboard', 'ai-admin-assistant' ); ?></h1>
				<span class="aiaa-dashboard__updated" data-aiaa-updated role="status"><?php esc_html_e( 'Checking your site…', 'ai-admin-assistant' ); ?></span>
				<button type="button" class="button" data-aiaa-refresh disabled><?php esc_html_e( 'Refresh', 'ai-admin-assistant' ); ?></button>
			</div>

			<section class="aiaa-dashboard__box" aria-label="<?php esc_attr_e( 'Brief and questions', 'ai-admin-assistant' ); ?>">
				<?php if ( $configured ) : ?>
					<?php if ( $this->settings->has_daily_brief() ) : ?>
						<div class="aiaa-dashboard__brief-header">
							<h2><?php esc_html_e( 'Today\'s brief', 'ai-admin-assistant' ); ?></h2>
							<button type="button" class="button-link" data-aiaa-rewrite disabled><?php esc_html_e( 'Write again', 'ai-admin-assistant' ); ?></button>
						</div>
						<p class="aiaa-dashboard__brief" data-aiaa-brief aria-live="polite"><?php esc_html_e( 'Writing today\'s brief…', 'ai-admin-assistant' ); ?></p>
					<?php endif; ?>
					<form class="aiaa-dashboard__ask" data-aiaa-ask>
						<label for="aiaa-ask" class="screen-reader-text"><?php esc_html_e( 'Question', 'ai-admin-assistant' ); ?></label>
						<input
							id="aiaa-ask"
							type="text"
							maxlength="<?php echo esc_attr( (string) AssistantController::MAX_MESSAGE_LENGTH ); ?>"
							placeholder="<?php esc_attr_e( 'Ask anything about your site…', 'ai-admin-assistant' ); ?>"
							autocomplete="off"
						/>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Ask', 'ai-admin-assistant' ); ?></button>
					</form>
				<?php else : ?>
					<h2><?php esc_html_e( 'Ask questions and get explanations', 'ai-admin-assistant' ); ?></h2>
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
						<p><?php esc_html_e( 'The figures below work without AI. Connect an AI provider to get a daily brief, ask questions and have problems explained.', 'ai-admin-assistant' ); ?></p>
						<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Plugin::CHAT_SLUG ) ); ?>"><?php esc_html_e( 'Connect an AI provider', 'ai-admin-assistant' ); ?></a></p>
					<?php else : ?>
						<p><?php esc_html_e( 'The figures below work without AI. Ask an administrator to connect an AI provider to ask questions and have problems explained.', 'ai-admin-assistant' ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
			</section>

			<section aria-label="<?php esc_attr_e( 'Figures', 'ai-admin-assistant' ); ?>">
				<ul class="aiaa-dashboard__cards" data-aiaa-cards></ul>
			</section>

			<section class="aiaa-dashboard__box" aria-labelledby="aiaa-attention-title">
				<h2 id="aiaa-attention-title"><?php esc_html_e( 'Needs attention', 'ai-admin-assistant' ); ?></h2>
				<?php $this->render_list(); ?>
			</section>
		</div>
		<?php
	}

	/**
	 * Add the widget to the WordPress Dashboard.
	 *
	 * @return void
	 */
	public function add_widget(): void {
		if ( current_user_can( Plugin::capability() ) ) {
			wp_add_dashboard_widget( self::WIDGET_ID, esc_html__( 'Needs attention', 'ai-admin-assistant' ), array( $this, 'render_widget' ) );
		}
	}

	/**
	 * Render the widget.
	 *
	 * @return void
	 */
	public function render_widget(): void {
		?>
		<div class="aiaa-dashboard aiaa-dashboard--widget" data-aiaa-dashboard data-aiaa-limit="5">
			<?php $this->render_list(); ?>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Plugin::MENU_SLUG ) ); ?>"><?php esc_html_e( 'Open the AI dashboard', 'ai-admin-assistant' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Render the empty attention list.
	 *
	 * @return void
	 */
	private function render_list(): void {
		?>
		<p class="aiaa-dashboard__message" data-aiaa-message><?php esc_html_e( 'Checking your site…', 'ai-admin-assistant' ); ?></p>
		<ul class="aiaa-dashboard__items" data-aiaa-items></ul>
		<button type="button" class="button-link" data-aiaa-show-hidden hidden></button>
		<?php
	}

	/**
	 * Enqueue the dashboard's script and style.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		wp_enqueue_style( 'ai-admin-assistant-dashboard', AI_ADMIN_ASSISTANT_URL . 'assets/css/dashboard.css', array(), AI_ADMIN_ASSISTANT_VERSION );
		wp_enqueue_script(
			'ai-admin-assistant-dashboard',
			AI_ADMIN_ASSISTANT_URL . 'assets/js/dashboard.js',
			array( 'wp-api-fetch' ),
			AI_ADMIN_ASSISTANT_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'ai-admin-assistant-dashboard',
			'AIAdminAssistantDashboard',
			array(
				'path'       => '/' . AssistantController::NAMESPACE . '/dashboard',
				'configured' => $this->settings->is_configured(),
				'i18n'       => array(
					'critical'     => __( 'Critical', 'ai-admin-assistant' ),
					'warning'      => __( 'Warning', 'ai-admin-assistant' ),
					'info'         => __( 'Info', 'ai-admin-assistant' ),
					'explain'      => __( 'Explain', 'ai-admin-assistant' ),
					/* translators: %s: title of a problem. */
					'explainLabel' => __( 'Explain: %s', 'ai-admin-assistant' ),
					'open'         => __( 'Open', 'ai-admin-assistant' ),
					/* translators: %s: title of a problem. */
					'openLabel'    => __( 'Open the screen for: %s', 'ai-admin-assistant' ),
					'hide'         => __( 'Hide for a week', 'ai-admin-assistant' ),
					/* translators: %s: title of a problem. */
					'hideLabel'    => __( 'Hide for a week: %s', 'ai-admin-assistant' ),
					/* translators: %s: date and time. */
					'lastSeen'     => __( 'last seen %s', 'ai-admin-assistant' ),
					/* translators: %s: time. */
					'updated'      => __( 'Updated %s', 'ai-admin-assistant' ),
					/* translators: %s: number of hidden items. */
					'showHidden'   => __( 'Show hidden (%s)', 'ai-admin-assistant' ),
					/* translators: %s: number of further items. */
					'more'         => __( 'And %s more.', 'ai-admin-assistant' ),
					'checking'     => __( 'Checking your site…', 'ai-admin-assistant' ),
					'reading'      => __( 'Still reading older log entries. More errors may appear.', 'ai-admin-assistant' ),
					'allGood'      => __( 'Nothing needs attention right now.', 'ai-admin-assistant' ),
					'error'        => __( 'The dashboard could not be loaded. Please try again.', 'ai-admin-assistant' ),
					'writing'      => __( 'Writing today\'s brief…', 'ai-admin-assistant' ),
				),
			)
		);
	}

	/**
	 * Send administrators to the AI dashboard after login when that is turned
	 * on and they were not on their way to another screen.
	 *
	 * @param string $redirect_to Where WordPress will go.
	 * @param string $requested   Where the login form was asked to go.
	 * @param mixed  $user        User, or an error.
	 *
	 * @return string
	 */
	public function login_redirect( $redirect_to, $requested, $user ) {
		if ( ! $user instanceof WP_User || ! $this->settings->is_admin_home() || ! user_can( $user, 'manage_options' ) ) {
			return $redirect_to;
		}

		$is_default = '' === (string) $requested || untrailingslashit( (string) $requested ) === untrailingslashit( admin_url() );

		return $is_default ? admin_url( 'admin.php?page=' . Plugin::MENU_SLUG ) : $redirect_to;
	}
}
