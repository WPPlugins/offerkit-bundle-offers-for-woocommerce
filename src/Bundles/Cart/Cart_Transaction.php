<?php
/**
 * Reversible WooCommerce cart mutation.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Cart;

defined( 'ABSPATH' ) || exit;

/**
 * Snapshots cart contents so a multi-line bundle mutation is all-or-nothing.
 */
final class Cart_Transaction {

	/**
	 * WooCommerce cart.
	 *
	 * @var object
	 */
	private $cart;

	/**
	 * Original cart contents.
	 *
	 * @var array
	 */
	private $snapshot;

	/**
	 * Whether the mutation was committed.
	 *
	 * @var bool
	 */
	private $committed = false;

	/**
	 * Constructor.
	 *
	 * @param object $cart WooCommerce cart object.
	 */
	public function __construct( $cart ) {
		$this->cart     = $cart;
		$this->snapshot = is_object( $cart ) && method_exists( $cart, 'get_cart' )
			? $cart->get_cart()
			: array();
	}

	/**
	 * Accept the mutation.
	 *
	 * @return void
	 */
	public function commit() {
		$this->committed = true;
	}

	/**
	 * Restore the exact pre-mutation cart.
	 *
	 * @return void
	 */
	public function rollback() {
		if ( $this->committed || ! is_object( $this->cart ) ) {
			return;
		}

		// Snapshot the whole cart: extensions may replace or merge related lines.
		if ( property_exists( $this->cart, 'cart_contents' ) ) {
			$this->cart->cart_contents = $this->snapshot;
		}
		if ( method_exists( $this->cart, 'set_session' ) ) {
			$this->cart->set_session();
		}
	}

	/**
	 * Whether the mutation was committed.
	 *
	 * @return bool
	 */
	public function is_committed() {
		return $this->committed;
	}
}
