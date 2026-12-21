<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Integration;

/**
 * The plugin is declared compatible with WooCommerce features.
 */
final class WooCommerceCompatibilityTest extends IntegrationTestCase {

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function features(): array {
		return array(
			'HPOS'                 => array( 'custom_order_tables' ),
			'Cart/Checkout blocks' => array( 'cart_checkout_blocks' ),
		);
	}

	/**
	 * @dataProvider features
	 */
	public function test_declared_compatible( string $feature ): void {
		if ( ! function_exists( 'wc_get_container' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}

		$controller = wc_get_container()->get( \Automattic\WooCommerce\Internal\Features\FeaturesController::class );
		$plugins    = $controller->get_compatible_plugins_for_feature( $feature, true );

		$this->assertContains( plugin_basename( AI_ADMIN_ASSISTANT_FILE ), $plugins['compatible'] );
	}
}
