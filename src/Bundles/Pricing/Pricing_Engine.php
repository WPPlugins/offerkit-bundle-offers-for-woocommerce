<?php
/**
 * Central deterministic bundle pricing engine (Free methods).
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Pricing;

use OfferKit\Bundles\Domain\Bundle_Context;
use OfferKit\Bundles\Domain\Price_Result;
use OfferKit\Bundles\Pricing\Strategies\Component_Sum_Strategy;
use OfferKit\Bundles\Pricing\Strategies\Fixed_Discount_Strategy;
use OfferKit\Bundles\Pricing\Strategies\Fixed_Price_Strategy;
use OfferKit\Bundles\Pricing\Strategies\Percentage_Discount_Strategy;
use OfferKit\Bundles\Pricing\Strategies\Per_Item_Discount_Strategy;
use OfferKit\Bundles\Pricing\Strategies\Pricing_Strategy_Interface;
use OfferKit\Bundles\Schema\Schema_V1;

defined( 'ABSPATH' ) || exit;

/**
 * Server-authoritative pricing. Never trusts client totals. No Freemius. No eval().
 *
 * Free method ids (aligned with Schema_V1 / configuration):
 * - fixed
 * - component_sum
 * - percentage          (component sum + bundle % discount)
 * - fixed_discount      (component sum + bundle fixed discount)
 * - per_item            (component sum with item discountType only)
 *
 * Schema composition is also supported: method `component_sum` with
 * pricing.discountType `percentage`|`fixed` and/or per-item discountType fields.
 */
final class Pricing_Engine {

	/**
	 * Line resolver.
	 *
	 * @var Line_Items_Resolver
	 */
	private $line_resolver;

	/**
	 * Math helper.
	 *
	 * @var Decimal_Math
	 */
	private $math;

	/**
	 * Strategies keyed by method id.
	 *
	 * @var array<string, Pricing_Strategy_Interface>
	 */
	private $strategies;

	/**
	 * Per-item preprocessor / strategy.
	 *
	 * @var Per_Item_Discount_Strategy
	 */
	private $per_item;

	/**
	 * Constructor.
	 *
	 * @param Line_Items_Resolver               $line_resolver Line resolver.
	 * @param Decimal_Math|null                 $math          Math helper.
	 * @param Pricing_Strategy_Interface[]|null $strategies   Optional strategy list.
	 */
	public function __construct(
		Line_Items_Resolver $line_resolver,
		?Decimal_Math $math = null,
		?array $strategies = null
	) {
		$this->line_resolver = $line_resolver;
		$this->math          = null !== $math ? $math : new Decimal_Math();
		$this->per_item      = new Per_Item_Discount_Strategy();
		$this->strategies    = array();

		$list = null !== $strategies ? $strategies : array(
			new Fixed_Price_Strategy(),
			new Component_Sum_Strategy(),
			new Percentage_Discount_Strategy(),
			new Fixed_Discount_Strategy(),
			$this->per_item,
		);
		foreach ( $list as $strategy ) {
			if ( $strategy instanceof Pricing_Strategy_Interface ) {
				$this->strategies[ $strategy->get_id() ] = $strategy;
			}
		}
	}

	/**
	 * Factory with injectable price lookup (tests / container).
	 *
	 * @param Price_Lookup_Interface $lookup Price lookup.
	 * @param Decimal_Math|null      $math   Math helper.
	 * @return self
	 */
	public static function with_lookup( Price_Lookup_Interface $lookup, ?Decimal_Math $math = null ) {
		$math = null !== $math ? $math : new Decimal_Math();

		return new self( new Line_Items_Resolver( $lookup, $math ), $math );
	}

	/**
	 * Register or replace a pricing strategy by method id (Pro extension point).
	 *
	 * Free code must not register Pro business logic here — only the hook.
	 * Pro providers call this after resolving Pricing_Engine from the container.
	 *
	 * @param string                     $id       Method id (e.g. cheapest_item_free).
	 * @param Pricing_Strategy_Interface $strategy Strategy implementation.
	 * @return void
	 */
	public function register_strategy( $id, Pricing_Strategy_Interface $strategy ) {
		$id = (string) $id;
		if ( '' === $id ) {
			return;
		}

		$this->strategies[ $id ] = $strategy;
	}

	/**
	 * Whether a strategy id is registered.
	 *
	 * @param string $id Strategy id.
	 * @return bool
	 */
	public function has_strategy( $id ) {
		return isset( $this->strategies[ (string) $id ] );
	}

	/**
	 * Calculate the authoritative price for a validated configuration / selection.
	 *
	 * @param Bundle_Context $context Bundle context.
	 * @return Price_Result
	 */
	public function calculate( Bundle_Context $context ) {
		$config  = $context->get_configuration();
		$pricing = ( isset( $config['pricing'] ) && is_array( $config['pricing'] ) )
			? $config['pricing']
			: Schema_V1::default_pricing();

		$method = isset( $pricing['method'] ) ? (string) $pricing['method'] : 'component_sum';
		if ( '' === $method ) {
			$method = 'component_sum';
		}

		$lines = $this->line_resolver->resolve( $context );

		if ( 'fixed' !== $method ) {
			$lines = $this->per_item->apply( $lines, $this->math );
		}

		$free_methods = array( 'fixed', 'component_sum', 'percentage', 'fixed_discount', 'per_item' );

		if ( ! in_array( $method, $free_methods, true ) && isset( $this->strategies[ $method ] ) ) {
			$result = $this->strategy( $method )->calculate( $context, $lines, $this->math );
		} elseif ( 'fixed' === $method ) {
			$result = $this->strategy( 'fixed' )->calculate( $context, $lines, $this->math );
		} elseif ( 'per_item' === $method ) {
			$result = $this->strategy( 'component_sum' )->calculate( $context, $lines, $this->math );
		} else {
			$discount_type = isset( $pricing['discountType'] ) ? (string) $pricing['discountType'] : 'none';

			if ( 'percentage' === $method ) {
				$discount_type = 'percentage';
			} elseif ( 'fixed_discount' === $method ) {
				$discount_type = 'fixed';
			}

			if ( 'percentage' === $discount_type ) {
				$result = $this->strategy( 'percentage' )->calculate( $context, $lines, $this->math );
			} elseif ( 'fixed' === $discount_type || 'fixed_discount' === $discount_type ) {
				$result = $this->strategy( 'fixed_discount' )->calculate( $context, $lines, $this->math );
			} else {
				$result = $this->strategy( 'component_sum' )->calculate( $context, $lines, $this->math );
			}
		}

		/**
		 * Filters the authoritative bundle price result before cart/checkout use.
		 *
		 * @param Price_Result   $result  Calculated price result.
		 * @param Bundle_Context $context Bundle context.
		 */
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'offerkit_price_result', $result, $context );

			// A filter returning the wrong type must not fatal every add-to-cart.
			if ( $filtered instanceof Price_Result ) {
				return $filtered;
			}
		}

		return $result;
	}

	/**
	 * @param string $id Strategy id.
	 * @return Pricing_Strategy_Interface
	 */
	private function strategy( $id ) {
		if ( isset( $this->strategies[ $id ] ) ) {
			return $this->strategies[ $id ];
		}

		// Safe fallback — never fail open to client totals.
		return isset( $this->strategies['component_sum'] )
			? $this->strategies['component_sum']
			: new Component_Sum_Strategy();
	}
}
