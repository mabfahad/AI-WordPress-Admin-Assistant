<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Integration;

use AIAdminAssistant\Plugin;
use AIAdminAssistant\Settings\Settings;

/**
 * Who may open the assistant.
 */
final class AccessTest extends IntegrationTestCase {

	public function test_administrators_can_use_it(): void {
		$this->act_as( 'administrator' );

		$this->assertTrue( current_user_can( Plugin::capability() ) );
	}

	public function test_other_roles_cannot_by_default(): void {
		$this->act_as( 'editor' );

		$this->assertFalse( current_user_can( Plugin::capability() ) );
	}

	public function test_allowed_role_gets_access_without_changing_the_role(): void {
		update_option( Settings::OPTION_NAME, array( 'roles' => array( 'editor' ) ) );
		$this->act_as( 'editor' );

		$this->assertTrue( current_user_can( Plugin::capability() ) );
		$this->assertFalse( get_role( 'editor' )->has_cap( Plugin::USE_CAPABILITY ), 'Nothing is written to the role.' );
		$this->assertFalse( current_user_can( 'update_plugins' ), 'Tool capabilities are unchanged.' );
	}

	public function test_chat_endpoint_follows_the_setting(): void {
		$request = static function (): int {
			$request = new \WP_REST_Request( 'POST', '/ai-assistant/v1/chat' );
			$request->set_param( 'message', 'Hi' );

			return rest_do_request( $request )->get_status();
		};

		$this->act_as( 'author' );
		$this->assertSame( 403, $request() );

		// Allowed now. No key is saved, so the provider fails before any HTTP request.
		update_option( Settings::OPTION_NAME, array( 'roles' => array( 'author' ) ) );
		$this->assertSame( 502, $request() );
	}
}
