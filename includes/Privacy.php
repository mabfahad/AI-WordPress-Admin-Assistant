<?php
/**
 * Privacy policy text and data hygiene.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant;

use AIAdminAssistant\Data\ActivityLog;

defined( 'ABSPATH' ) || exit;

/**
 * Suggests privacy policy text, clears browser conversations on logout, and
 * plugs the plugin's stored data into Tools > Export / Erase Personal Data.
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
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_erasers' ) );
	}

	/**
	 * Register the personal data exporters.
	 *
	 * @param array $exporters Exporters.
	 *
	 * @return array
	 */
	public function register_exporters( array $exporters ): array {
		$exporters['ai-admin-assistant-activity'] = array(
			'exporter_friendly_name' => __( 'AI Assistant activity', 'ai-admin-assistant' ),
			'callback'               => array( $this, 'export_activity' ),
		);

		return $exporters;
	}

	/**
	 * Register the personal data erasers.
	 *
	 * @param array $erasers Erasers.
	 *
	 * @return array
	 */
	public function register_erasers( array $erasers ): array {
		$erasers['ai-admin-assistant-activity'] = array(
			'eraser_friendly_name' => __( 'AI Assistant activity', 'ai-admin-assistant' ),
			'callback'             => array( $this, 'erase_activity' ),
		);

		return $erasers;
	}

	/**
	 * Export the activity of the user with this e-mail address.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page, from 1.
	 *
	 * @return array{data: array, done: bool}
	 */
	public function export_activity( string $email, int $page = 1 ): array {
		$user = get_user_by( 'email', $email );

		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$per_page = 100;
		$result   = ( new ActivityLog() )->page( $page, $per_page, $user->ID );
		$items    = array();

		foreach ( $result['rows'] as $row ) {
			$items[] = array(
				'group_id'    => 'ai-admin-assistant-activity',
				'group_label' => __( 'AI Assistant activity', 'ai-admin-assistant' ),
				'item_id'     => 'ai-admin-assistant-activity-' . $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Date (UTC)', 'ai-admin-assistant' ),
						'value' => $row['created_at'],
					),
					array(
						'name'  => __( 'Tool', 'ai-admin-assistant' ),
						'value' => $row['tool'],
					),
					array(
						'name'  => __( 'Arguments', 'ai-admin-assistant' ),
						'value' => $row['arguments'],
					),
				),
			);
		}//end foreach

		return array(
			'data' => $items,
			'done' => $page * $per_page >= $result['total'],
		);
	}

	/**
	 * Erase the activity of the user with this e-mail address.
	 *
	 * @param string $email E-mail address.
	 *
	 * @return array{items_removed: int, items_retained: bool, messages: array, done: bool}
	 */
	public function erase_activity( string $email ): array {
		$user = get_user_by( 'email', $email );

		return array(
			'items_removed'  => $user ? ( new ActivityLog() )->delete_for_user( $user->ID ) : 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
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
