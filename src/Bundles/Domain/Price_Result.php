<?php
/**
 * Price calculation result value object.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Currency-friendly price totals and line amounts (numeric strings).
 */
final class Price_Result {

	/**
	 * Bundle total as a decimal string.
	 *
	 * @var string
	 */
	private $total;

	/**
	 * Subtotal before discounts as a decimal string.
	 *
	 * @var string
	 */
	private $subtotal;

	/**
	 * Discount total as a decimal string.
	 *
	 * @var string
	 */
	private $discount_total;

	/**
	 * Line amounts keyed for display / allocation.
	 *
	 * @var array<int|string, string>
	 */
	private $line_amounts;

	/**
	 * Optional currency code (empty until WC context is available).
	 *
	 * @var string
	 */
	private $currency;

	/**
	 * Constructor.
	 *
	 * @param string                    $total          Total amount.
	 * @param string                    $subtotal       Subtotal amount.
	 * @param string                    $discount_total Discount amount.
	 * @param array<int|string, string> $line_amounts   Per-line amounts.
	 * @param string                    $currency       Currency code.
	 */
	public function __construct(
		$total = '0.00',
		$subtotal = '0.00',
		$discount_total = '0.00',
		array $line_amounts = array(),
		$currency = ''
	) {
		$this->total          = self::normalize_amount( $total );
		$this->subtotal       = self::normalize_amount( $subtotal );
		$this->discount_total = self::normalize_amount( $discount_total );
		$this->line_amounts   = array_map( array( __CLASS__, 'normalize_amount' ), $line_amounts );
		$this->currency       = (string) $currency;
	}

	/**
	 * Zero / placeholder price result.
	 *
	 * @param string $currency Optional currency.
	 * @return self
	 */
	public static function zero( $currency = '' ) {
		return new self( '0.00', '0.00', '0.00', array(), $currency );
	}

	/**
	 * Bundle total.
	 *
	 * @return string
	 */
	public function get_total() {
		return $this->total;
	}

	/**
	 * Subtotal before discounts.
	 *
	 * @return string
	 */
	public function get_subtotal() {
		return $this->subtotal;
	}

	/**
	 * Discount total.
	 *
	 * @return string
	 */
	public function get_discount_total() {
		return $this->discount_total;
	}

	/**
	 * Line amounts.
	 *
	 * @return array<int|string, string>
	 */
	public function get_line_amounts() {
		return $this->line_amounts;
	}

	/**
	 * Currency code when set.
	 *
	 * @return string
	 */
	public function get_currency() {
		return $this->currency;
	}

	/**
	 * Normalize a money value to a currency-scale decimal string.
	 *
	 * Uses WooCommerce decimals when available; defaults to 2.
	 *
	 * @param mixed $amount Raw amount.
	 * @return string
	 */
	private static function normalize_amount( $amount ) {
		$decimals = function_exists( 'wc_get_price_decimals' )
			? max( 0, (int) wc_get_price_decimals() )
			: 2;

		if ( is_string( $amount ) && is_numeric( $amount ) ) {
			return number_format( (float) $amount, $decimals, '.', '' );
		}

		if ( is_int( $amount ) || is_float( $amount ) ) {
			return number_format( (float) $amount, $decimals, '.', '' );
		}

		return number_format( 0, $decimals, '.', '' );
	}
}
