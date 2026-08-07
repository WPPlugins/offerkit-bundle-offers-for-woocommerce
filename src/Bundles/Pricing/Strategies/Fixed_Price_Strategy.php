<?php
/**
 * Fixed bundle price strategy.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Pricing\Strategies;

use OfferKit\Bundles\Domain\Bundle_Context;
use OfferKit\Bundles\Domain\Price_Result;
use OfferKit\Bundles\Pricing\Decimal_Math;

defined( 'ABSPATH' ) || exit;

/**
 * Bundle total is pricing.fixedPrice; line amounts allocated proportionally.
 *
 * Fixed totals are allocated across component lines proportionally based on each
 * line's pre-discount subtotal (BUILD_PROMPT §15). Rounding remainder goes to
 * the last eligible line. Line prices are never negative.
 */
final class Fixed_Price_Strategy implements Pricing_Strategy_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function get_id() {
		return 'fixed';
	}

	/**
	 * {@inheritdoc}
	 */
	public function calculate( Bundle_Context $context, array $lines, Decimal_Math $math ) {
		$config  = $context->get_configuration();
		$pricing = ( isset( $config['pricing'] ) && is_array( $config['pricing'] ) ) ? $config['pricing'] : array();
		$total   = $math->non_negative(
			isset( $pricing['fixedPrice'] ) && is_numeric( $pricing['fixedPrice'] )
				? $pricing['fixedPrice']
				: '0'
		);

		$bases    = array();
		$subtotal = '0';
		foreach ( $lines as $key => $line ) {
			$base          = $math->non_negative( isset( $line['line_subtotal'] ) ? $line['line_subtotal'] : '0' );
			$bases[ $key ] = $base;
			$subtotal      = $math->add( $subtotal, $base );
		}

		$line_amounts   = $math->allocate_proportionally( $total, $bases );
		$discount_total = $math->non_negative( $math->sub( $subtotal, $total ) );

		return new Price_Result( $total, $subtotal, $discount_total, $line_amounts );
	}
}
