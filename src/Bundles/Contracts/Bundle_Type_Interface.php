<?php
/**
 * Bundle type contract.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Contracts;

use OfferKit\Bundles\Domain\Add_To_Cart_Result;
use OfferKit\Bundles\Domain\Bundle_Context;
use OfferKit\Bundles\Domain\Price_Result;
use OfferKit\Bundles\Domain\Validation_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Common interface for free and Pro bundle type implementations.
 */
interface Bundle_Type_Interface {

	/**
	 * Machine-readable type id.
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Human-readable label for admin/storefront.
	 *
	 * @return string
	 */
	public function get_label(): string;

	/**
	 * Whether this type supports a named feature flag.
	 *
	 * @param string $feature Feature key.
	 * @return bool
	 */
	public function supports( string $feature ): bool;

	/**
	 * Validate a persisted or inbound configuration array.
	 *
	 * @param array $configuration Raw configuration.
	 * @return Validation_Result
	 */
	public function validate_configuration( array $configuration ): Validation_Result;

	/**
	 * Calculate bundle price for the given context.
	 *
	 * @param Bundle_Context $context Pricing context.
	 * @return Price_Result
	 */
	public function calculate_price( Bundle_Context $context ): Price_Result;

	/**
	 * Validate that the configuration may be added to the cart.
	 *
	 * @param Bundle_Context $context Cart context.
	 * @return Validation_Result
	 */
	public function validate_cart( Bundle_Context $context ): Validation_Result;

	/**
	 * Add the bundle (or stub result) to the cart.
	 *
	 * @param Bundle_Context $context Cart context.
	 * @return Add_To_Cart_Result
	 */
	public function add_to_cart( Bundle_Context $context ): Add_To_Cart_Result;

	/**
	 * Format data for storefront rendering.
	 *
	 * @param Bundle_Context $context Storefront context.
	 * @return array
	 */
	public function format_storefront( Bundle_Context $context ): array;
}
