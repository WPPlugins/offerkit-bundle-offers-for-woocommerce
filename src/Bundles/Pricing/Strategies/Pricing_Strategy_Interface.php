<?php
/**
 * Pricing strategy contract.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Pricing\Strategies;

use OfferKit\Bundles\Domain\Bundle_Context;
use OfferKit\Bundles\Domain\Price_Result;
use OfferKit\Bundles\Pricing\Decimal_Math;

defined( 'ABSPATH' ) || exit;

/**
 * Free (and future Pro) pricing method strategy.
 */
interface Pricing_Strategy_Interface {

	/**
	 * Schema / engine method id (e.g. fixed, component_sum).
	 *
	 * @return string
	 */
	public function get_id();

	/**
	 * Calculate a price result from resolved lines.
	 *
	 * @param Bundle_Context       $context Context (configuration / selection).
	 * @param array<string, array> $lines   Resolved lines from Line_Items_Resolver.
	 * @param Decimal_Math         $math    Decimal math helper.
	 * @return Price_Result
	 */
	public function calculate( Bundle_Context $context, array $lines, Decimal_Math $math );
}
