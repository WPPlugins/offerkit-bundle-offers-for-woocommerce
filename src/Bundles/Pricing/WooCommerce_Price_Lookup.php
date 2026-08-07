<?php
/**
 * WooCommerce product price lookup.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Pricing;

defined( 'ABSPATH' ) || exit;

/**
 * Uses wc_get_product() when available; returns 0.00 otherwise.
 */
final class WooCommerce_Price_Lookup implements Price_Lookup_Interface {

	/**
	 * Math helper.
	 *
	 * @var Decimal_Math
	 */
	private $math;

	/**
	 * Constructor.
	 *
	 * @param Decimal_Math|null $math Math helper.
	 */
	public function __construct( ?Decimal_Math $math = null ) {
		$this->math = null !== $math ? $math : new Decimal_Math();
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_unit_price( $product_id, $variation_id = 0, array $item = array() ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return $this->math->normalize( '0' );
		}

		$lookup_id = (int) $variation_id > 0 ? (int) $variation_id : (int) $product_id;
		$product   = wc_get_product( $lookup_id );

		if ( ! $product ) {
			return $this->math->normalize( '0' );
		}

		$price = $product->get_price();

		return $this->math->non_negative( is_numeric( $price ) ? $price : '0' );
	}
}
