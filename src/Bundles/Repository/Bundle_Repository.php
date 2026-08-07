<?php
/**
 * Bundle configuration repository (product meta).
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Repository;

use OfferKit\Bundles\Contracts\Meta_Store_Interface;
use OfferKit\Bundles\Domain\Bundle_Configuration;
use OfferKit\Bundles\Domain\Validation_Result;
use OfferKit\Bundles\Schema\Schema_V1;
use OfferKit\Bundles\Validation\Configuration_Validator;
use OfferKit\Bundles\Migrations\Schema_Migrator;

defined( 'ABSPATH' ) || exit;

/**
 * Loads and persists schema v1 configuration via product meta.
 */
final class Bundle_Repository {

	/**
	 * Meta store.
	 *
	 * @var Meta_Store_Interface
	 */
	private $meta;

	/**
	 * Configuration validator.
	 *
	 * @var Configuration_Validator
	 */
	private $validator;

	/**
	 * Configuration schema migrator.
	 *
	 * @var Schema_Migrator
	 */
	private $migrator;

	/**
	 * Constructor.
	 *
	 * @param Meta_Store_Interface         $meta      Meta store.
	 * @param Configuration_Validator|null $validator Validator (default new instance).
	 * @param Schema_Migrator|null         $migrator  Schema migrator.
	 */
	public function __construct(
		Meta_Store_Interface $meta,
		?Configuration_Validator $validator = null,
		?Schema_Migrator $migrator = null
	) {
		$this->meta      = $meta;
		$this->validator = null !== $validator ? $validator : new Configuration_Validator();
		$this->migrator  = null !== $migrator ? $migrator : new Schema_Migrator();
	}

	/**
	 * Load configuration for a product, or null when none stored.
	 *
	 * @param int $product_id Product ID.
	 * @return Bundle_Configuration|null
	 */
	public function get( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id < 1 ) {
			return null;
		}

		$schema_version = $this->meta->get( $product_id, Schema_V1::META_SCHEMA_VERSION, null );
		if ( null === $schema_version || '' === $schema_version ) {
			return null;
		}

		$items = $this->meta->get( $product_id, Schema_V1::META_ITEMS, array() );
		if ( ! is_array( $items ) ) {
			$items = array();
		}

		$rules = $this->meta->get( $product_id, Schema_V1::META_RULES, array() );
		if ( ! is_array( $rules ) ) {
			$rules = array();
		}

		$display = $this->meta->get( $product_id, Schema_V1::META_DISPLAY, array() );
		if ( ! is_array( $display ) ) {
			$display = array();
		}

		$inventory = $this->meta->get( $product_id, Schema_V1::META_INVENTORY, array() );
		if ( ! is_array( $inventory ) ) {
			$inventory = array();
		}

		$groups = $this->meta->get( $product_id, Schema_V1::META_GROUPS, array() );
		if ( ! is_array( $groups ) ) {
			$groups = array();
		}

		$fixed_price = $this->meta->get( $product_id, Schema_V1::META_FIXED_PRICE, null );
		if ( '' === $fixed_price ) {
			$fixed_price = null;
		}

		$data = array(
			'schemaVersion' => (int) $schema_version,
			'type'          => (string) $this->meta->get( $product_id, Schema_V1::META_BUNDLE_TYPE, '' ),
			'pricing'       => array(
				'method'        => (string) $this->meta->get( $product_id, Schema_V1::META_PRICING_METHOD, 'component_sum' ),
				'discountType'  => (string) $this->meta->get( $product_id, Schema_V1::META_DISCOUNT_TYPE, 'none' ),
				'discountValue' => $this->meta->get( $product_id, Schema_V1::META_DISCOUNT_VALUE, 0 ),
				'taxDisplay'    => (string) $this->meta->get( $product_id, Schema_V1::META_TAX_DISPLAY, 'inherit' ),
				'fixedPrice'    => null !== $fixed_price && '' !== $fixed_price ? $fixed_price : null,
			),
			'items'         => $items,
			'rules'         => $rules,
			'display'       => $display,
			'inventory'     => $inventory,
			'groups'        => $groups,
		);
		if ( function_exists( 'apply_filters' ) ) {
			$data = apply_filters( 'offerkit_load_configuration_extensions', $data, $product_id, $this->meta );
		}

		$data = $this->migrator->migrate( $data, (int) $schema_version );
		return Bundle_Configuration::from_array( $this->validator->sanitize( $data ) );
	}

	/**
	 * Validate and persist configuration for a product.
	 *
	 * @param int                        $product_id Product ID.
	 * @param array|Bundle_Configuration $config     Configuration.
	 * @return Validation_Result
	 */
	public function save( $product_id, $config ) {
		$product_id = (int) $product_id;
		if ( $product_id < 1 ) {
			return Validation_Result::failure(
				array( 'product_id' => 'A valid product ID is required.' )
			);
		}

		if ( $config instanceof Bundle_Configuration ) {
			$raw = $config->to_array();
		} elseif ( is_array( $config ) ) {
			$raw = $config;
		} else {
			return Validation_Result::failure(
				array( 'configuration' => 'Configuration must be an array or Bundle_Configuration.' )
			);
		}

		$sanitized = $this->validator->sanitize( $raw );
		$result    = $this->validator->validate( $sanitized );
		if ( $result->is_failure() ) {
			return $result;
		}

		$pricing = $sanitized['pricing'];

		$this->meta->update( $product_id, Schema_V1::META_ENABLED, 'yes' );
		$this->meta->update( $product_id, Schema_V1::META_SCHEMA_VERSION, (int) $sanitized['schemaVersion'] );
		$this->meta->update( $product_id, Schema_V1::META_BUNDLE_TYPE, $sanitized['type'] );
		$this->meta->update( $product_id, Schema_V1::META_PRICING_METHOD, $pricing['method'] );
		$this->meta->update( $product_id, Schema_V1::META_DISCOUNT_TYPE, $pricing['discountType'] );
		$this->meta->update( $product_id, Schema_V1::META_DISCOUNT_VALUE, $pricing['discountValue'] );
		$this->meta->update( $product_id, Schema_V1::META_TAX_DISPLAY, $pricing['taxDisplay'] );

		if ( null === $pricing['fixedPrice'] ) {
			$this->meta->delete( $product_id, Schema_V1::META_FIXED_PRICE );
		} else {
			$this->meta->update( $product_id, Schema_V1::META_FIXED_PRICE, $pricing['fixedPrice'] );
		}

		$this->meta->update( $product_id, Schema_V1::META_ITEMS, $sanitized['items'] );
		$this->meta->update( $product_id, Schema_V1::META_RULES, $sanitized['rules'] );
		$this->meta->update( $product_id, Schema_V1::META_DISPLAY, $sanitized['display'] );
		$this->meta->update( $product_id, Schema_V1::META_INVENTORY, $sanitized['inventory'] );

		$groups = isset( $sanitized['groups'] ) && is_array( $sanitized['groups'] ) ? $sanitized['groups'] : array();
		if ( empty( $groups ) ) {
			$this->meta->delete( $product_id, Schema_V1::META_GROUPS );
		} else {
			$this->meta->update( $product_id, Schema_V1::META_GROUPS, $groups );
		}
		if ( function_exists( 'do_action' ) ) {
			do_action( 'offerkit_save_configuration_extensions', $product_id, $sanitized, $this->meta );
		}

		return Validation_Result::success( array( 'Configuration saved.' ) );
	}

	/**
	 * Whether OfferKit is enabled on the product.
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	public function is_enabled( $product_id ) {
		$value = $this->meta->get( (int) $product_id, Schema_V1::META_ENABLED, null );

		// Unset meta defaults to enabled so published kits still render.
		if ( null === $value || '' === $value ) {
			return true;
		}

		if ( in_array( $value, array( false, 0, '0', 'no', 'false' ), true ) ) {
			return false;
		}

		return in_array( $value, array( true, 1, '1', 'yes', 'true' ), true );
	}
}
