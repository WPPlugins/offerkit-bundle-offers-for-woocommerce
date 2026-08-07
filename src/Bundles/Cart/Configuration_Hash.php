<?php
/**
 * Deterministic configuration hash for cart integrity.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Cart;

use OfferKit\Bundles\Domain\Bundle_Context;

defined( 'ABSPATH' ) || exit;

/**
 * Builds a stable hash from validated server-side configuration + quantities.
 *
 * Never includes client-supplied prices or totals.
 */
final class Configuration_Hash {

	/**
	 * Compute a deterministic SHA-256 hash for the bundle selection.
	 *
	 * @param Bundle_Context $context Bundle context (server-loaded config + selection).
	 * @return string Hex digest.
	 */
	public static function compute( Bundle_Context $context ) {
		$payload = self::canonicalize( $context );

		if ( function_exists( 'wp_json_encode' ) ) {
			$json = wp_json_encode( $payload );
		} else {
			$json = null;
		}

		if ( ! is_string( $json ) || '' === $json ) {
			$json = self::fallback_json( $payload );
		}

		return hash( 'sha256', $json );
	}

	/**
	 * Whether a stored hash matches the current context.
	 *
	 * @param Bundle_Context $context Bundle context.
	 * @param string         $hash    Stored hash.
	 * @return bool
	 */
	public static function matches( Bundle_Context $context, $hash ) {
		$stored = is_string( $hash ) ? strtolower( trim( $hash ) ) : '';
		if ( '' === $stored ) {
			return false;
		}

		return hash_equals( self::compute( $context ), $stored );
	}

	/**
	 * Build a canonical array for hashing (sorted keys, no prices).
	 *
	 * @param Bundle_Context $context Context.
	 * @return array
	 */
	public static function canonicalize( Bundle_Context $context ) {
		$config = $context->get_configuration();
		$items  = ( isset( $config['items'] ) && is_array( $config['items'] ) ) ? $config['items'] : array();

		$canonical_items = array();
		foreach ( $items as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$id = isset( $row['id'] ) ? (string) $row['id'] : '';
			if ( '' === $id ) {
				continue;
			}

			$canonical_items[ $id ] = array(
				'id'          => $id,
				'productId'   => (int) ( isset( $row['productId'] ) ? $row['productId'] : ( isset( $row['product_id'] ) ? $row['product_id'] : 0 ) ),
				'variationId' => (int) ( isset( $row['variationId'] ) ? $row['variationId'] : ( isset( $row['variation_id'] ) ? $row['variation_id'] : 0 ) ),
				'required'    => ! empty( $row['required'] ),
				'min'         => (int) ( isset( $row['minimumQuantity'] ) ? $row['minimumQuantity'] : ( isset( $row['defaultQuantity'] ) ? $row['defaultQuantity'] : 1 ) ),
				'max'         => (int) ( isset( $row['maximumQuantity'] ) ? $row['maximumQuantity'] : 0 ),
			);
		}
		ksort( $canonical_items );

		$selected = self::canonicalize_selected( $context );
		$qtys     = $context->get_quantities();
		if ( ! is_array( $qtys ) ) {
			$qtys = array();
		}
		// Default bundle qty to 1 so ATC hashes match cart checks that omit quantities.
		if ( ! isset( $qtys['bundle'] ) || ! is_numeric( $qtys['bundle'] ) ) {
			$qtys['bundle'] = 1;
		} else {
			$qtys['bundle'] = max( 1, (int) $qtys['bundle'] );
		}
		ksort( $qtys );
		$qty_out = array();
		foreach ( $qtys as $key => $value ) {
			$qty_out[ (string) $key ] = (int) $value;
		}

		$type           = isset( $config['type'] ) ? (string) $config['type'] : '';
		$pricing_method = '';
		if ( isset( $config['pricing'] ) && is_array( $config['pricing'] ) && isset( $config['pricing']['method'] ) ) {
			$pricing_method = (string) $config['pricing']['method'];
		}

		return array(
			'product_id'     => (int) $context->get_product_id(),
			'type'           => $type,
			'pricing_method' => $pricing_method,
			'items'          => array_values( $canonical_items ),
			'selected'       => $selected,
			'quantities'     => $qty_out,
		);
	}

	/**
	 * Canonical selected items (ids + product/variation + qty only).
	 *
	 * @param Bundle_Context $context Context.
	 * @return array<int, array>
	 */
	private static function canonicalize_selected( Bundle_Context $context ) {
		$selected = $context->get_selected_items();
		if ( empty( $selected ) ) {
			$config   = $context->get_configuration();
			$selected = ( isset( $config['items'] ) && is_array( $config['items'] ) ) ? $config['items'] : array();
		}

		$out   = array();
		$index = 0;
		foreach ( $selected as $key => $row ) {
			if ( ! is_array( $row ) ) {
				++$index;
				continue;
			}

			$id  = isset( $row['id'] ) ? (string) $row['id'] : ( is_string( $key ) ? $key : (string) $index );
			$qty = 1;
			if ( isset( $row['quantity'] ) && is_numeric( $row['quantity'] ) ) {
				$qty = max( 1, (int) $row['quantity'] );
			} elseif ( isset( $row['defaultQuantity'] ) && is_numeric( $row['defaultQuantity'] ) ) {
				$qty = max( 1, (int) $row['defaultQuantity'] );
			}

			$out[] = array(
				'id'          => $id,
				'productId'   => (int) ( isset( $row['productId'] ) ? $row['productId'] : ( isset( $row['product_id'] ) ? $row['product_id'] : 0 ) ),
				'variationId' => (int) ( isset( $row['variationId'] ) ? $row['variationId'] : ( isset( $row['variation_id'] ) ? $row['variation_id'] : 0 ) ),
				'quantity'    => $qty,
			);
			++$index;
		}

		usort(
			$out,
			static function ( $a, $b ) {
				return strcmp( (string) $a['id'], (string) $b['id'] );
			}
		);

		return $out;
	}

	/**
	 * Fallback JSON encoder when wp_json_encode is unavailable.
	 *
	 * @param array $payload Payload.
	 * @return string
	 */
	private static function fallback_json( array $payload ) {
		$encoded = json_encode( $payload ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This method is used only when wp_json_encode() is unavailable.
		return is_string( $encoded ) ? $encoded : '';
	}
}
