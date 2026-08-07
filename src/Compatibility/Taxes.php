<?php
/**
 * Tax compatibility notes and light WooCommerce hooks for bundles.
 *
 * @package OfferKit
 */

namespace OfferKit\Compatibility;

use OfferKit\Bundles\Cart\Cart_Item_Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Taxes are calculated by WooCommerce on priced child lines.
 *
 * Model (Task 9 / §15):
 * - Parent shell line total is $0 → contributes no tax base.
 * - Children carry allocated post-discount line totals → WC tax classes/rates apply.
 * - Fixed/percentage bundle discounts are allocated in the pricing engine
 *   ({@see \OfferKit\Bundles\Pricing\Decimal_Math::allocate_proportionally})
 *   before cart totals; do not reinvent tax arithmetic here.
 *
 * This class only documents allocation and optionally ensures child cart lines
 * keep the component product's tax class.
 */
final class Taxes {

	/**
	 * Register tax-related hooks when WooCommerce is available.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! function_exists( 'add_filter' ) ) {
			return;
		}

		// Defensive: child lines should tax as their component product.
		add_filter( 'woocommerce_product_get_tax_class', array( $this, 'maybe_child_tax_class' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_tax_class', array( $this, 'maybe_child_tax_class' ), 10, 2 );
	}

	/**
	 * Leave product tax class unchanged (WC owns tax math).
	 *
	 * Hook exists so merchants/extensions can target `offerkit_child_tax_class`
	 * if a child product object was swapped incorrectly — default is passthrough.
	 *
	 * @param string $tax_class Tax class.
	 * @param mixed  $product   Product object.
	 * @return string
	 */
	public function maybe_child_tax_class( $tax_class, $product ) {
		/**
		 * Filter tax class for products used as bundle components.
		 *
		 * Default: WooCommerce product tax class (no OfferKit override).
		 *
		 * @param string $tax_class Tax class slug.
		 * @param mixed  $product   WC_Product.
		 */
		return apply_filters( 'offerkit_child_tax_class', $tax_class, $product );
	}

	/**
	 * Whether a cart/order line should form part of the taxable bundle base.
	 *
	 * Parents are $0 shells; only children are priced/taxed.
	 *
	 * @param array $line Cart item or meta map with OfferKit keys.
	 * @return bool
	 */
	public static function line_contributes_tax_base( array $line ) {
		if ( Cart_Item_Meta::is_parent( $line ) ) {
			return false;
		}

		return Cart_Item_Meta::is_child( $line );
	}

	/**
	 * Documented discount→tax allocation rules (for tests and merchants).
	 *
	 * Bundle discounts are allocated to component lines in the pricing engine
	 * before WooCommerce calculates tax on those line totals. Remainder from
	 * proportional allocation is applied to the last eligible line
	 * ({@see \OfferKit\Bundles\Pricing\Decimal_Math::allocate_proportionally}).
	 *
	 * @return array<string, string>
	 */
	public static function allocation_notes() {
		return array(
			'parent_price'        => 'Parent shell line total is 0.00; no tax on parent.',
			'child_tax'           => 'WooCommerce calculates tax on each priced child line using the component product tax class and store tax settings.',
			'discount_allocation' => 'Bundle discounts are split proportionally by eligible pre-discount component value in Pricing_Engine strategies; remainder on the last eligible line; never negative prices.',
			'no_custom_tax_math'  => 'OfferKit does not implement custom tax-inclusive/exclusive arithmetic; use WooCommerce tax APIs/settings.',
			'coupons'             => 'Store/coupon tax interactions follow WooCommerce order of calculations; bundle allocation is already reflected in child line prices.',
		);
	}

	/**
	 * Keys of allocation notes that unit tests can assert against.
	 *
	 * @return string[]
	 */
	public static function allocation_note_keys() {
		return array_keys( self::allocation_notes() );
	}
}
