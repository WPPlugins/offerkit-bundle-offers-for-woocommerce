<?php
/**
 * WordPress post meta store.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Repository;

use OfferKit\Bundles\Contracts\Meta_Store_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Adapts get_post_meta / update_post_meta / delete_post_meta.
 */
final class Wp_Meta_Store implements Meta_Store_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function get( $product_id, $key, $fallback = null ) {
		$product_id = (int) $product_id;
		if ( $product_id < 1 || ! function_exists( 'get_post_meta' ) ) {
			return $fallback;
		}

		$value = get_post_meta( $product_id, $key, true );

		if ( false === $value || '' === $value || null === $value ) {
			return $fallback;
		}

		return $value;
	}

	/**
	 * {@inheritdoc}
	 */
	public function update( $product_id, $key, $value ) {
		$product_id = (int) $product_id;
		if ( $product_id < 1 || ! function_exists( 'update_post_meta' ) ) {
			return false;
		}

		return false !== update_post_meta( $product_id, $key, $value );
	}

	/**
	 * {@inheritdoc}
	 */
	public function delete( $product_id, $key ) {
		$product_id = (int) $product_id;
		if ( $product_id < 1 || ! function_exists( 'delete_post_meta' ) ) {
			return false;
		}

		return (bool) delete_post_meta( $product_id, $key );
	}
}
