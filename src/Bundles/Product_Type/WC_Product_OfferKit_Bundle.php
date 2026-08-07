<?php
/**
 * WooCommerce product class for OfferKit kits.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Product_Type;

defined( 'ABSPATH' ) || exit;

/*
 * Prefer the real WC_Product_Simple parent, and leave autoload on. With
 * class_exists( …, false ) the stand-in locks in before WooCommerce loads its
 * product classes, which fatals on single product templates.
 */
if ( class_exists( 'WC_Product_Simple' ) ) {

	/**
	 * OfferKit kit product (extends simple for core CRUD compatibility).
	 */
	class WC_Product_OfferKit_Bundle extends \WC_Product_Simple {

		/**
		 * Get internal product type.
		 *
		 * @return string
		 */
		public function get_type() {
			return Bundle_Product_Type::TYPE;
		}

		/*
		 * is_purchasable() is deliberately not overridden. Kits are cart
		 * vehicles whose catalog price is often empty because pricing comes
		 * from OfferKit, so WooCommerce's empty-price gate has to be bypassed —
		 * but that is done by filtering the core hook in
		 * OfferKit\Bundles\Cart\Cart_Hooks::filter_kit_purchasable() instead of
		 * replacing the method. Overriding it would mean re-applying
		 * WooCommerce's own woocommerce_is_purchasable filter here, which reads
		 * as this plugin declaring a woocommerce-prefixed hook; filtering the
		 * hook keeps every other extension's callback in the chain.
		 */
	}
} else {

	// phpcs:disable Generic.Classes.DuplicateClassName.Found, Generic.Files.OneObjectStructurePerFile.MultipleFound -- Both conditional definitions provide the same runtime class with the available parent.
	/**
	 * Stand-in when WooCommerce is not loaded (unit tests / early boot).
	 */
	class WC_Product_OfferKit_Bundle {

		/**
		 * Get internal product type.
		 *
		 * @return string
		 */
		public function get_type() {
			return Bundle_Product_Type::TYPE;
		}

		/**
		 * @param string $context View context.
		 * @return bool
		 */
		public function is_on_sale( $context = 'view' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
			return false;
		}

		/**
		 * @return bool
		 */
		public function is_purchasable() {
			return false;
		}

		/**
		 * @param string $context View context.
		 * @return string
		 */
		public function get_price( $context = 'view' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
			return '';
		}
	}
	// phpcs:enable Generic.Classes.DuplicateClassName.Found, Generic.Files.OneObjectStructurePerFile.MultipleFound
}
