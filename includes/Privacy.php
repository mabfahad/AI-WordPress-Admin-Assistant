<?php
/**
 * Privacy policy text and data hygiene.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant;

defined( 'ABSPATH' ) || exit;

/**
 * Suggests privacy policy text and clears conversations on logout.
 *
 * The plugin stores no personal data in the database (only an hourly request
 * counter per user ID, which expires on its own), so it needs no personal
 * data exporter or eraser. Conversations live in the browser's session
 * storage; this class removes them when the user logs out.
 */
class Privacy {

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'add_policy_content' ) );
		add_action( 'login_footer', array( $this, 'clear_conversations_after_logout' ) );
	}

	/**
	 * Add suggested text to Settings > Privacy > Policy Guide.
	 *
	 * @return void
	 */
	public function add_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<p class="privacy-policy-tutorial">' . esc_html__( 'AI Admin Assistant is used only by logged-in staff in the WordPress admin. Adjust this text to name the AI provider you selected in its settings.', 'ai-admin-assistant' ) . '</p>';
		$content .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'ai-admin-assistant' ) . '</strong> ';
		$content .= esc_html__( 'Our staff can use an AI assistant in the website admin to answer questions about the site. When they do, their question and the site data needed to answer it are sent to our AI service provider. This data can include names and usernames of registered users, the names of people who left comments together with an excerpt of the comment, and order details such as totals, status and billing country. E-mail addresses, IP addresses and customer contact details are not sent. The provider processes this data to generate the answer, under its own terms and privacy policy. Conversations are kept only in the staff member\'s browser tab and are deleted when the tab is closed or they log out.', 'ai-admin-assistant' );
		$content .= '</p>';

		wp_add_privacy_policy_content( __( 'AI Admin Assistant', 'ai-admin-assistant' ), wp_kses_post( $content ) );
	}

	/**
	 * Remove saved conversations from the browser after logging out.
	 *
	 * Session storage outlives a logout while the tab stays open, so a shared
	 * computer could otherwise still hold the previous user's conversation.
	 *
	 * @return void
	 */
	public function clear_conversations_after_logout(): void {
		// Display only: no data is processed, the flag just triggers cleanup.
		if ( empty( $_GET['loggedout'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		wp_print_inline_script_tag(
			"try{Object.keys(sessionStorage).forEach(function(k){if(0===k.indexOf('aiAdminAssistant:')){sessionStorage.removeItem(k);}});}catch(e){}"
		);
	}
}
