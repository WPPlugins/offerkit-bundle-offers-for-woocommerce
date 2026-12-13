<?php
/**
 * Consistent storefront and live preview amounts.
 *
 * @package OfferKit
 */

namespace OfferKit\Storefront;

defined( 'ABSPATH' ) || exit;

/** Shared tax display for the initial render and price changes. */
final class Price_Display {
	/**
	 * Apply this bundle's Tax display override ('incl'/'excl') to a raw amount.
	 * 'inherit' (the default) leaves the amount untouched — WooCommerce's
	 * normal shop-wide tax display behaviour already applies to raw prices.
	 *
	 * @param float $amount Amount before any tax adjustment.
	 * @param object|null $product Bundle product.
	 * @param string $mode Display mode.
	 * @return float
	 */
	public static function for_display( $amount, $product, $mode ) {
		if ( ! $product || ! in_array( $mode, array( 'incl', 'excl' ), true ) ) {
			return $amount;
		}

		if ( 'incl' === $mode && function_exists( 'wc_get_price_including_tax' ) ) {
			return (float) wc_get_price_including_tax( $product, array( 'price' => $amount ) );
		}

		if ( 'excl' === $mode && function_exists( 'wc_get_price_excluding_tax' ) ) {
			return (float) wc_get_price_excluding_tax( $product, array( 'price' => $amount ) );
		}

		return $amount;
	}
}
