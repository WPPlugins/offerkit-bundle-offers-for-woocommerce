<?php
/**
 * Cart / Checkout Blocks and Store API compatibility.
 *
 * @package OfferKit
 */

namespace OfferKit\Compatibility;

use OfferKit\Bundles\Cart\Cart_Item_Meta;
use OfferKit\Bundles\Orders\Order_Service;

defined( 'ABSPATH' ) || exit;

/**
 * Extends the Store API so OfferKit cart meta is exposed and preserved
 * through block cart/checkout into orders (classic checkout unchanged).
 */
final class Cart_Checkout_Blocks {

	/**
	 * Store API extension namespace.
	 */
	const NAMESPACE = 'offerkit';

	/**
	 * Register Blocks / Store API hooks.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}

		add_action( 'woocommerce_blocks_loaded', array( $this, 'register_store_api_extensions' ) );

		// Defensive: ensure order line meta is present after Store API checkout.
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'ensure_order_item_meta' ), 20, 1 );
	}

	/**
	 * Register ExtendSchema data on cart items when Store API helpers exist.
	 *
	 * @return void
	 */
	public function register_store_api_extensions() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}

		$endpoint = 'cart-item';
		if ( class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema' ) ) {
			$endpoint = \Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema::IDENTIFIER;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => $endpoint,
				'namespace'       => self::NAMESPACE,
				'data_callback'   => array( $this, 'cart_item_extension_data' ),
				'schema_callback' => array( $this, 'cart_item_extension_schema' ),
				'schema_type'     => defined( 'ARRAY_A' ) ? ARRAY_A : 1,
			)
		);
	}

	/**
	 * Cart item extension payload for Store API (UI + debugging).
	 *
	 * Meta already lives on the cart item array from Cart_Hooks; this exposes a
	 * stable subset under extensions.offerkit for block consumers.
	 *
	 * @param array $cart_item Cart item.
	 * @return array<string, mixed>
	 */
	public function cart_item_extension_data( $cart_item ) {
		if ( ! is_array( $cart_item ) || ! Cart_Item_Meta::is_bundle_line( $cart_item ) ) {
			return array(
				'isBundle'   => false,
				'instanceId' => '',
				'role'       => '',
			);
		}

		$line_total    = Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::ORIGINAL_PRICE, null );
		$line_discount = Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::DISCOUNT_AMOUNT, null );
		$discounted    = ( null !== $line_total && is_numeric( $line_total ) ) ? (float) $line_total : null;
		$discount      = ( null !== $line_discount && is_numeric( $line_discount ) ) ? (float) $line_discount : 0.0;
		$original      = ( null !== $discounted ) ? $discounted + max( 0.0, $discount ) : null;

		return array(
			'isBundle'          => true,
			'instanceId'        => (string) Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::INSTANCE_ID, '' ),
			'role'              => (string) Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::ROLE, '' ),
			'parentKey'         => (string) Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::PARENT_KEY, '' ),
			'parentProductId'   => (int) Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::PARENT_PRODUCT_ID, 0 ),
			'componentId'       => (string) Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::COMPONENT_ID, '' ),
			'configurationHash' => (string) Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::CONFIGURATION_HASH, '' ),
			'displayMode'       => Cart_Item_Meta::get_display_mode( $cart_item ),
			'isParent'          => Cart_Item_Meta::is_parent( $cart_item ),
			'isChild'           => Cart_Item_Meta::is_child( $cart_item ),
			'lineTotal'         => $discounted,
			'lineDiscount'      => $discount,
			'lineSubtotal'      => $original,
		);
	}

	/**
	 * Schema for cart item extension data.
	 *
	 * @return array<string, mixed>
	 */
	public function cart_item_extension_schema() {
		return array(
			'properties' => array(
				'isBundle'          => array(
					'description' => __( 'Whether the cart line belongs to an OfferKit bundle.', 'offerkit-bundle-offers-for-woocommerce' ),
					'type'        => 'boolean',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
				'instanceId'        => array(
					'description' => __( 'Shared bundle instance ID linking parent and children.', 'offerkit-bundle-offers-for-woocommerce' ),
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
				'role'              => array(
					'description' => __( 'Bundle line role: parent or child.', 'offerkit-bundle-offers-for-woocommerce' ),
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
				'parentKey'         => array(
					'description' => __( 'Cart key of the parent line (children only).', 'offerkit-bundle-offers-for-woocommerce' ),
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
				'parentProductId'   => array(
					'description' => __( 'Bundle parent product ID.', 'offerkit-bundle-offers-for-woocommerce' ),
					'type'        => 'integer',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
				'componentId'       => array(
					'description' => __( 'Configuration component ID for child lines.', 'offerkit-bundle-offers-for-woocommerce' ),
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
				'configurationHash' => array(
					'description' => __( 'Server-derived configuration hash.', 'offerkit-bundle-offers-for-woocommerce' ),
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
				'displayMode'       => array(
					'description' => __( 'Cart display mode for child visibility.', 'offerkit-bundle-offers-for-woocommerce' ),
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
				'isParent'          => array(
					'description' => __( 'Whether this line is the bundle parent shell.', 'offerkit-bundle-offers-for-woocommerce' ),
					'type'        => 'boolean',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
				'isChild'           => array(
					'description' => __( 'Whether this line is a bundle child component.', 'offerkit-bundle-offers-for-woocommerce' ),
					'type'        => 'boolean',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
				'lineTotal'         => array(
					'description' => __( 'Discounted line total for this bundle line.', 'offerkit-bundle-offers-for-woocommerce' ),
					'type'        => array( 'number', 'null' ),
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
				'lineDiscount'      => array(
					'description' => __( 'Discount amount for this bundle line.', 'offerkit-bundle-offers-for-woocommerce' ),
					'type'        => 'number',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
				'lineSubtotal'      => array(
					'description' => __( 'Pre-discount line subtotal for this bundle line.', 'offerkit-bundle-offers-for-woocommerce' ),
					'type'        => array( 'number', 'null' ),
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
			),
		);
	}

	/**
	 * After Store API checkout, backfill any missing OfferKit order item meta.
	 *
	 * Classic checkout uses woocommerce_checkout_create_order_line_item (Order_Service).
	 * Blocks checkout also fires that hook; this is a safety net if meta was skipped.
	 *
	 * @param mixed $order WC_Order.
	 * @return void
	 */
	public function ensure_order_item_meta( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_items' ) ) {
			return;
		}

		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		$cart = WC()->cart->get_cart();
		if ( ! is_array( $cart ) || array() === $cart ) {
			return;
		}

		foreach ( $order->get_items() as $item ) {
			if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
				continue;
			}

			$instance = (string) $item->get_meta( Cart_Item_Meta::INSTANCE_ID, true );
			if ( '' !== $instance ) {
				continue;
			}

			$product_id = method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0;
			$qty        = method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 0;
			$variation  = method_exists( $item, 'get_variation_id' ) ? (int) $item->get_variation_id() : 0;

			$match = $this->find_matching_cart_item( $cart, $product_id, $variation, $qty );
			if ( null === $match || ! Cart_Item_Meta::is_bundle_line( $match ) ) {
				continue;
			}

			$labels = Order_Service::resolve_labels( $match );
			$meta   = Order_Service::map_cart_meta_to_order_meta( $match, $labels );

			foreach ( $meta as $key => $value ) {
				if ( method_exists( $item, 'add_meta_data' ) ) {
					$item->add_meta_data( (string) $key, $value, true );
				}
			}

			if ( method_exists( $item, 'save' ) ) {
				$item->save();
			}
		}
	}

	/**
	 * Find a cart item matching product/variation/qty for meta backfill.
	 *
	 * @param array $cart         Cart contents.
	 * @param int   $product_id   Product ID.
	 * @param int   $variation_id Variation ID.
	 * @param int   $quantity     Quantity.
	 * @return array|null
	 */
	private function find_matching_cart_item( array $cart, $product_id, $variation_id, $quantity ) {
		foreach ( $cart as $cart_item ) {
			if ( ! is_array( $cart_item ) || ! Cart_Item_Meta::is_bundle_line( $cart_item ) ) {
				continue;
			}

			$cid = isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : 0;
			$vid = isset( $cart_item['variation_id'] ) ? (int) $cart_item['variation_id'] : 0;
			$qty = isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 0;

			if ( $cid === (int) $product_id && $vid === (int) $variation_id && $qty === (int) $quantity ) {
				return $cart_item;
			}
		}

		return null;
	}
}
