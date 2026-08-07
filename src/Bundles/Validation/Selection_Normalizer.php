<?php
/**
 * Server-authoritative shopper selection normalization.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Validation;

defined( 'ABSPATH' ) || exit;

/**
 * Rebuilds shopper intent from saved configuration.
 *
 * The browser may choose an item, quantity, or unlocked variation. It may never
 * choose product IDs, prices, discounts, requirements, or quantity limits.
 */
final class Selection_Normalizer {

	/**
	 * Normalize a shopper selection.
	 *
	 * @param array $configuration Saved bundle configuration.
	 * @param array $requested     Untrusted request rows.
	 * @return array{items: array<int, array>, errors: array<string, string>}
	 */
	public function normalize( array $configuration, array $requested ) {
		$config_items = isset( $configuration['items'] ) && is_array( $configuration['items'] )
			? array_values( $configuration['items'] )
			: array();
		$type         = isset( $configuration['type'] ) ? (string) $configuration['type'] : 'fixed';
		$by_id        = array();
		$order        = array();

		foreach ( $config_items as $index => $configured ) {
			if ( ! is_array( $configured ) ) {
				continue;
			}
			$id = isset( $configured['id'] ) ? (string) $configured['id'] : 'item_' . $index;
			if ( '' === $id || isset( $by_id[ $id ] ) ) {
				continue;
			}
			$configured['id'] = $id;
			$by_id[ $id ]     = $configured;
			$order[]          = $id;
		}

		$errors          = array();
		$requested_by_id = array();
		foreach ( array_values( $requested ) as $index => $row ) {
			if ( ! is_array( $row ) ) {
				$errors[ 'selection.' . $index ] = $this->message( 'Invalid bundle selection.' );
				continue;
			}
			$id = isset( $row['id'] ) ? (string) $row['id'] : '';
			if ( '' === $id || ! isset( $by_id[ $id ] ) ) {
				$errors[ 'selection.' . $index ] = $this->message( 'This bundle selection is no longer available.' );
				continue;
			}
			if ( isset( $requested_by_id[ $id ] ) ) {
				$errors[ 'selection.' . $id ] = $this->message( 'A bundle item cannot be selected more than once.' );
				continue;
			}
			$requested_by_id[ $id ] = $row;
		}

		$items = array();
		foreach ( $order as $id ) {
			$configured = $by_id[ $id ];
			$required   = ! array_key_exists( 'required', $configured ) || ! empty( $configured['required'] );
			$row        = isset( $requested_by_id[ $id ] ) ? $requested_by_id[ $id ] : null;

			if ( null === $row ) {
				if ( ! $required && 'fixed' !== $type ) {
					continue;
				}
				$row = array();
			}

			$quantity = $this->normalize_quantity( $configured, $row, $type, $errors );
			if ( $quantity < 1 && ! $required ) {
				continue;
			}

			$variation_id = $this->normalize_variation( $configured, $row, $errors );
			$items[]      = array(
				'id'                      => $id,
				'productId'               => isset( $configured['productId'] ) ? max( 0, (int) $configured['productId'] ) : 0,
				'variationId'             => $variation_id,
				'required'                => $required,
				'quantity'                => $quantity,
				'defaultQuantity'         => isset( $configured['defaultQuantity'] ) ? (int) $configured['defaultQuantity'] : 1,
				'minimumQuantity'         => isset( $configured['minimumQuantity'] ) ? (int) $configured['minimumQuantity'] : 1,
				'maximumQuantity'         => isset( $configured['maximumQuantity'] ) ? (int) $configured['maximumQuantity'] : 1,
				'customerAdjustable'      => ! empty( $configured['customerAdjustable'] ),
				'shopperChoosesVariation' => ! empty( $configured['shopperChoosesVariation'] ),
				'discountType'            => isset( $configured['discountType'] ) ? (string) $configured['discountType'] : 'none',
				'discountValue'           => isset( $configured['discountValue'] ) && is_numeric( $configured['discountValue'] )
					? $configured['discountValue']
					: 0,
				'sortOrder'               => isset( $configured['sortOrder'] ) ? (int) $configured['sortOrder'] : 0,
			);
		}

		return array(
			'items'  => $items,
			'errors' => $errors,
		);
	}

	/**
	 * Normalize shopper quantity.
	 *
	 * @param array  $configured Saved item.
	 * @param array  $requested  Requested item.
	 * @param string $type       Offer type.
	 * @param array  $errors     Errors by reference.
	 * @return int
	 */
	private function normalize_quantity( array $configured, array $requested, $type, array &$errors ) {
		$id       = (string) $configured['id'];
		$required = ! array_key_exists( 'required', $configured ) || ! empty( $configured['required'] );
		$default  = isset( $configured['defaultQuantity'] ) ? max( 0, (int) $configured['defaultQuantity'] ) : 1;
		$minimum  = isset( $configured['minimumQuantity'] ) ? max( 0, (int) $configured['minimumQuantity'] ) : ( $required ? 1 : 0 );
		$maximum  = isset( $configured['maximumQuantity'] ) ? max( $minimum, (int) $configured['maximumQuantity'] ) : max( $minimum, 1 );

		$quantity = isset( $requested['quantity'] ) ? (int) $requested['quantity'] : $default;
		$extended = function_exists( 'apply_filters' )
			? apply_filters(
				'offerkit_normalize_extension_quantity',
				null,
				$quantity,
				$configured,
				$type
			)
			: null;
		if ( null !== $extended ) {
			return max( 0, (int) $extended );
		}

		if ( empty( $configured['customerAdjustable'] ) ) {
			return max( $required ? 1 : 0, $default );
		}

		if ( $quantity < $minimum || $quantity > $maximum ) {
			$errors[ 'selection.' . $id . '.quantity' ] = $this->message( 'Choose a quantity within the allowed range.' );
			return min( $maximum, max( $minimum, $default ) );
		}

		return $quantity;
	}

	/**
	 * Normalize an unlocked variation choice.
	 *
	 * @param array $configured Saved item.
	 * @param array $requested  Requested item.
	 * @param array $errors     Errors by reference.
	 * @return int
	 */
	private function normalize_variation( array $configured, array $requested, array &$errors ) {
		$id                   = (string) $configured['id'];
		$product_id           = isset( $configured['productId'] ) ? (int) $configured['productId'] : 0;
		$configured_variation = isset( $configured['variationId'] ) ? max( 0, (int) $configured['variationId'] ) : 0;

		if ( $configured_variation > 0 || empty( $configured['shopperChoosesVariation'] ) ) {
			return $configured_variation;
		}

		$variation_id = isset( $requested['variationId'] )
			? (int) $requested['variationId']
			: ( isset( $requested['variation_id'] ) ? (int) $requested['variation_id'] : 0 );
		if ( $variation_id < 1 ) {
			$errors[ 'selection.' . $id . '.variation' ] = $this->message( 'Choose a product option.' );
			return 0;
		}

		if ( function_exists( 'wc_get_product' ) ) {
			$variation = wc_get_product( $variation_id );
			$parent_id = $variation && method_exists( $variation, 'get_parent_id' ) ? (int) $variation->get_parent_id() : 0;
			if ( ! $variation || $parent_id !== $product_id ) {
				$errors[ 'selection.' . $id . '.variation' ] = $this->message( 'The selected product option is not valid for this offer.' );
				return 0;
			}
		}

		return $variation_id;
	}

	/**
	 * Translate a validation message when WordPress is available.
	 *
	 * @param string $message Message.
	 * @return string
	 */
	private function message( $message ) {
		return (string) $message;
	}
}
