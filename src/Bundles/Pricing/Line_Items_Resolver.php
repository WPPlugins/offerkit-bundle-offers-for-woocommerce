<?php
/**
 * Resolve priced component lines from a bundle context.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Pricing;

use OfferKit\Bundles\Domain\Bundle_Context;

defined( 'ABSPATH' ) || exit;

/**
 * Builds deterministic line rows (unit price × quantity) from selected/config items.
 *
 * Never trusts client-supplied prices or product IDs. Selected rows carry only
 * normalized shopper intent; product and discount metadata comes from config.
 */
final class Line_Items_Resolver {

	/**
	 * Price lookup fallback.
	 *
	 * @var Price_Lookup_Interface
	 */
	private $price_lookup;

	/**
	 * Math helper.
	 *
	 * @var Decimal_Math
	 */
	private $math;

	/**
	 * Constructor.
	 *
	 * @param Price_Lookup_Interface $price_lookup Price lookup.
	 * @param Decimal_Math|null      $math         Math helper.
	 */
	public function __construct( Price_Lookup_Interface $price_lookup, ?Decimal_Math $math = null ) {
		$this->price_lookup = $price_lookup;
		$this->math         = null !== $math ? $math : new Decimal_Math();
	}

	/**
	 * Resolve priced lines keyed by stable item id / index.
	 *
	 * Each line:
	 * - id, product_id, variation_id, quantity
	 * - unit_price, line_subtotal (pre item-discount)
	 * - discount_type, discount_value (from config item when matched)
	 *
	 * @param Bundle_Context $context Context.
	 * @return array<string, array>
	 */
	public function resolve( Bundle_Context $context ) {
		$config       = $context->get_configuration();
		$config_items = ( isset( $config['items'] ) && is_array( $config['items'] ) ) ? $config['items'] : array();
		$config_by_id = array();
		foreach ( $config_items as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = isset( $row['id'] ) ? (string) $row['id'] : '';
			if ( '' !== $id ) {
				$config_by_id[ $id ] = $row;
			}
		}

		$sources = ! empty( $context->get_selected_items() )
			? $context->get_selected_items()
			: $config_items;

		$quantities = $context->get_quantities();
		$lines      = array();
		$index      = 0;

		foreach ( $sources as $key => $item ) {
			if ( ! is_array( $item ) ) {
				++$index;
				continue;
			}

			$line_id = $this->resolve_line_id( $item, $key, $index );
			if ( ! isset( $config_by_id[ $line_id ] ) ) {
				++$index;
				continue;
			}
			$meta = $config_by_id[ $line_id ];

			$product_id   = isset( $meta['productId'] ) ? (int) $meta['productId'] : 0;
			$variation_id = isset( $meta['variationId'] ) ? (int) $meta['variationId'] : 0;
			if ( $variation_id < 1 && ! empty( $meta['shopperChoosesVariation'] ) ) {
				$variation_id = (int) ( isset( $item['variationId'] ) ? $item['variationId'] : ( isset( $item['variation_id'] ) ? $item['variation_id'] : 0 ) );
			}

			$qty = $this->resolve_quantity( $item, $meta, $line_id, $product_id, $quantities );

			$unit_price = $this->resolve_unit_price( $item, $product_id, $variation_id );
			$unit_price = $this->math->non_negative( $unit_price );

			$discount_type  = isset( $meta['discountType'] ) ? (string) $meta['discountType'] : 'none';
			$discount_value = isset( $meta['discountValue'] ) && is_numeric( $meta['discountValue'] )
				? $meta['discountValue']
				: 0;

			$lines[ $line_id ] = array(
				'id'             => $line_id,
				'product_id'     => $product_id,
				'variation_id'   => $variation_id,
				'quantity'       => $qty,
				'unit_price'     => $unit_price,
				'line_subtotal'  => $this->math->mul( $unit_price, (string) $qty ),
				'discount_type'  => $discount_type,
				'discount_value' => $discount_value,
			);

			++$index;
		}

		return $lines;
	}

	/**
	 * @param array      $item         Selected/config item.
	 * @param int|string $key          Source key.
	 * @param int        $index        Fallback index.
	 * @return string
	 */
	private function resolve_line_id( array $item, $key, $index ) {
		if ( isset( $item['id'] ) && '' !== (string) $item['id'] ) {
			return (string) $item['id'];
		}

		if ( is_string( $key ) && '' !== $key && ! is_numeric( $key ) ) {
			return $key;
		}

		return 'item_' . (int) $index;
	}

	/**
	 * @param array                  $item       Selected item.
	 * @param array                  $meta       Config meta row.
	 * @param string                 $line_id    Line id.
	 * @param int                    $product_id Product id.
	 * @param array<int|string, int> $quantities Context quantities.
	 * @return int
	 */
	private function resolve_quantity( array $item, array $meta, $line_id, $product_id, array $quantities ) {
		if ( isset( $quantities[ $line_id ] ) ) {
			return max( 0, (int) $quantities[ $line_id ] );
		}
		if ( $product_id > 0 && isset( $quantities[ $product_id ] ) ) {
			return max( 0, (int) $quantities[ $product_id ] );
		}
		if ( isset( $item['quantity'] ) ) {
			return max( 0, (int) $item['quantity'] );
		}
		if ( isset( $item['defaultQuantity'] ) ) {
			return max( 0, (int) $item['defaultQuantity'] );
		}
		if ( isset( $meta['defaultQuantity'] ) ) {
			return max( 0, (int) $meta['defaultQuantity'] );
		}

		return 1;
	}

	/**
	 * Resolve the live WooCommerce unit price.
	 *
	 * @param array $item         Item row.
	 * @param int   $product_id   Product ID.
	 * @param int   $variation_id Variation ID.
	 * @return string
	 */
	private function resolve_unit_price( array $item, $product_id, $variation_id ) {
		return $this->price_lookup->get_unit_price( $product_id, $variation_id, $item );
	}
}
