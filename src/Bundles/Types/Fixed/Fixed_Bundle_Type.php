<?php
/**
 * Free fixed bundle type.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Types\Fixed;

use OfferKit\Bundles\Pricing\Decimal_Math;

use OfferKit\Bundles\Cart\Cart_Service;
use OfferKit\Bundles\Contracts\Bundle_Type_Interface;
use OfferKit\Bundles\Domain\Add_To_Cart_Result;
use OfferKit\Bundles\Domain\Bundle_Context;
use OfferKit\Bundles\Domain\Price_Result;
use OfferKit\Bundles\Domain\Validation_Result;
use OfferKit\Bundles\Inventory\Inventory_Service;
use OfferKit\Bundles\Pricing\Pricing_Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Fixed kit: predetermined child products and quantities.
 */
final class Fixed_Bundle_Type implements Bundle_Type_Interface {

	/**
	 * Optional pricing engine (injected via container).
	 *
	 * @var Pricing_Engine|null
	 */
	private $pricing_engine;

	/**
	 * Optional inventory service (injected via container).
	 *
	 * @var Inventory_Service|null
	 */
	private $inventory;

	/**
	 * Optional cart service (injected via container).
	 *
	 * @var Cart_Service|null
	 */
	private $cart_service;

	/**
	 * Constructor.
	 *
	 * @param Pricing_Engine|null    $pricing_engine Pricing engine.
	 * @param Inventory_Service|null $inventory      Inventory service.
	 * @param Cart_Service|null      $cart_service   Cart service.
	 */
	public function __construct(
		?Pricing_Engine $pricing_engine = null,
		?Inventory_Service $inventory = null,
		?Cart_Service $cart_service = null
	) {
		$this->pricing_engine = $pricing_engine;
		$this->inventory      = $inventory;
		$this->cart_service   = $cart_service;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_id(): string {
		return 'fixed';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_label(): string {
		return __( 'Bundle', 'offerkit-bundle-offers-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function supports( string $feature ): bool {
		$supported = array(
			'fixed_items'    => true,
			'optional_items' => false,
		);

		return ! empty( $supported[ $feature ] );
	}

	/**
	 * {@inheritdoc}
	 */
	public function validate_configuration( array $configuration ): Validation_Result {
		$errors = array();

		$type = isset( $configuration['type'] ) ? (string) $configuration['type'] : '';
		if ( $this->get_id() !== $type ) {
			$errors['type'] = 'Configuration type must be "fixed".';
		}

		if ( ! isset( $configuration['items'] ) || ! is_array( $configuration['items'] ) ) {
			$errors['items'] = 'Configuration must include an items array.';
		}

		if ( ! empty( $errors ) ) {
			return Validation_Result::failure( $errors );
		}

		return Validation_Result::success();
	}

	/**
	 * {@inheritdoc}
	 */
	public function calculate_price( Bundle_Context $context ): Price_Result {
		if ( null !== $this->pricing_engine ) {
			return $this->pricing_engine->calculate( $context );
		}

		return $this->fallback_price( $context );
	}

	/**
	 * {@inheritdoc}
	 */
	public function validate_cart( Bundle_Context $context ): Validation_Result {
		if ( $context->get_product_id() < 1 ) {
			return Validation_Result::failure(
				array( 'product_id' => 'A valid bundle product_id is required.' )
			);
		}

		$config_result = $this->validate_configuration( $context->get_configuration() );
		if ( $config_result->is_failure() ) {
			return $config_result;
		}

		if ( null !== $this->inventory ) {
			$bundle_qty = 1;
			$quantities = $context->get_quantities();
			if ( isset( $quantities['bundle'] ) && is_numeric( $quantities['bundle'] ) ) {
				$bundle_qty = max( 1, (int) $quantities['bundle'] );
			}

			$inventory_result = $this->inventory->validate( $context, $bundle_qty );
			if ( $inventory_result->is_failure() ) {
				return $inventory_result;
			}
		}

		return Validation_Result::success( array( 'Cart validation stub passed.' ) );
	}

	/**
	 * {@inheritdoc}
	 */
	public function add_to_cart( Bundle_Context $context ): Add_To_Cart_Result {
		$validation = $this->validate_cart( $context );
		if ( $validation->is_failure() ) {
			return Add_To_Cart_Result::failure( $validation->get_errors() );
		}

		$price = $this->calculate_price( $context );

		if ( null !== $this->cart_service ) {
			$lines = $this->cart_service->build_cart_lines( $context, $price );
			$keys  = array();

			foreach ( $lines as $line ) {
				$role     = isset( $line['role'] ) ? (string) $line['role'] : '';
				$instance = isset( $line['instance_id'] ) ? (string) $line['instance_id'] : 'bp';
				if ( 'parent' === $role ) {
					$keys[] = 'bp_parent_' . $instance;
				} else {
					$component = isset( $line['component_id'] ) ? (string) $line['component_id'] : 'child';
					$keys[]    = 'bp_child_' . $instance . '_' . $component;
				}

				if ( isset( $line['priced'] ) && is_numeric( $line['priced'] ) && (float) $line['priced'] < 0 ) {
					return Add_To_Cart_Result::failure(
						array( 'price' => 'Allocated cart line price must not be negative.' )
					);
				}
			}

			return Add_To_Cart_Result::success(
				$keys,
				array( 'Built parent/child cart line descriptors.' )
			);
		}

		$stub_key = 'bp_fixed_' . $context->get_product_id();

		return Add_To_Cart_Result::success(
			array( $stub_key ),
			array( 'Add to cart succeeded without Cart_Service descriptors.' )
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function format_storefront( Bundle_Context $context ): array {
		$config = $context->get_configuration();
		$items  = ( isset( $config['items'] ) && is_array( $config['items'] ) )
			? $config['items']
			: array();

		return array(
			'type'       => $this->get_id(),
			'label'      => $this->get_label(),
			'items'      => $items,
			'display'    => isset( $config['display'] ) && is_array( $config['display'] )
				? $config['display']
				: array(),
			'product_id' => $context->get_product_id(),
		);
	}

	/**
	 * Fallback when no Pricing_Engine is injected (tests / early boot).
	 *
	 * @param Bundle_Context $context Context.
	 * @return Price_Result
	 */
	private function fallback_price( Bundle_Context $context ): Price_Result {
		$lines   = array();
		$total   = 0.0;
		$config  = $context->get_configuration();
		$sources = ! empty( $context->get_selected_items() )
			? $context->get_selected_items()
			: ( isset( $config['items'] ) && is_array( $config['items'] ) ? $config['items'] : array() );

		foreach ( $sources as $key => $item ) {
			$amount = 0.0;
			if ( is_array( $item ) ) {
				if ( isset( $item['price'] ) && is_numeric( $item['price'] ) ) {
					$qty    = isset( $item['quantity'] ) ? max( 1, (int) $item['quantity'] ) : 1;
					$amount = (float) $item['price'] * $qty;
				}
			}

			$lines[ $key ] = Decimal_Math::money( $amount );
			$total        += $amount;
		}

		$total_str = Decimal_Math::money( $total );

		return new Price_Result( $total_str, $total_str, '0.00', $lines );
	}
}
