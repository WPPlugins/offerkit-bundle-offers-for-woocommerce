<?php
/**
 * Percentage discount on component subtotal.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Pricing\Strategies;

use OfferKit\Bundles\Domain\Bundle_Context;
use OfferKit\Bundles\Domain\Price_Result;
use OfferKit\Bundles\Pricing\Decimal_Math;

defined( 'ABSPATH' ) || exit;

/**
 * Applies pricing.discountValue as a percent off the (post per-item) subtotal.
 *
 * Discount is allocated proportionally across lines; remainder on the last
 * eligible line (BUILD_PROMPT §15). Totals are clamped to non-negative.
 */
final class Percentage_Discount_Strategy implements Pricing_Strategy_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function get_id() {
		return 'percentage';
	}

	/**
	 * {@inheritdoc}
	 */
	public function calculate( Bundle_Context $context, array $lines, Decimal_Math $math ) {
		$config  = $context->get_configuration();
		$pricing = ( isset( $config['pricing'] ) && is_array( $config['pricing'] ) ) ? $config['pricing'] : array();
		$percent = isset( $pricing['discountValue'] ) && is_numeric( $pricing['discountValue'] )
			? $math->non_negative( $pricing['discountValue'] )
			: $math->normalize( '0' );

		$bases             = array();
		$original_subtotal = '0';
		$discountable      = '0';

		foreach ( $lines as $key => $line ) {
			$pre  = $math->non_negative( isset( $line['line_subtotal'] ) ? $line['line_subtotal'] : '0' );
			$base = isset( $line['line_total'] )
				? $math->non_negative( $line['line_total'] )
				: $pre;

			$bases[ $key ]     = $base;
			$original_subtotal = $math->add( $original_subtotal, $pre );
			$discountable      = $math->add( $discountable, $base );
		}

		$raw_discount    = $math->percent_of( $discountable, $percent );
		$bundle_discount = $math->min( $raw_discount, $discountable );
		$total           = $math->non_negative( $math->sub( $discountable, $bundle_discount ) );

		$discount_parts = $math->allocate_proportionally( $bundle_discount, $bases );
		$line_amounts   = array();
		foreach ( $bases as $key => $base ) {
			$line_amounts[ $key ] = $math->non_negative(
				$math->sub( $base, isset( $discount_parts[ $key ] ) ? $discount_parts[ $key ] : '0' )
			);
		}

		$discount_total = $math->non_negative( $math->sub( $original_subtotal, $total ) );

		return new Price_Result( $total, $original_subtotal, $discount_total, $line_amounts );
	}
}
