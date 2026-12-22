<?php
/**
 * Weekly report e-mail.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant;

use AIAdminAssistant\AI\AIOrchestrator;
use AIAdminAssistant\Settings\Settings;
use Closure;
use DateTimeImmutable;
use Throwable;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Once a week, asks the assistant for a short site report and e-mails it.
 *
 * The report runs as the administrator who turned it on, so the tools see
 * exactly what that administrator could see in the admin. It is sent only
 * while that user still has manage_options.
 */
class WeeklyReport {

	public const HOOK = 'ai_admin_assistant_weekly_report';

	public const SEND_ACTION = 'ai_admin_assistant_send_report';

	public const RESULT_ARG = 'aiaa-report';

	/**
	 * Constructor.
	 *
	 * @param Settings $settings             Settings.
	 * @param Closure  $orchestrator_factory Returns an AIOrchestrator.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly Closure $orchestrator_factory
	) {
	}

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'admin_init', array( $this, 'schedule' ) );
		add_action( 'admin_post_' . self::SEND_ACTION, array( $this, 'send_now' ) );
	}

	/**
	 * Keep the event in step with the settings: scheduled for Monday 8:00
	 * site time while there are recipients, cleared otherwise.
	 *
	 * @return void
	 */
	public function schedule(): void {
		$scheduled = wp_next_scheduled( self::HOOK );

		if ( array() === $this->settings->get_report_recipients() ) {
			if ( $scheduled ) {
				wp_clear_scheduled_hook( self::HOOK );
			}
			return;
		}

		if ( ! $scheduled ) {
			$next = new DateTimeImmutable( 'next monday 08:00', wp_timezone() );
			wp_schedule_event( $next->getTimestamp(), 'weekly', self::HOOK );
		}
	}

	/**
	 * Cron callback.
	 *
	 * @return void
	 */
	public function run(): void {
		$this->send();
	}

	/**
	 * Build the report and e-mail it.
	 *
	 * @return true|WP_Error
	 */
	public function send(): bool|WP_Error {
		$recipients = $this->settings->get_report_recipients();
		$user       = get_userdata( $this->settings->get_report_user() );

		if ( array() === $recipients ) {
			return new WP_Error( 'ai_admin_assistant_report_off', __( 'Add at least one recipient first.', 'ai-admin-assistant' ) );
		}

		if ( ! $user || ! user_can( $user, 'manage_options' ) ) {
			return new WP_Error( 'ai_admin_assistant_report_user', __( 'The administrator who turned on the report no longer exists or is no longer an administrator. Save the settings again to take it over.', 'ai-admin-assistant' ) );
		}

		if ( ! $this->settings->is_configured() ) {
			return new WP_Error( 'ai_admin_assistant_report_provider', __( 'Connect an AI provider first.', 'ai-admin-assistant' ) );
		}

		$previous_user = get_current_user_id();
		wp_set_current_user( $user->ID );

		try {
			$orchestrator = ( $this->orchestrator_factory )();
			$reply        = $orchestrator instanceof AIOrchestrator ? $orchestrator->respond( $this->prompt() ) : null;
		} catch ( Throwable $exception ) {
			$reply = new WP_Error( 'ai_admin_assistant_report_failed', wp_specialchars_decode( $exception->getMessage(), ENT_QUOTES ) );
		} finally {
			wp_set_current_user( $previous_user );
		}

		if ( is_wp_error( $reply ) ) {
			return $reply;
		}

		if ( null === $reply || '' === trim( $reply->content ) ) {
			return new WP_Error( 'ai_admin_assistant_report_failed', __( 'The assistant returned an empty report.', 'ai-admin-assistant' ) );
		}

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] Weekly site report', 'ai-admin-assistant' ), $site );
		$footer  = "\n\n---\n" . sprintf(
			/* translators: 1: site name, 2: settings screen URL. */
			__( 'Written by the AI assistant on %1$s from live site data. It can make mistakes, so check anything important. Change or stop this report: %2$s', 'ai-admin-assistant' ),
			$site,
			admin_url( 'admin.php?page=' . Plugin::SETTINGS_SLUG )
		);

		if ( ! wp_mail( $recipients, $subject, $reply->content . $footer ) ) {
			return new WP_Error( 'ai_admin_assistant_report_mail', __( 'The report was written but WordPress could not send the e-mail. Check the site\'s mail setup.', 'ai-admin-assistant' ) );
		}

		return true;
	}

	/**
	 * "Send now" button on the settings screen.
	 *
	 * @return void
	 */
	public function send_now(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'ai-admin-assistant' ), 403 );
		}

		check_admin_referer( self::SEND_ACTION );

		$result = $this->send();

		if ( is_wp_error( $result ) ) {
			set_transient( 'ai_admin_assistant_report_error_' . get_current_user_id(), $result->get_error_message(), MINUTE_IN_SECONDS );
		}

		wp_safe_redirect(
			add_query_arg(
				self::RESULT_ARG,
				true === $result ? 'sent' : 'failed',
				admin_url( 'admin.php?page=' . Plugin::SETTINGS_SLUG )
			)
		);
		exit;
	}

	/**
	 * URL of the "Send now" action.
	 *
	 * @return string
	 */
	public static function send_now_url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::SEND_ACTION ), self::SEND_ACTION );
	}

	/**
	 * The question the report answers.
	 *
	 * @return string
	 */
	private function prompt(): string {
		$prompt = 'Write this week\'s short report on the site for its administrator. Check: available updates (point out security fixes and major versions), comments awaiting moderation, critical Site Health issues, recent PHP errors and overdue scheduled events.'
			. ( class_exists( 'WooCommerce' ) ? ' Also the store: orders and revenue for the last 7 days compared with the 7 days before, failed orders, and low-stock products.' : '' )
			. ' Start with one line saying whether anything needs attention. Use a short heading and a few bullet points per topic, and leave out topics with nothing to report. It is read as a plain-text e-mail, so do not use tables.';

		/**
		 * Filters the question the weekly report answers.
		 *
		 * @param string $prompt Prompt sent to the assistant.
		 */
		return (string) apply_filters( 'ai_admin_assistant_report_prompt', $prompt );
	}
}
