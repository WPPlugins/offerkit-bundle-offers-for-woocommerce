<?php
/**
 * CSS value validation for inline style attributes.
 *
 * @package OfferKit
 */

namespace OfferKit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Validates values before they are concatenated into a `style` attribute.
 *
 * `esc_attr()` stops a value breaking *out* of the attribute, but it does not
 * stop a value adding extra declarations *inside* it: a colour of
 * `red;background-image:url(https://example.com/beacon.png)` survives escaping
 * intact and still renders. Offer colours are merchant-supplied and travel
 * through JSON/CSV import and the wizard's `config` payload, so every value is
 * checked against a format allowlist before it reaches the attribute.
 */
final class Css {

	/**
	 * Keywords accepted in place of an explicit colour value.
	 *
	 * @var string[]
	 */
	const COLOR_KEYWORDS = array( 'transparent', 'inherit', 'initial', 'unset', 'currentcolor' );

	/**
	 * Validate a CSS colour value.
	 *
	 * Accepts hex (3/4/6/8 digit), rgb()/rgba()/hsl()/hsla() with numeric
	 * arguments, plain CSS colour keywords, and the keywords above. Anything
	 * else — including any value carrying `;`, `:`, `url(`, or an expression —
	 * is rejected and the caller falls back to its default.
	 *
	 * @param mixed $value Raw colour value.
	 * @return string Validated colour, or '' when the value is not a colour.
	 */
	public static function color( $value ) {
		if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
			return '';
		}

		$value = trim( (string) $value );
		if ( '' === $value || strlen( $value ) > 64 ) {
			return '';
		}

		if ( in_array( strtolower( $value ), self::COLOR_KEYWORDS, true ) ) {
			return $value;
		}

		if ( preg_match( '/\A#(?:[0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})\z/', $value ) ) {
			return $value;
		}

		if ( preg_match( '/\A(?:rgba?|hsla?)\(\s*[0-9.,%\/\s-]+\s*\)\z/i', $value ) ) {
			return $value;
		}

		// Bare CSS keywords: letters only, so they carry no separator or function call.
		if ( preg_match( '/\A[a-zA-Z]{3,20}\z/', $value ) ) {
			return $value;
		}

		return '';
	}

	/**
	 * Build an inline style attribute value from validated declarations.
	 *
	 * Property names are restricted to custom properties and plain CSS
	 * identifiers; empty values are skipped so a rejected colour leaves the
	 * stylesheet default in place rather than emitting `prop:;`.
	 *
	 * @param array<string, string> $declarations Property => already-validated value.
	 * @return string Declaration list, or '' when nothing is valid.
	 */
	public static function inline_style( array $declarations ) {
		$out = '';

		foreach ( $declarations as $property => $value ) {
			if ( ! is_string( $property ) || ! preg_match( '/\A(?:--[a-zA-Z0-9_-]+|[a-z-]{2,40})\z/', $property ) ) {
				continue;
			}

			$value = is_string( $value ) || is_numeric( $value ) ? trim( (string) $value ) : '';
			if ( '' === $value ) {
				continue;
			}

			$out .= $property . ':' . $value . ';';
		}

		return $out;
	}

	/**
	 * Validate a CSS length in pixels, clamped to a sane range.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Maximum permitted pixels.
	 * @return string Length such as `16px`.
	 */
	public static function px( $value, $max = 64 ) {
		$px = is_numeric( $value ) ? (int) $value : 0;

		return max( 0, min( (int) $max, $px ) ) . 'px';
	}
}
