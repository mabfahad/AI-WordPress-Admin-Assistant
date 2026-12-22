<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Integration;

use AIAdminAssistant\Settings\Settings;

/**
 * Base class for tests that run inside the local WordPress site.
 *
 * Creates fixtures through the WordPress API and removes them afterwards,
 * restores the plugin settings, and blocks real HTTP calls to AI providers.
 */
abstract class IntegrationTestCase extends \PHPUnit\Framework\TestCase {

	protected array $post_ids    = array();
	protected array $user_ids    = array();
	protected array $comment_ids = array();
	private mixed $saved_settings;
	private int $saved_user;

	protected function setUp(): void {
		parent::setUp();

		if ( ! function_exists( 'add_action' ) ) {
			$this->markTestSkipped( 'Set AI_ADMIN_ASSISTANT_INTEGRATION=1 to run integration tests.' );
		}

		$this->saved_settings = get_option( Settings::OPTION_NAME, null );
		$this->saved_user     = get_current_user_id();

		// Never let a test reach a real AI provider.
		add_filter( 'pre_http_request', array( $this, 'block_provider_requests' ), 1, 3 );
	}

	protected function tearDown(): void {
		remove_all_filters( 'pre_http_request' );

		foreach ( $this->comment_ids as $id ) {
			wp_delete_comment( $id, true );
		}
		foreach ( $this->post_ids as $id ) {
			wp_delete_post( $id, true );
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';

		foreach ( $this->user_ids as $id ) {
			wp_delete_user( $id );
			delete_transient( 'ai_admin_assistant_rate_' . $id );
			( new \AIAdminAssistant\Data\ActivityLog() )->delete_for_user( $id );
			( new \AIAdminAssistant\Data\ConversationStore() )->delete_for_user( $id );
		}

		// Restore the exact saved value: the settings sanitizer would keep
		// API keys a test stored when the saved value has none.
		$sanitizers = $GLOBALS['wp_filter'][ 'sanitize_option_' . Settings::OPTION_NAME ] ?? null;
		unset( $GLOBALS['wp_filter'][ 'sanitize_option_' . Settings::OPTION_NAME ] );

		if ( null === $this->saved_settings ) {
			delete_option( Settings::OPTION_NAME );
		} else {
			update_option( Settings::OPTION_NAME, $this->saved_settings );
		}

		if ( null !== $sanitizers ) {
			$GLOBALS['wp_filter'][ 'sanitize_option_' . Settings::OPTION_NAME ] = $sanitizers;
		}

		wp_set_current_user( $this->saved_user );

		parent::tearDown();
	}

	/**
	 * Fail loudly if code tries to call a provider without a test mock.
	 */
	public function block_provider_requests( $response, $args, $url ) {
		// A test mock already answered.
		if ( false !== $response ) {
			return $response;
		}

		foreach ( array( 'api.openai.com', 'api.anthropic.com', 'generativelanguage.googleapis.com', 'openrouter.ai' ) as $host ) {
			if ( str_contains( (string) $url, $host ) ) {
				return new \WP_Error( 'blocked', 'Real AI provider request blocked in tests: ' . $url );
			}
		}

		return $response;
	}

	protected function make_user( string $role ): int {
		$id = wp_insert_user(
			array(
				'user_login' => 'aiaa_' . $role . '_' . wp_generate_password( 6, false ),
				'user_pass'  => wp_generate_password(),
				'user_email' => 'aiaa_' . wp_generate_password( 6, false ) . '@example.test',
				'role'       => $role,
			)
		);

		$this->assertIsInt( $id );
		$this->user_ids[] = $id;

		return $id;
	}

	protected function act_as( string $role ): int {
		$id = $this->make_user( $role );
		wp_set_current_user( $id );

		return $id;
	}
}
