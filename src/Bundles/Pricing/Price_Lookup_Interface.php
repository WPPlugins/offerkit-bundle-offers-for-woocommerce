<?php
/**
 * Unit price lookup contract.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Pricing;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves a component unit price when the selection/config row has no explicit price.
 */
interface Price_Lookup_Interface {

	/**
	 * Return the unit price as a decimal string for a product/variation.
	 *
	 * @param int   $product_id   Product ID.
	 * @param int   $variation_id Variation ID (0 when not a variation).
	 * @param array $item         Optional item row for context.
	 * @return string Decimal unit price (never negative).
	 */
	public function get_unit_price( $product_id, $variation_id = 0, array $item = array() );
}
