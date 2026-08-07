<?php
/**
 * Registers the OfferKit WooCommerce product type.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Product_Type;

defined( 'ABSPATH' ) || exit;

/**
 * Product type registrar for kit products.
 */
final class Bundle_Product_Type {

	/**
	 * WooCommerce product type slug.
	 */
	const TYPE = 'offerkit_bundle';

	/**
	 * Register product type hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'product_type_selector', array( $this, 'add_type_to_selector' ) );
		add_filter( 'woocommerce_product_class', array( $this, 'map_product_class' ), 10, 2 );
		// Load after WooCommerce has registered its autoloader / product classes.
		add_action( 'woocommerce_loaded', array( $this, 'ensure_product_class_loaded' ), 5 );
		add_action( 'init', array( $this, 'ensure_product_class_loaded' ), 20 );
		add_action( 'woocommerce_' . self::TYPE . '_add_to_cart', array( $this, 'render_add_to_cart' ) );
		add_filter( 'woocommerce_get_price_html', array( $this, 'filter_kit_price_html' ), 10, 2 );
		add_filter( 'wp_robots', array( $this, 'noindex_hidden_kit_pages' ) );
	}

	/**
	 * Keep catalog-hidden kit pages out of search engines.
	 *
	 * A kit is a cart vehicle placed onto real product pages, and its auto
	 * generated title ("Offer 2026-07-25") is not something a shopper should
	 * ever land on from a search result. It stays purchasable, because kits are
	 * also legitimately used as standalone bundle landing pages — this only
	 * stops the hidden ones being indexed and shared.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public function noindex_hidden_kit_pages( $robots ) {
		if ( ! is_array( $robots ) ) {
			$robots = array();
		}

		if ( ! function_exists( 'is_product' ) || ! is_product() || ! function_exists( 'wc_get_product' ) ) {
			return $robots;
		}

		$product = wc_get_product( get_queried_object_id() );
		if ( ! $product || self::TYPE !== $product->get_type() ) {
			return $robots;
		}

		if ( method_exists( $product, 'get_catalog_visibility' ) && 'hidden' !== $product->get_catalog_visibility() ) {
			return $robots;
		}

		$robots['noindex']  = true;
		$robots['nofollow'] = true;

		return $robots;
	}

	/**
	 * Explain the empty Price column for kits in the admin products list.
	 *
	 * A kit carries no catalog price on purpose: the price is derived from the
	 * bundle contents when it is added to the cart, so a stored price would go
	 * stale the moment a component price changed. The bare "–" only reads as a
	 * misconfiguration, so label it instead.
	 *
	 * @param string $price_html Rendered price HTML.
	 * @param mixed  $product    Product object.
	 * @return string
	 */
	public function filter_kit_price_html( $price_html, $product = null ) {
		if ( ! is_admin() || '' !== trim( wp_strip_all_tags( (string) $price_html ) ) ) {
			return $price_html;
		}

		if ( ! is_object( $product ) || ! method_exists( $product, 'get_type' ) || self::TYPE !== $product->get_type() ) {
			return $price_html;
		}

		return '<span class="offerkit-dynamic-price description">'
			. esc_html__( 'Set by bundle contents', 'offerkit-bundle-offers-for-woocommerce' )
			. '</span>';
	}

	/**
	 * Render the standard simple product add-to-cart form for kits.
	 *
	 * @return void
	 */
	public function render_add_to_cart() {
		if ( function_exists( 'woocommerce_simple_add_to_cart' ) ) {
			woocommerce_simple_add_to_cart();
		}
	}

	/**
	 * Ensure the product class is autoloaded once WooCommerce is available.
	 *
	 * @return void
	 */
	public function ensure_product_class_loaded() {
		if ( class_exists( WC_Product_OfferKit_Bundle::class, false ) ) {
			return;
		}

		if ( ! class_exists( 'WC_Product_Simple' ) && ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		class_exists( WC_Product_OfferKit_Bundle::class );
	}

	/**
	 * Add OfferKit Bundle to the product type dropdown.
	 *
	 * @param array $types Product types.
	 * @return array
	 */
	public function add_type_to_selector( $types ) {
		$types[ self::TYPE ] = __( 'Product Bundle', 'offerkit-bundle-offers-for-woocommerce' );

		return $types;
	}

	/**
	 * Map the product type slug to the product class.
	 *
	 * @param string $classname    Resolved class name.
	 * @param string $product_type Product type slug.
	 * @return string
	 */
	public function map_product_class( $classname, $product_type ) {
		if ( self::TYPE !== $product_type ) {
			return $classname;
		}

		$this->ensure_product_class_loaded();

		if ( ! class_exists( WC_Product_OfferKit_Bundle::class, false ) ) {
			return $classname;
		}

		if ( ! is_subclass_of( WC_Product_OfferKit_Bundle::class, 'WC_Product_Simple' ) ) {
			return class_exists( 'WC_Product_Simple' ) ? 'WC_Product_Simple' : $classname;
		}

		return WC_Product_OfferKit_Bundle::class;
	}
}
