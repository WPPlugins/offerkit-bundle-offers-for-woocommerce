<?php
/**
 * Checkout validation wrapper for OfferKit cart state.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Checkout;

use OfferKit\Bundles\Cart\Cart_Item_Meta;
use OfferKit\Bundles\Cart\Cart_Service;
use OfferKit\Bundles\Domain\Validation_Result;
use OfferKit\Bundles\Repository\Bundle_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Thin checkout-time validation delegating to Cart_Service.
 */
final class Checkout_Validator {

	/**
	 * Cart service.
	 *
	 * @var Cart_Service
	 */
	private $cart_service;

	/**
	 * Bundle repository.
	 *
	 * @var Bundle_Repository
	 */
	private $repository;

	/**
	 * Constructor.
	 *
	 * @param Cart_Service      $cart_service Cart service.
	 * @param Bundle_Repository $repository   Repository.
	 */
	public function __construct( Cart_Service $cart_service, Bundle_Repository $repository ) {
		$this->cart_service = $cart_service;
		$this->repository   = $repository;
	}

	/**
	 * Register checkout hooks when WooCommerce is available.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}

		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_checkout_posted' ), 10, 2 );
		add_action( 'woocommerce_checkout_process', array( $this, 'validate_checkout_cart' ), 20 );
	}

	/**
	 * Validate current WC cart during cart/checkout checks.
	 *
	 * @return Validation_Result
	 */
	public function validate_checkout_cart() {
		$cart_items = array();
		if ( function_exists( 'WC' ) && WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $key => $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$item['key']        = $key;
				$cart_items[ $key ] = $item;
			}
		}

		$result = $this->validate_items( $cart_items );
		if ( $result->is_failure() && function_exists( 'wc_add_notice' ) ) {
			foreach ( $result->get_errors() as $message ) {
				wc_add_notice( $message, 'error' );
			}
		}

		return $result;
	}

	/**
	 * Checkout posted-fields hook; reuses cart validation.
	 *
	 * @param array     $data   Posted data.
	 * @param \WP_Error $errors Errors bag.
	 * @return void
	 */
	public function validate_checkout_posted( $data, $errors ) {
		unset( $data );

		$result = $this->validate_checkout_cart();
		if ( $result->is_ok() ) {
			return;
		}

		if ( is_object( $errors ) && method_exists( $errors, 'add' ) ) {
			foreach ( $result->get_errors() as $code => $message ) {
				$errors->add( is_string( $code ) ? $code : 'offerkit_cart', $message );
			}
		}
	}

	/**
	 * Domain entry point: validate cart-like items with loaded configurations.
	 *
	 * @param array $cart_items Cart items.
	 * @return Validation_Result
	 */
	public function validate_items( array $cart_items ) {
		$configurations = array();

		foreach ( $cart_items as $item ) {
			if ( ! is_array( $item ) || ! Cart_Item_Meta::is_parent( $item ) ) {
				continue;
			}

			$parent_pid = (int) Cart_Item_Meta::get(
				$item,
				Cart_Item_Meta::PARENT_PRODUCT_ID,
				isset( $item['product_id'] ) ? $item['product_id'] : 0
			);

			if ( $parent_pid < 1 || isset( $configurations[ $parent_pid ] ) ) {
				continue;
			}

			$loaded = $this->repository->get( $parent_pid );
			if ( null !== $loaded ) {
				$configurations[ $parent_pid ] = $loaded->to_array();
			}
		}

		return $this->cart_service->validate_cart_state( $cart_items, $configurations );
	}
}
