<?php
/**
 * Bundle operation context value object.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Context passed into price, cart, and storefront type methods.
 */
final class Bundle_Context {

	/**
	 * Parent / bundle product ID.
	 *
	 * @var int
	 */
	private $product_id;

	/**
	 * Raw configuration array (schema shape evolves in Task 4).
	 *
	 * @var array
	 */
	private $configuration;

	/**
	 * Selected child items (product_id => qty or row arrays).
	 *
	 * @var array
	 */
	private $selected_items;

	/**
	 * Quantities keyed by product or line id.
	 *
	 * @var array<int|string, int>
	 */
	private $quantities;

	/**
	 * Lightweight customer context stub (user_id, is_logged_in, etc.).
	 *
	 * @var array
	 */
	private $customer;

	/**
	 * Constructor.
	 *
	 * @param int                    $product_id     Bundle product ID.
	 * @param array                  $configuration  Configuration array.
	 * @param array                  $selected_items Selected items.
	 * @param array<int|string, int> $quantities     Quantities.
	 * @param array                  $customer       Customer stub.
	 */
	public function __construct(
		$product_id = 0,
		array $configuration = array(),
		array $selected_items = array(),
		array $quantities = array(),
		array $customer = array()
	) {
		$this->product_id     = self::to_non_negative_int( $product_id );
		$this->configuration  = $configuration;
		$this->selected_items = $selected_items;
		$this->quantities     = $quantities;
		$this->customer       = $customer;
	}

	/**
	 * Bundle product ID.
	 *
	 * @return int
	 */
	public function get_product_id() {
		return $this->product_id;
	}

	/**
	 * Configuration array.
	 *
	 * @return array
	 */
	public function get_configuration() {
		return $this->configuration;
	}

	/**
	 * Selected items.
	 *
	 * @return array
	 */
	public function get_selected_items() {
		return $this->selected_items;
	}

	/**
	 * Quantities map.
	 *
	 * @return array<int|string, int>
	 */
	public function get_quantities() {
		return $this->quantities;
	}

	/**
	 * Customer context stub.
	 *
	 * @return array
	 */
	public function get_customer() {
		return $this->customer;
	}

	/**
	 * Immutable-ish copy with replaced configuration.
	 *
	 * @param array $configuration New configuration.
	 * @return self
	 */
	public function with_configuration( array $configuration ) {
		return new self(
			$this->product_id,
			$configuration,
			$this->selected_items,
			$this->quantities,
			$this->customer
		);
	}

	/**
	 * Coerce a value to a non-negative integer (absint-compatible for tests).
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	private static function to_non_negative_int( $value ) {
		if ( function_exists( 'absint' ) ) {
			return absint( $value );
		}

		return (int) abs( (int) $value );
	}
}
