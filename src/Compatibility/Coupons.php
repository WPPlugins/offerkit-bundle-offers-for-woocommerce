<?php
/**
 * Coupon compatibility for OfferKit cart lines.
 *
 * @package OfferKit
 */

namespace OfferKit\Compatibility;

use OfferKit\Bundles\Cart\Cart_Item_Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Coupons remain allowed by default.
 *
 * Easy win: exclude the $0 parent shell from product-level coupon matching so
 * discounts apply to priced child components (standard WC behaviour otherwise).
 */
final class Coupons {

	/**
	 * Register coupon hooks when WooCommerce is available.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! function_exists( 'add_filter' ) ) {
			return;
		}

		add_filter( 'woocommerce_coupon_is_valid_for_product', array( $this, 'is_valid_for_product' ), 10, 4 );
	}

	/**
	 * Allow coupons for normal products and bundle children; skip parent shells.
	 *
	 * @param bool  $valid   Whether valid for product.
	 * @param mixed $product Product.
	 * @param mixed $coupon  Coupon.
	 * @param array $values  Cart item values when available.
	 * @return bool
	 */
	public function is_valid_for_product( $valid, $product, $coupon, $values = array() ) {
		unset( $product, $coupon );

		if ( ! is_array( $values ) || ! Cart_Item_Meta::is_bundle_line( $values ) ) {
			return $valid;
		}

		if ( Cart_Item_Meta::is_parent( $values ) ) {
			return false;
		}

		return $valid;
	}
}
