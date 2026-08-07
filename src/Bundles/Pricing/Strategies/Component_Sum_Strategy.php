<?php
/**
 * Sum-of-components pricing strategy.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Pricing\Strategies;

use OfferKit\Bundles\Domain\Bundle_Context;
use OfferKit\Bundles\Domain\Price_Result;
use OfferKit\Bundles\Pricing\Decimal_Math;

defined( 'ABSPATH' ) || exit;

/**
 * Totals equal the sum of (possibly per-item-discounted) line amounts.
 */
final class Component_Sum_Strategy implements Pricing_Strategy_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function get_id() {
		return 'component_sum';
	}

	/**
	 * {@inheritdoc}
	 */
	public function calculate( Bundle_Context $context, array $lines, Decimal_Math $math ) {
		$line_amounts = array();
		$subtotal     = '0';
		$total        = '0';

		foreach ( $lines as $key => $line ) {
			$pre    = $math->non_negative( isset( $line['line_subtotal'] ) ? $line['line_subtotal'] : '0' );
			$amount = isset( $line['line_total'] )
				? $math->non_negative( $line['line_total'] )
				: $pre;

			$line_amounts[ $key ] = $amount;
			$subtotal             = $math->add( $subtotal, $pre );
			$total                = $math->add( $total, $amount );
		}

		$discount = $math->non_negative( $math->sub( $subtotal, $total ) );

		return new Price_Result( $total, $subtotal, $discount, $line_amounts );
	}
}
