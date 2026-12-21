<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Integration;

use AIAdminAssistant\Admin\AdminPage;
use AIAdminAssistant\Settings\Settings;

/**
 * The chat screen's example questions follow the user's tool access.
 */
final class AdminPageTest extends IntegrationTestCase {

	private function suggestions(): array {
		return ( new AdminPage( new Settings() ) )->suggestions();
	}

	public function test_administrator_gets_core_suggestions(): void {
		$this->act_as( 'administrator' );

		$suggestions = $this->suggestions();

		$this->assertContains( 'Which plugins have updates available?', $suggestions );
		$this->assertContains( 'Are there comments waiting for moderation?', $suggestions );
	}

	public function test_woocommerce_suggestions_only_when_woocommerce_is_active(): void {
		$this->act_as( 'administrator' );

		$has_store_question = in_array( 'How much revenue did the store make in the last 7 days?', $this->suggestions(), true );

		$this->assertSame( class_exists( 'WooCommerce' ), $has_store_question );
	}

	public function test_suggestions_skip_tools_the_user_cannot_use(): void {
		$this->act_as( 'editor' );

		$suggestions = $this->suggestions();

		$this->assertNotContains( 'Which plugins have updates available?', $suggestions, 'Editors cannot update plugins.' );
		$this->assertNotContains( 'What PHP and WordPress versions is this site running?', $suggestions );
		$this->assertContains( 'Are there comments waiting for moderation?', $suggestions );
	}

	public function test_suggestions_are_filterable_and_cleaned(): void {
		$this->act_as( 'administrator' );

		$filter = static fn() => array( 'Custom question?', '', '   ', array( 'not a string' ), 42 );
		add_filter( 'ai_admin_assistant_suggestions', $filter );

		try {
			$this->assertSame( array( 'Custom question?' ), $this->suggestions() );
		} finally {
			remove_filter( 'ai_admin_assistant_suggestions', $filter );
		}
	}
}
