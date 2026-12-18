<?php
/**
 * WooCommerce store statistics tool.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\Tools\WooCommerce;

use AIWordPressAssistant\Tools\Arguments;
use AIWordPressAssistant\Tools\ToolInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only store summary: orders by status, recent revenue and stock alerts.
 *
 * Uses the WooCommerce CRUD API, so it works with both HPOS and post-based
 * order storage.
 */
class GetStoreStatsTool implements ToolInterface {

	/**
	 * Most orders summed for the revenue figure.
	 */
	private const MAX_ORDERS = 1000;

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'get_woocommerce_stats';
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'Get a WooCommerce store summary: order counts by status, paid order count, gross revenue and average order value for the last N days, product counts, and low-stock and out-of-stock product counts.';
	}

	/**
	 * Argument schema.
	 *
	 * @return array
	 */
	public function get_parameters(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'days' => array(
					'type'        => 'integer',
					'description' => 'Revenue period in days, 1-365. Defaults to 30.',
				),
			),
		);
	}

	/**
	 * Required capability.
	 *
	 * @return string
	 */
	public function get_capability(): string {
		return 'view_woocommerce_reports';
	}

	/**
	 * Run the tool.
	 *
	 * @param array $arguments Arguments.
	 *
	 * @return array
	 */
	public function execute( array $arguments = array() ): array {
		$days   = Arguments::int( $arguments, 'days', 30, 1, 365 );
		$counts = array();

		foreach ( array_keys( wc_get_order_statuses() ) as $status ) {
			$count = (int) wc_orders_count( substr( $status, 3 ) );

			if ( $count > 0 ) {
				$counts[ substr( $status, 3 ) ] = $count;
			}
		}

		$orders = wc_get_orders(
			array(
				'status'       => wc_get_is_paid_statuses(),
				'date_created' => '>=' . ( time() - $days * DAY_IN_SECONDS ),
				'limit'        => self::MAX_ORDERS,
				'type'         => 'shop_order',
				'return'       => 'objects',
			)
		);

		$revenue = 0.0;

		foreach ( $orders as $order ) {
			$revenue += (float) $order->get_total() - (float) $order->get_total_refunded();
		}

		$paid = count( $orders );

		return array(
			'currency'          => get_woocommerce_currency(),
			'orders_by_status'  => $counts,
			'period_days'       => $days,
			'paid_orders'       => $paid,
			'revenue'           => round( $revenue, wc_get_price_decimals() ),
			'average_order'     => $paid ? round( $revenue / $paid, wc_get_price_decimals() ) : 0,
			'revenue_truncated' => $paid >= self::MAX_ORDERS,
			'products'          => array(
				'published'    => (int) ( wp_count_posts( 'product' )->publish ?? 0 ),
				'out_of_stock' => $this->count_products( array( 'stock_status' => 'outofstock' ) ),
				'low_stock'    => $this->count_low_stock(),
			),
		);
	}

	/**
	 * Count published products matching a query.
	 *
	 * @param array $query wc_get_products() arguments.
	 *
	 * @return int
	 */
	private function count_products( array $query ): int {
		$result = wc_get_products(
			array_merge(
				$query,
				array(
					'status'   => 'publish',
					'limit'    => 1,
					'paginate' => true,
					'return'   => 'ids',
				)
			)
		);

		return (int) $result->total;
	}

	/**
	 * Count in-stock managed products at or below the low-stock threshold.
	 *
	 * @return int
	 */
	private function count_low_stock(): int {
		$threshold = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
		$ids       = wc_get_products(
			array(
				'status'       => 'publish',
				'stock_status' => 'instock',
				'manage_stock' => true,
				'limit'        => -1,
				'return'       => 'ids',
			)
		);
		$low       = 0;

		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );

			if ( $product && null !== $product->get_stock_quantity() && $product->get_stock_quantity() <= $threshold ) {
				++$low;
			}
		}

		return $low;
	}
}
