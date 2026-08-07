<?php
/**
 * Stock lookup contract for inventory checks without hard WC dependency.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Inventory;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves product/variation stock state for {@see Inventory_Service}.
 */
interface Stock_Lookup_Interface {

	/**
	 * Managed stock quantity, or null when stock is not managed / unlimited.
	 *
	 * @param int $product_id   Product ID.
	 * @param int $variation_id Variation ID (0 when simple / parent).
	 * @return int|null
	 */
	public function get_stock_quantity( $product_id, $variation_id = 0 );

	/**
	 * Whether the product/variation is considered in stock.
	 *
	 * @param int $product_id   Product ID.
	 * @param int $variation_id Variation ID (0 when simple / parent).
	 * @return bool
	 */
	public function is_in_stock( $product_id, $variation_id = 0 );

	/**
	 * Whether backorders are allowed for the product/variation.
	 *
	 * @param int $product_id   Product ID.
	 * @param int $variation_id Variation ID (0 when simple / parent).
	 * @return bool
	 */
	public function backorders_allowed( $product_id, $variation_id = 0 );

	/**
	 * WooCommerce stock status code: instock|outofstock|onbackorder.
	 *
	 * @param int $product_id   Product ID.
	 * @param int $variation_id Variation ID (0 when simple / parent).
	 * @return string
	 */
	public function get_stock_status( $product_id, $variation_id = 0 );

	/**
	 * Whether the product (or variation) exists and is usable.
	 *
	 * @param int $product_id   Product ID.
	 * @param int $variation_id Variation ID (0 when simple / parent).
	 * @return bool
	 */
	public function product_exists( $product_id, $variation_id = 0 );
}
