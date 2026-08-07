<?php
/**
 * WooCommerce-backed stock lookup.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Inventory;

defined( 'ABSPATH' ) || exit;

/**
 * Uses wc_get_product() when available; permissive fallbacks without WC.
 */
final class WooCommerce_Stock_Lookup implements Stock_Lookup_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function get_stock_quantity( $product_id, $variation_id = 0 ) {
		$product = $this->get_product( (int) $product_id, (int) $variation_id );
		if ( ! $product ) {
			return null;
		}

		if ( method_exists( $product, 'managing_stock' ) && ! $product->managing_stock() ) {
			return null;
		}

		if ( ! method_exists( $product, 'get_stock_quantity' ) ) {
			return null;
		}

		$qty = $product->get_stock_quantity();
		if ( null === $qty || '' === $qty ) {
			return null;
		}

		return (int) $qty;
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_in_stock( $product_id, $variation_id = 0 ) {
		$product = $this->get_product( (int) $product_id, (int) $variation_id );
		if ( ! $product ) {
			// Without WC, skip hard failures (same spirit as configuration checks).
			return ! function_exists( 'wc_get_product' );
		}

		if ( method_exists( $product, 'is_in_stock' ) ) {
			return (bool) $product->is_in_stock();
		}

		return true;
	}

	/**
	 * {@inheritdoc}
	 */
	public function backorders_allowed( $product_id, $variation_id = 0 ) {
		$product = $this->get_product( (int) $product_id, (int) $variation_id );
		if ( ! $product ) {
			return false;
		}

		if ( method_exists( $product, 'backorders_allowed' ) ) {
			return (bool) $product->backorders_allowed();
		}

		return false;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_stock_status( $product_id, $variation_id = 0 ) {
		$product = $this->get_product( (int) $product_id, (int) $variation_id );
		if ( ! $product ) {
			return function_exists( 'wc_get_product' ) ? 'outofstock' : 'instock';
		}

		if ( method_exists( $product, 'get_stock_status' ) ) {
			$status = (string) $product->get_stock_status();
			if ( '' !== $status ) {
				return $status;
			}
		}

		return $this->is_in_stock( $product_id, $variation_id ) ? 'instock' : 'outofstock';
	}

	/**
	 * {@inheritdoc}
	 */
	public function product_exists( $product_id, $variation_id = 0 ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return true;
		}

		return null !== $this->get_product( (int) $product_id, (int) $variation_id );
	}

	/**
	 * Load WC product, preferring variation when provided.
	 *
	 * @param int $product_id   Product ID.
	 * @param int $variation_id Variation ID.
	 * @return object|null
	 */
	private function get_product( $product_id, $variation_id ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$lookup_id = $variation_id > 0 ? $variation_id : $product_id;
		if ( $lookup_id < 1 ) {
			return null;
		}

		$product = wc_get_product( $lookup_id );
		if ( ! $product ) {
			return null;
		}

		return $product;
	}
}
