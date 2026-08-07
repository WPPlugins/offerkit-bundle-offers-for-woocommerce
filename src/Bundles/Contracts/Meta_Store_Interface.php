<?php
/**
 * Product meta persistence abstraction.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Read/write post meta without coupling domain code to WordPress globals.
 */
interface Meta_Store_Interface {

	/**
	 * Get a single meta value.
	 *
	 * @param int    $product_id Product post ID.
	 * @param string $key        Meta key.
	 * @param mixed  $fallback   Default when missing.
	 * @return mixed
	 */
	public function get( $product_id, $key, $fallback = null );

	/**
	 * Update a meta value (arrays stored as arrays; no manual serialize).
	 *
	 * @param int    $product_id Product post ID.
	 * @param string $key        Meta key.
	 * @param mixed  $value      Meta value.
	 * @return bool
	 */
	public function update( $product_id, $key, $value );

	/**
	 * Delete a meta key.
	 *
	 * @param int    $product_id Product post ID.
	 * @param string $key        Meta key.
	 * @return bool
	 */
	public function delete( $product_id, $key );
}
