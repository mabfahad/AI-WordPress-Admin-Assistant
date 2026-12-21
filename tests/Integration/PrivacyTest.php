<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Integration;

use AIAdminAssistant\Privacy;

/**
 * Conversations are removed from the browser after logout.
 */
final class PrivacyTest extends IntegrationTestCase {

	protected function tearDown(): void {
		unset( $_GET['loggedout'] );

		parent::tearDown();
	}

	private function login_footer(): string {
		ob_start();
		( new Privacy() )->clear_conversations_after_logout();

		return (string) ob_get_clean();
	}

	public function test_clears_conversations_after_logout(): void {
		$_GET['loggedout'] = 'true';

		$output = $this->login_footer();

		$this->assertStringContainsString( '<script', $output );
		$this->assertStringContainsString( "indexOf('aiAdminAssistant:')", $output );
	}

	public function test_prints_nothing_on_a_normal_login_page(): void {
		$this->assertSame( '', $this->login_footer() );
	}

	public function test_hooks_are_registered(): void {
		$this->assertNotFalse( has_action( 'login_footer' ) );
		$this->assertNotFalse( has_action( 'admin_init' ) );
	}
}
