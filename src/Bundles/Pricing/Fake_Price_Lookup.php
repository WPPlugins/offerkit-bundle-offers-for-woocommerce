<?php
/**
 * In-memory price lookup for unit tests.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Pricing;

defined( 'ABSPATH' ) || exit;

/**
 * Map of "productId:variationId" => unit price string.
 */
final class Fake_Price_Lookup implements Price_Lookup_Interface {

	/**
	 * Price map.
	 *
	 * @var array<string, string>
	 */
	private $prices;

	/**
	 * Math helper.
	 *
	 * @var Decimal_Math
	 */
	private $math;

	/**
	 * Constructor.
	 *
	 * @param array<string|int, mixed> $prices Keys as "productId" or "productId:variationId".
	 * @param Decimal_Math|null        $math   Math helper.
	 */
	public function __construct( array $prices = array(), ?Decimal_Math $math = null ) {
		$this->math   = null !== $math ? $math : new Decimal_Math();
		$this->prices = array();

		foreach ( $prices as $key => $price ) {
			$this->prices[ (string) $key ] = $this->math->non_negative( $price );
		}
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_unit_price( $product_id, $variation_id = 0, array $item = array() ) {
		$product_id   = (int) $product_id;
		$variation_id = (int) $variation_id;
		$full_key     = $product_id . ':' . $variation_id;

		if ( isset( $this->prices[ $full_key ] ) ) {
			return $this->prices[ $full_key ];
		}

		if ( isset( $this->prices[ (string) $product_id ] ) ) {
			return $this->prices[ (string) $product_id ];
		}

		return $this->math->normalize( '0' );
	}
}
