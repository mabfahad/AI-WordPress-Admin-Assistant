<?php
/**
 * WooCommerce products tool.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\Tools\WooCommerce;

use AIWordPressAssistant\Tools\Arguments;
use AIWordPressAssistant\Tools\ToolInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only product search and stock lookup.
 */
class GetProductsTool implements ToolInterface {

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'get_woocommerce_products';
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'Search WooCommerce products and list them with SKU, type, status, price, stock status, stock quantity and total sales. Can filter by stock status and sort by best sellers.';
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
				'search'       => array(
					'type'        => 'string',
					'description' => 'Optional keyword or SKU to search for.',
				),
				'stock_status' => array(
					'type'        => 'string',
					'description' => 'Optional stock status filter.',
					'enum'        => array( 'instock', 'outofstock', 'onbackorder' ),
				),
				'orderby'      => array(
					'type'        => 'string',
					'description' => '"date" for newest first (default) or "popularity" for best sellers.',
					'enum'        => array( 'date', 'popularity' ),
				),
				'limit'        => array(
					'type'        => 'integer',
					'description' => 'How many products to list, 1-50. Defaults to 10.',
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
		return 'edit_products';
	}

	/**
	 * Run the tool.
	 *
	 * @param array $arguments Arguments.
	 *
	 * @return array
	 */
	public function execute( array $arguments = array() ): array {
		$query = array(
			'status'   => array( 'publish', 'draft', 'pending', 'private' ),
			'limit'    => Arguments::int( $arguments, 'limit', 10, 1, 50 ),
			'paginate' => true,
		);

		if ( 'popularity' === Arguments::choice( $arguments, 'orderby', array( 'date', 'popularity' ), 'date' ) ) {
			$query['orderby']  = 'meta_value_num';
			$query['meta_key'] = 'total_sales'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Read-only, size-limited admin query.
			$query['order']    = 'DESC';
		} else {
			$query['orderby'] = 'date';
			$query['order']   = 'DESC';
		}

		$search = Arguments::text( $arguments, 'search', 100 );

		if ( '' !== $search ) {
			$query['s'] = $search;
		}

		$stock = Arguments::choice( $arguments, 'stock_status', array( 'instock', 'outofstock', 'onbackorder' ), '' );

		if ( '' !== $stock ) {
			$query['stock_status'] = $stock;
		}

		$result   = wc_get_products( $query );
		$products = array();

		foreach ( $result->products as $product ) {
			$products[] = array(
				'id'             => $product->get_id(),
				'name'           => $product->get_name(),
				'sku'            => $product->get_sku(),
				'type'           => $product->get_type(),
				'status'         => $product->get_status(),
				'price'          => $product->get_price(),
				'regular_price'  => $product->get_regular_price(),
				'sale_price'     => $product->get_sale_price(),
				'stock_status'   => $product->get_stock_status(),
				'stock_quantity' => $product->get_stock_quantity(),
				'total_sales'    => (int) $product->get_total_sales(),
				'edit_link'      => get_edit_post_link( $product->get_id(), 'raw' ),
			);
		}

		return array(
			'currency' => get_woocommerce_currency(),
			'matching' => (int) $result->total,
			'products' => $products,
		);
	}
}
