<?php
/**
 * Per-item percentage / fixed discount strategy.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Pricing\Strategies;

use OfferKit\Bundles\Domain\Bundle_Context;
use OfferKit\Bundles\Domain\Price_Result;
use OfferKit\Bundles\Pricing\Decimal_Math;

defined( 'ABSPATH' ) || exit;

/**
 * Applies each line's discountType / discountValue (schema item fields).
 *
 * Can run as a standalone method (`per_item`) or as a preprocessing step before
 * component_sum / percentage / fixed_discount (schema composition).
 */
final class Per_Item_Discount_Strategy implements Pricing_Strategy_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function get_id() {
		return 'per_item';
	}

	/**
	 * Apply per-item discounts onto lines, setting `line_total` and `line_discount`.
	 *
	 * @param array<string, array> $lines Resolved lines.
	 * @param Decimal_Math         $math  Math helper.
	 * @return array<string, array>
	 */
	public function apply( array $lines, Decimal_Math $math ) {
		$out = array();

		foreach ( $lines as $key => $line ) {
			$subtotal = $math->non_negative( isset( $line['line_subtotal'] ) ? $line['line_subtotal'] : '0' );
			$type     = isset( $line['discount_type'] ) ? (string) $line['discount_type'] : 'none';
			$value    = isset( $line['discount_value'] ) && is_numeric( $line['discount_value'] )
				? $math->non_negative( $line['discount_value'] )
				: $math->normalize( '0' );

			$discount = $math->normalize( '0' );
			if ( 'percentage' === $type ) {
				$discount = $math->min( $math->percent_of( $subtotal, $value ), $subtotal );
			} elseif ( 'fixed' === $type ) {
				$discount = $math->min( $value, $subtotal );
			}

			$line['line_discount'] = $discount;
			$line['line_total']    = $math->non_negative( $math->sub( $subtotal, $discount ) );
			$out[ $key ]           = $line;
		}

		return $out;
	}

	/**
	 * {@inheritdoc}
	 */
	public function calculate( Bundle_Context $context, array $lines, Decimal_Math $math ) {
		$lines        = $this->apply( $lines, $math );
		$line_amounts = array();
		$subtotal     = '0';
		$discount     = '0';
		$total        = '0';

		foreach ( $lines as $key => $line ) {
			$pre                  = $math->non_negative( isset( $line['line_subtotal'] ) ? $line['line_subtotal'] : '0' );
			$line_discount        = $math->non_negative( isset( $line['line_discount'] ) ? $line['line_discount'] : '0' );
			$line_total           = $math->non_negative( isset( $line['line_total'] ) ? $line['line_total'] : $pre );
			$line_amounts[ $key ] = $line_total;
			$subtotal             = $math->add( $subtotal, $pre );
			$discount             = $math->add( $discount, $line_discount );
			$total                = $math->add( $total, $line_total );
		}

		return new Price_Result( $total, $subtotal, $discount, $line_amounts );
	}
}
