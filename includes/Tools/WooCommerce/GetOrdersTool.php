<?php
/**
 * WooCommerce orders tool.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\Tools\WooCommerce;

use AIWordPressAssistant\Tools\Arguments;
use AIWordPressAssistant\Tools\ToolInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only list of recent orders.
 *
 * Customer names, e-mail, phone and addresses are left out; only the billing
 * country is included.
 */
class GetOrdersTool implements ToolInterface {

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'get_woocommerce_orders';
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'List recent WooCommerce orders (number, status, date, total, item count, payment method, billing country), newest first. Can filter by status and by how many days back. Customer personal details are not included.';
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
				'status' => array(
					'type'        => 'string',
					'description' => 'Order status without the "wc-" prefix, e.g. "processing", "completed", "on-hold", "pending", "cancelled", "refunded", "failed". Defaults to any status.',
				),
				'days'   => array(
					'type'        => 'integer',
					'description' => 'Only orders created in the last N days, 1-365. Optional.',
				),
				'limit'  => array(
					'type'        => 'integer',
					'description' => 'How many orders to list, 1-50. Defaults to 10.',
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
		return 'edit_shop_orders';
	}

	/**
	 * Run the tool.
	 *
	 * @param array $arguments Arguments.
	 *
	 * @return array
	 */
	public function execute( array $arguments = array() ): array {
		$statuses = array_map(
			static fn( string $status ): string => substr( $status, 3 ),
			array_keys( wc_get_order_statuses() )
		);

		$query = array(
			'limit'    => Arguments::int( $arguments, 'limit', 10, 1, 50 ),
			'orderby'  => 'date',
			'order'    => 'DESC',
			'type'     => 'shop_order',
			'paginate' => true,
		);

		$status = Arguments::choice( $arguments, 'status', $statuses, '' );

		if ( '' !== $status ) {
			$query['status'] = $status;
		}

		if ( isset( $arguments['days'] ) ) {
			$query['date_created'] = '>=' . ( time() - Arguments::int( $arguments, 'days', 30, 1, 365 ) * DAY_IN_SECONDS );
		}

		$result = wc_get_orders( $query );
		$orders = array();

		foreach ( $result->orders as $order ) {
			$created = $order->get_date_created();

			$orders[] = array(
				'id'              => $order->get_id(),
				'number'          => $order->get_order_number(),
				'status'          => $order->get_status(),
				'date_created'    => $created ? $created->date( 'c' ) : null,
				'total'           => (float) $order->get_total(),
				'currency'        => $order->get_currency(),
				'item_count'      => $order->get_item_count(),
				'payment_method'  => $order->get_payment_method_title(),
				'billing_country' => $order->get_billing_country(),
				'edit_link'       => $order->get_edit_order_url(),
			);
		}

		return array(
			'matching' => (int) $result->total,
			'filter'   => '' !== $status ? $status : 'any',
			'orders'   => $orders,
		);
	}
}
