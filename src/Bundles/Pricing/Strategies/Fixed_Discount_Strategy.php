<?php
/**
 * Fixed-amount discount on component subtotal.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Pricing\Strategies;

use OfferKit\Bundles\Domain\Bundle_Context;
use OfferKit\Bundles\Domain\Price_Result;
use OfferKit\Bundles\Pricing\Decimal_Math;

defined( 'ABSPATH' ) || exit;

/**
 * Applies pricing.discountValue as a fixed amount off the component subtotal.
 *
 * Allocation (BUILD_PROMPT §15):
 * - Split the discount proportionally by each line's eligible pre-discount value.
 * - Apply rounding remainder to the final eligible line.
 * - Never produce negative line prices or a negative bundle total.
 */
final class Fixed_Discount_Strategy implements Pricing_Strategy_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function get_id() {
		return 'fixed_discount';
	}

	/**
	 * {@inheritdoc}
	 */
	public function calculate( Bundle_Context $context, array $lines, Decimal_Math $math ) {
		$config  = $context->get_configuration();
		$pricing = ( isset( $config['pricing'] ) && is_array( $config['pricing'] ) ) ? $config['pricing'] : array();
		$amount  = isset( $pricing['discountValue'] ) && is_numeric( $pricing['discountValue'] )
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

		$bundle_discount = $math->min( $amount, $discountable );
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
