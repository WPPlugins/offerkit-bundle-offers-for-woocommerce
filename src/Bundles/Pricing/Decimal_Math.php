<?php
/**
 * Decimal-safe money arithmetic for pricing.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Pricing;

defined( 'ABSPATH' ) || exit;

/**
 * String/decimal math using BCMath when available; otherwise careful float + round.
 *
 * Currency scale is injectable (defaults to WooCommerce decimals when present, else 2).
 */
final class Decimal_Math {

	/**
	 * Explicit decimal places, or null to resolve from the store on each use.
	 *
	 * @var int|null
	 */
	private $decimals;

	/**
	 * Whether BCMath extension is available.
	 *
	 * @var bool
	 */
	private $use_bcmath;

	/**
	 * Constructor.
	 *
	 * @param int|null $decimals Decimal places; null resolves via {@see resolve_decimals()}.
	 */
	public function __construct( $decimals = null ) {
		// Deliberately not resolved at construction: wc_get_price_decimals() may not exist
		// yet, and multi-currency switchers can change the scale mid-request.
		$this->decimals   = null === $decimals ? null : max( 0, (int) $decimals );
		$this->use_bcmath = extension_loaded( 'bcmath' );
	}

	/**
	 * Decimal places in effect right now.
	 *
	 * @return int
	 */
	private function decimals() {
		return null === $this->decimals ? self::resolve_decimals() : $this->decimals;
	}

	/**
	 * Resolve currency decimal places (WC-compatible default).
	 *
	 * @return int
	 */
	public static function resolve_decimals() {
		if ( function_exists( 'wc_get_price_decimals' ) ) {
			return max( 0, (int) wc_get_price_decimals() );
		}

		return 2;
	}

	/**
	 * Format an amount as a decimal string at the store's currency scale.
	 *
	 * Use this instead of `number_format( $x, 2, '.', '' )` anywhere a monetary
	 * value is serialised. Hardcoding two decimals truncates three-decimal
	 * currencies (BHD, KWD, OMR, TND, JOD) and invents cents for zero-decimal
	 * ones (JPY, KRW, VND, CLP, ISK).
	 *
	 * @param mixed $amount Amount.
	 * @return string
	 */
	public static function money( $amount ) {
		$value = is_numeric( $amount ) ? (float) $amount : 0.0;

		return number_format( $value, self::resolve_decimals(), '.', '' );
	}

	/**
	 * Decimal places used by this instance.
	 *
	 * @return int
	 */
	public function get_decimals() {
		return $this->decimals();
	}

	/**
	 * Normalize an amount to a decimal string at the configured scale.
	 *
	 * @param mixed $amount Raw amount.
	 * @return string
	 */
	public function normalize( $amount ) {
		if ( null === $amount || '' === $amount ) {
			return $this->format( '0' );
		}

		if ( is_string( $amount ) ) {
			$amount = trim( $amount );
		}

		if ( ! is_numeric( $amount ) ) {
			return $this->format( '0' );
		}

		return $this->format( (string) $amount );
	}

	/**
	 * Add two amounts.
	 *
	 * @param mixed $a First.
	 * @param mixed $b Second.
	 * @return string
	 */
	public function add( $a, $b ) {
		$a = $this->normalize( $a );
		$b = $this->normalize( $b );

		if ( $this->use_bcmath ) {
			return $this->format( bcadd( $a, $b, $this->decimals() + 4 ) );
		}

		return $this->format( (string) ( (float) $a + (float) $b ) );
	}

	/**
	 * Subtract $b from $a.
	 *
	 * @param mixed $a Minuend.
	 * @param mixed $b Subtrahend.
	 * @return string
	 */
	public function sub( $a, $b ) {
		$a = $this->normalize( $a );
		$b = $this->normalize( $b );

		if ( $this->use_bcmath ) {
			return $this->format( bcsub( $a, $b, $this->decimals() + 4 ) );
		}

		return $this->format( (string) ( (float) $a - (float) $b ) );
	}

	/**
	 * Multiply two amounts.
	 *
	 * @param mixed $a First.
	 * @param mixed $b Second.
	 * @return string
	 */
	public function mul( $a, $b ) {
		$a = $this->normalize( $a );
		$b = $this->normalize( $b );

		if ( $this->use_bcmath ) {
			return $this->format( bcmul( $a, $b, $this->decimals() + 4 ) );
		}

		return $this->format( (string) ( (float) $a * (float) $b ) );
	}

	/**
	 * Divide $a by $b. Returns "0" when divisor is zero.
	 *
	 * @param mixed $a Dividend.
	 * @param mixed $b Divisor.
	 * @return string
	 */
	public function div( $a, $b ) {
		$a = $this->normalize( $a );
		$b = $this->normalize( $b );

		if ( 0 === $this->compare( $b, '0' ) ) {
			return $this->format( '0' );
		}

		if ( $this->use_bcmath ) {
			return $this->format( bcdiv( $a, $b, $this->decimals() + 4 ) );
		}

		return $this->format( (string) ( (float) $a / (float) $b ) );
	}

	/**
	 * Percentage of an amount: amount * (percent / 100).
	 *
	 * @param mixed $amount  Base amount.
	 * @param mixed $percent Percent value (e.g. 10 for 10%).
	 * @return string
	 */
	public function percent_of( $amount, $percent ) {
		return $this->div( $this->mul( $amount, $percent ), '100' );
	}

	/**
	 * Clamp amount to be >= 0.
	 *
	 * @param mixed $amount Amount.
	 * @return string
	 */
	public function non_negative( $amount ) {
		$amount = $this->normalize( $amount );
		if ( $this->compare( $amount, '0' ) < 0 ) {
			return $this->format( '0' );
		}

		return $amount;
	}

	/**
	 * Minimum of two amounts.
	 *
	 * @param mixed $a First.
	 * @param mixed $b Second.
	 * @return string
	 */
	public function min( $a, $b ) {
		return $this->compare( $a, $b ) <= 0 ? $this->normalize( $a ) : $this->normalize( $b );
	}

	/**
	 * Compare two amounts: -1, 0, or 1.
	 *
	 * @param mixed $a First.
	 * @param mixed $b Second.
	 * @return int
	 */
	public function compare( $a, $b ) {
		$a = $this->normalize( $a );
		$b = $this->normalize( $b );

		if ( $this->use_bcmath ) {
			return (int) bccomp( $a, $b, $this->decimals() );
		}

		$af = (float) $a;
		$bf = (float) $b;
		if ( abs( $af - $bf ) < ( 0.5 * pow( 10, -$this->decimals() ) ) ) {
			return 0;
		}

		return $af < $bf ? -1 : 1;
	}

	/**
	 * Allocate a total across bases proportionally.
	 *
	 * Cumulative rounding keeps fractional shares in the calculation so the
	 * sum of allocated parts equals $total exactly at the configured scale.
	 *
	 * @param string                   $total Total to allocate (already non-negative).
	 * @param array<int|string, mixed> $bases Weights keyed like the result.
	 * @return array<int|string, string>
	 */
	public function allocate_proportionally( $total, array $bases ) {
		$total = $this->non_negative( $total );
		$sum   = '0';
		foreach ( $bases as $base ) {
			$sum = $this->add( $sum, $this->non_negative( $base ) );
		}

		$keys   = array_keys( $bases );
		$result = array();
		foreach ( $keys as $key ) {
			$result[ $key ] = $this->format( '0' );
		}

		if ( 0 === $this->compare( $sum, '0' ) || empty( $keys ) ) {
			return $result;
		}

		// Round cumulative amounts, never the weight. Rounding 60/104 to
		// 0.58 before applying a discount changes a $9.00 share to $9.05.
		$allocated = '0';
		$running   = '0';
		foreach ( $bases as $key => $base ) {
			$running = $this->add( $running, $this->non_negative( $base ) );
			if ( 0 === $this->compare( $running, $sum ) ) {
				$target = $total;
			} elseif ( $this->use_bcmath ) {
				$target = $this->format( bcdiv( bcmul( $total, $running, 2 * $this->decimals() ), $sum, $this->decimals() + 4 ) );
			} else {
				$target = $this->format( (float) $total * (float) $running / (float) $sum );
			}
			$result[ $key ] = $this->sub( $target, $allocated );
			$allocated      = $target;
		}

		return $result;
	}

	/**
	 * Format a numeric string to the configured scale (round half up).
	 *
	 * @param string $amount Amount string.
	 * @return string
	 */
	private function format( $amount ) {
		$amount = (string) $amount;

		if ( $this->use_bcmath ) {
			$negative = ( strlen( $amount ) > 0 && '-' === $amount[0] );
			$abs      = $negative ? ltrim( $amount, '-' ) : $amount;
			$half     = ( 0 === $this->decimals() )
				? '0.5'
				: ( '0.' . str_repeat( '0', $this->decimals() ) . '5' );
			$rounded  = bcadd( $abs, $half, $this->decimals() );

			if ( 0 === $this->decimals() ) {
				$out = $rounded;
			} elseif ( false === strpos( $rounded, '.' ) ) {
				$out = $rounded . '.' . str_repeat( '0', $this->decimals() );
			} else {
				list( $int, $frac ) = explode( '.', $rounded, 2 );
				$out                = $int . '.' . str_pad( $frac, $this->decimals(), '0' );
			}

			if ( $negative && '0' !== ltrim( str_replace( '.', '', $out ), '0' ) ) {
				return '-' . $out;
			}

			return $out;
		}

		return number_format( (float) $amount, $this->decimals(), '.', '' );
	}
}
