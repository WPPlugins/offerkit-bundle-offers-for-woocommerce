<?php
/**
 * In-memory stock lookup for unit tests.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Inventory;

defined( 'ABSPATH' ) || exit;

/**
 * Configurable stock map keyed by "productId" or "productId:variationId".
 */
final class Fake_Stock_Lookup implements Stock_Lookup_Interface {

	/**
	 * Stock quantity map (null = not managed).
	 *
	 * @var array<string, int|null>
	 */
	private $quantities;

	/**
	 * In-stock flags.
	 *
	 * @var array<string, bool>
	 */
	private $in_stock;

	/**
	 * Backorder flags.
	 *
	 * @var array<string, bool>
	 */
	private $backorders;

	/**
	 * Existence flags (default true when quantity/in_stock configured).
	 *
	 * @var array<string, bool>
	 */
	private $exists;

	/**
	 * Constructor.
	 *
	 * Each product entry may be an int stock qty, null (unlimited), or an array:
	 * `[ 'qty' => int|null, 'in_stock' => bool, 'backorders' => bool, 'exists' => bool ]`.
	 *
	 * @param array<string|int, mixed> $products Keys as "productId" or "productId:variationId".
	 */
	public function __construct( array $products = array() ) {
		$this->quantities = array();
		$this->in_stock   = array();
		$this->backorders = array();
		$this->exists     = array();

		foreach ( $products as $key => $value ) {
			$map_key = (string) $key;

			if ( is_array( $value ) ) {
				$this->quantities[ $map_key ] = array_key_exists( 'qty', $value )
					? ( null === $value['qty'] ? null : (int) $value['qty'] )
					: null;
				$this->in_stock[ $map_key ]   = array_key_exists( 'in_stock', $value )
					? (bool) $value['in_stock']
					: ( null === $this->quantities[ $map_key ] || $this->quantities[ $map_key ] > 0 );
				$this->backorders[ $map_key ] = ! empty( $value['backorders'] );
				$this->exists[ $map_key ]     = array_key_exists( 'exists', $value )
					? (bool) $value['exists']
					: true;
				continue;
			}

			if ( null === $value ) {
				$this->quantities[ $map_key ] = null;
				$this->in_stock[ $map_key ]   = true;
				$this->backorders[ $map_key ] = false;
				$this->exists[ $map_key ]     = true;
				continue;
			}

			$qty                          = (int) $value;
			$this->quantities[ $map_key ] = $qty;
			$this->in_stock[ $map_key ]   = $qty > 0;
			$this->backorders[ $map_key ] = false;
			$this->exists[ $map_key ]     = true;
		}
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_stock_quantity( $product_id, $variation_id = 0 ) {
		$key = $this->resolve_key( (int) $product_id, (int) $variation_id );
		if ( null === $key ) {
			return null;
		}

		return $this->quantities[ $key ];
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_in_stock( $product_id, $variation_id = 0 ) {
		$key = $this->resolve_key( (int) $product_id, (int) $variation_id );
		if ( null === $key ) {
			return false;
		}

		return ! empty( $this->in_stock[ $key ] );
	}

	/**
	 * {@inheritdoc}
	 */
	public function backorders_allowed( $product_id, $variation_id = 0 ) {
		$key = $this->resolve_key( (int) $product_id, (int) $variation_id );
		if ( null === $key ) {
			return false;
		}

		return ! empty( $this->backorders[ $key ] );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_stock_status( $product_id, $variation_id = 0 ) {
		$key = $this->resolve_key( (int) $product_id, (int) $variation_id );
		if ( null === $key ) {
			return 'outofstock';
		}
		if ( ! empty( $this->in_stock[ $key ] ) ) {
			return 'instock';
		}
		if ( ! empty( $this->backorders[ $key ] ) ) {
			return 'onbackorder';
		}
		return 'outofstock';
	}

	/**
	 * {@inheritdoc}
	 */
	public function product_exists( $product_id, $variation_id = 0 ) {
		$key = $this->resolve_key( (int) $product_id, (int) $variation_id );
		if ( null === $key ) {
			return false;
		}

		return ! empty( $this->exists[ $key ] );
	}

	/**
	 * Prefer variation-specific key, then product key.
	 *
	 * @param int $product_id   Product ID.
	 * @param int $variation_id Variation ID.
	 * @return string|null
	 */
	private function resolve_key( $product_id, $variation_id ) {
		if ( $variation_id > 0 ) {
			$full = $product_id . ':' . $variation_id;
			if ( array_key_exists( $full, $this->exists ) || array_key_exists( $full, $this->quantities ) ) {
				return $full;
			}
		}

		$simple = (string) $product_id;
		if ( array_key_exists( $simple, $this->exists ) || array_key_exists( $simple, $this->quantities ) ) {
			return $simple;
		}

		return null;
	}
}
