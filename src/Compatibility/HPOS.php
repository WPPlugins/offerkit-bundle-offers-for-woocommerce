<?php
/**
 * WooCommerce HPOS (custom order tables) compatibility declaration.
 *
 * @package OfferKit
 */

namespace OfferKit\Compatibility;

defined( 'ABSPATH' ) || exit;

/**
 * Declares OfferKit compatible with WooCommerce high-performance order storage
 * and cart/checkout blocks via FeaturesUtil.
 */
final class HPOS {

	/**
	 * Register feature compatibility hooks.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}

		add_action( 'before_woocommerce_init', array( $this, 'declare_compatibility' ) );
	}

	/**
	 * Declare HPOS and cart/checkout blocks compatibility when FeaturesUtil exists.
	 *
	 * @return void
	 */
	public function declare_compatibility() {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return;
		}

		if ( ! defined( 'OFFERKIT_FILE' ) ) {
			return;
		}

		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			OFFERKIT_FILE,
			true
		);

		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'cart_checkout_blocks',
			OFFERKIT_FILE,
			true
		);
	}
}
