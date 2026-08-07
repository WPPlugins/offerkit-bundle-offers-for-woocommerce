<?php
/**
 * In-memory meta store for unit tests.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Repository;

use OfferKit\Bundles\Contracts\Meta_Store_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Array-backed meta store (no WordPress required).
 */
final class In_Memory_Meta_Store implements Meta_Store_Interface {

	/**
	 * Meta keyed by product_id => key => value.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $data = array();

	/**
	 * {@inheritdoc}
	 */
	public function get( $product_id, $key, $fallback = null ) {
		$product_id = (int) $product_id;
		$key        = (string) $key;

		if ( ! isset( $this->data[ $product_id ] ) || ! array_key_exists( $key, $this->data[ $product_id ] ) ) {
			return $fallback;
		}

		return $this->data[ $product_id ][ $key ];
	}

	/**
	 * {@inheritdoc}
	 */
	public function update( $product_id, $key, $value ) {
		$product_id = (int) $product_id;
		$key        = (string) $key;

		if ( ! isset( $this->data[ $product_id ] ) ) {
			$this->data[ $product_id ] = array();
		}

		$this->data[ $product_id ][ $key ] = $value;

		return true;
	}

	/**
	 * {@inheritdoc}
	 */
	public function delete( $product_id, $key ) {
		$product_id = (int) $product_id;
		$key        = (string) $key;

		if ( ! isset( $this->data[ $product_id ][ $key ] ) ) {
			return false;
		}

		unset( $this->data[ $product_id ][ $key ] );

		return true;
	}
}
