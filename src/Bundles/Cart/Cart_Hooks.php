<?php
/**
 * WooCommerce cart hooks for OfferKit parent–child lines.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Cart;

use OfferKit\Bundles\Pricing\Decimal_Math;

use OfferKit\Bundles\Domain\Bundle_Context;
use OfferKit\Bundles\Domain\Price_Result;
use OfferKit\Bundles\Inventory\Inventory_Service;
use OfferKit\Bundles\Pricing\Pricing_Engine;
use OfferKit\Bundles\Product_Type\Bundle_Product_Type;
use OfferKit\Bundles\Repository\Bundle_Repository;
use OfferKit\Bundles\Types\Type_Registry;
use OfferKit\Bundles\Validation\Configuration_Validator;
use OfferKit\Bundles\Validation\Selection_Normalizer;

defined( 'ABSPATH' ) || exit;

/**
 * Registers WooCommerce cart integration hooks.
 *
 * Guards all WC APIs with function_exists / class_exists. Recursion-safe
 * before_calculate_totals. Never trusts browser totals.
 */
final class Cart_Hooks {

	/**
	 * Cart domain service.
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
	 * Pricing engine.
	 *
	 * @var Pricing_Engine
	 */
	private $pricing;

	/**
	 * Inventory service.
	 *
	 * @var Inventory_Service
	 */
	private $inventory;

	/**
	 * Type registry.
	 *
	 * @var Type_Registry
	 */
	private $types;

	/**
	 * Configuration validator.
	 *
	 * @var Configuration_Validator
	 */
	private $config_validator;

	/**
	 * Server-authoritative shopper selection normalizer.
	 *
	 * @var Selection_Normalizer
	 */
	private $selection_normalizer;

	/**
	 * Recursion guard for totals calculation.
	 *
	 * @var bool
	 */
	private $calculating_totals = false;

	/**
	 * Bundle instance ids that cannot currently be purchased, keyed by id.
	 *
	 * Children of these instances are revealed in the cart so the shopper can
	 * see what is blocking checkout.
	 *
	 * @var array<string, bool>
	 */
	private $unpurchasable_instances = array();

	/**
	 * Guard while cascading removals.
	 *
	 * @var bool
	 */
	private $removing_cascade = false;

	/**
	 * Prepared lines for the current add-to-cart request.
	 *
	 * @var array<int, array>|null
	 */
	private $pending_lines = null;

	/**
	 * True while inserting parent + child lines so validation does not re-prepare.
	 *
	 * @var bool
	 */
	private $adding_bundle_lines = false;

	/**
	 * True while syncing child quantities after a parent qty change.
	 *
	 * @var bool
	 */
	private $syncing_quantities = false;

	/**
	 * Constructor.
	 *
	 * @param Cart_Service              $cart_service     Cart service.
	 * @param Bundle_Repository         $repository       Repository.
	 * @param Pricing_Engine            $pricing          Pricing engine.
	 * @param Inventory_Service         $inventory        Inventory.
	 * @param Type_Registry             $types            Type registry.
	 * @param Configuration_Validator   $config_validator    Config validator.
	 * @param Selection_Normalizer|null $selection_normalizer Selection normalizer.
	 */
	public function __construct(
		Cart_Service $cart_service,
		Bundle_Repository $repository,
		Pricing_Engine $pricing,
		Inventory_Service $inventory,
		Type_Registry $types,
		Configuration_Validator $config_validator,
		?Selection_Normalizer $selection_normalizer = null
	) {
		$this->cart_service         = $cart_service;
		$this->repository           = $repository;
		$this->pricing              = $pricing;
		$this->inventory            = $inventory;
		$this->types                = $types;
		$this->config_validator     = $config_validator;
		$this->selection_normalizer = null !== $selection_normalizer ? $selection_normalizer : new Selection_Normalizer();
	}

	/**
	 * Register WooCommerce hooks when WC is available.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! function_exists( 'add_filter' ) || ! function_exists( 'add_action' ) ) {
			return;
		}

		add_filter( 'woocommerce_add_to_cart_product_id', array( $this, 'maybe_swap_add_to_cart_to_kit' ), 5, 1 );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_add_to_cart' ), 10, 5 );
		add_action( 'woocommerce_add_to_cart_handler_' . Bundle_Product_Type::TYPE, array( $this, 'handle_add_to_cart' ), 10, 1 );
		add_filter( 'woocommerce_add_to_cart_handler', array( $this, 'maybe_force_kit_handler' ), 10, 2 );
		// Kits often have no catalog price; allow ATC when the offer is live.
		add_filter( 'woocommerce_is_purchasable', array( $this, 'filter_kit_purchasable' ), 20, 2 );

		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'add_cart_item_data' ), 10, 3 );
		add_filter( 'woocommerce_get_cart_item_from_session', array( $this, 'get_cart_item_from_session' ), 10, 3 );

		add_action( 'woocommerce_before_calculate_totals', array( $this, 'before_calculate_totals' ), 20, 1 );
		add_action( 'woocommerce_cart_item_removed', array( $this, 'cart_item_removed' ), 10, 2 );
		add_action( 'woocommerce_check_cart_items', array( $this, 'check_cart_items' ) );

		add_filter( 'woocommerce_cart_item_visible', array( $this, 'cart_item_visible' ), 10, 2 );
		add_filter( 'woocommerce_widget_cart_item_visible', array( $this, 'cart_item_visible' ), 10, 2 );
		add_filter( 'woocommerce_checkout_cart_item_visible', array( $this, 'cart_item_visible' ), 10, 2 );

		add_filter( 'woocommerce_cart_item_thumbnail', array( $this, 'cart_item_thumbnail' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_name', array( $this, 'cart_item_name' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_permalink', array( $this, 'cart_item_permalink' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_price', array( $this, 'cart_item_price' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_subtotal', array( $this, 'cart_item_subtotal' ), 10, 3 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'cart_item_data' ), 10, 2 );

		add_action( 'woocommerce_after_cart_item_quantity_update', array( $this, 'after_cart_item_quantity_update' ), 10, 4 );

		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'checkout_create_order_line_item' ), 10, 4 );
	}

	/**
	 * When the storefront offer posts from a host product page, add the kit instead.
	 *
	 * @param int $product_id Product id from the host form.
	 * @return int
	 */
	public function maybe_swap_add_to_cart_to_kit( $product_id ) {
		$kit_id = $this->request_kit_id();
		if ( $kit_id > 0 && $this->is_bundle_product( $kit_id ) ) {
			return $kit_id;
		}
		return (int) $product_id;
	}

	/**
	 * Decide purchasability for kits, replacing WooCommerce's price gate.
	 *
	 * A kit is a cart vehicle: its catalog price is usually empty because
	 * pricing comes from OfferKit, so core reports it as not purchasable. This
	 * is the only place that rule is applied — the product class does not
	 * override is_purchasable(), so every other extension's callback on this
	 * core hook stays in the chain.
	 *
	 * Kits are evaluated whatever core decided, in both directions: an empty
	 * price must not block a live kit, and a disabled kit must not be
	 * purchasable just because a catalog price happens to be set. Non-kit
	 * products are passed straight through untouched.
	 *
	 * @param bool        $purchasable Whether purchasable.
	 * @param \WC_Product $product     Product.
	 * @return bool
	 */
	public function filter_kit_purchasable( $purchasable, $product ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return $purchasable;
		}

		$product_id = (int) $product->get_id();
		if ( $product_id < 1 || ! $this->is_bundle_product( $product_id ) ) {
			return $purchasable;
		}

		$status = method_exists( $product, 'get_status' ) ? (string) $product->get_status() : (string) get_post_status( $product_id );
		if ( 'publish' !== $status && ! current_user_can( 'edit_post', $product_id ) ) {
			return false;
		}

		return $this->repository->is_enabled( $product_id );
	}

	/**
	 * Force the bundle ATC handler when swapping from a host product form.
	 *
	 * @param string      $handler Handler slug.
	 * @param \WC_Product $product Product being added.
	 * @return string
	 */
	public function maybe_force_kit_handler( $handler, $product ) {
		$kit_id = $this->request_kit_id();
		if ( $kit_id > 0 && $this->is_bundle_product( $kit_id ) ) {
			return Bundle_Product_Type::TYPE;
		}
		if ( is_object( $product ) && method_exists( $product, 'get_type' ) && Bundle_Product_Type::TYPE === $product->get_type() ) {
			return Bundle_Product_Type::TYPE;
		}
		return $handler;
	}

	/**
	 * Kit ID posted from a host-product storefront form.
	 *
	 * @return int
	 */
	private function request_kit_id() {
		if ( ! isset( $_REQUEST['offerkit_kit_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return 0;
		}
		return absint( wp_unslash( $_REQUEST['offerkit_kit_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Validate add-to-cart for bundle products; prepare parent/child lines.
	 *
	 * @param bool  $passed     Whether validation passed so far.
	 * @param int   $product_id Product id.
	 * @param int   $quantity   Quantity.
	 * @param int   $variation_id Variation id.
	 * @param array $variations Variations.
	 * @return bool
	 */
	public function validate_add_to_cart( $passed, $product_id, $quantity = 1, $variation_id = 0, $variations = array() ) {
		unset( $variation_id, $variations );

		if ( ! $passed || ! $this->is_bundle_product( (int) $product_id ) ) {
			return $passed;
		}

		// WC re-fires this filter mid-insert; re-preparing would orphan the children.
		if ( $this->adding_bundle_lines && null !== $this->pending_lines ) {
			return true;
		}

		$prepared = $this->prepare_bundle_add( (int) $product_id, max( 1, (int) $quantity ) );
		if ( $this->is_error( $prepared ) ) {
			$this->pending_lines = null;
			if ( function_exists( 'wc_add_notice' ) ) {
				wc_add_notice( $this->error_message( $prepared ), 'error' );
			}
			return false;
		}

		$this->pending_lines = $prepared;
		return true;
	}

	/**
	 * Custom add-to-cart handler for offerkit_bundle product type.
	 *
	 * @param string $url Unused redirect url from WC.
	 * @return void
	 */
	public function handle_add_to_cart( $url = '' ) {
		unset( $url );

		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		$product_id = 0;
		if ( isset( $_REQUEST['add-to-cart'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$product_id = absint( wp_unslash( $_REQUEST['add-to-cart'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$kit_id = $this->request_kit_id();
		if ( $kit_id > 0 ) {
			$product_id = $kit_id;
		}

		$quantity = 1;
		if ( isset( $_REQUEST['quantity'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$quantity = max( 1, absint( wp_unslash( $_REQUEST['quantity'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		if ( $product_id < 1 ) {
			return;
		}

		$lines = $this->pending_lines;
		if ( null === $lines ) {
			$prepared = $this->prepare_bundle_add( $product_id, $quantity );
			if ( $this->is_error( $prepared ) ) {
				if ( function_exists( 'wc_add_notice' ) ) {
					wc_add_notice( $this->error_message( $prepared ), 'error' );
				}
				return;
			}
			$lines = $prepared;
		}

		$this->add_lines_to_cart( $lines );
		$this->pending_lines = null;
	}

	/**
	 * Attach prepared parent meta when WC simple path merges cart item data.
	 *
	 * @param array $cart_item_data Cart item data.
	 * @param int   $product_id     Product id.
	 * @param int   $variation_id   Variation id.
	 * @return array
	 */
	public function add_cart_item_data( $cart_item_data, $product_id, $variation_id = 0 ) {
		unset( $variation_id );

		if ( ! is_array( $cart_item_data ) ) {
			$cart_item_data = array();
		}

		if ( ! empty( $cart_item_data[ Cart_Item_Meta::ROLE ] ) ) {
			return $cart_item_data;
		}

		if ( null === $this->pending_lines || ! $this->is_bundle_product( (int) $product_id ) ) {
			return $cart_item_data;
		}

		foreach ( $this->pending_lines as $line ) {
			if ( isset( $line['role'] ) && 'parent' === $line['role'] && isset( $line['meta'] ) && is_array( $line['meta'] ) ) {
				return array_merge( $cart_item_data, $line['meta'] );
			}
		}

		return $cart_item_data;
	}

	/**
	 * Rehydrate / revalidate bundle meta from session.
	 *
	 * @param array  $cart_item     Cart item.
	 * @param array  $values        Session values.
	 * @param string $cart_item_key Cart key.
	 * @return array
	 */
	public function get_cart_item_from_session( $cart_item, $values, $cart_item_key = '' ) {
		unset( $cart_item_key );

		if ( ! is_array( $cart_item ) || ! is_array( $values ) ) {
			return $cart_item;
		}

		foreach ( Cart_Item_Meta::keys() as $key ) {
			if ( isset( $values[ $key ] ) ) {
				$cart_item[ $key ] = $values[ $key ];
			}
		}

		return $cart_item;
	}

	/**
	 * Enforce server-side unit prices on bundle lines.
	 *
	 * @param mixed $cart WC cart.
	 * @return void
	 */
	public function before_calculate_totals( $cart ) {
		if ( $this->calculating_totals ) {
			return;
		}

		if ( ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) ) {
			return;
		}

		$this->calculating_totals = true;

		try {
			$this->reprice_stale_bundles( $cart );

			$cart_contents = $cart->get_cart();
			$child_totals  = array();
			foreach ( $cart_contents as $item ) {
				if ( ! is_array( $item ) || ! Cart_Item_Meta::is_child( $item ) ) {
					continue;
				}
				$instance_id = (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::INSTANCE_ID, '' );
				if ( '' === $instance_id ) {
					continue;
				}
				$line_total = Cart_Item_Meta::get( $item, Cart_Item_Meta::ORIGINAL_PRICE, null );
				if ( null === $line_total || ! is_numeric( $line_total ) ) {
					continue;
				}
				if ( ! isset( $child_totals[ $instance_id ] ) ) {
					$child_totals[ $instance_id ] = 0.0;
				}
				$child_totals[ $instance_id ] += (float) $line_total;
			}

			foreach ( $cart_contents as $item ) {
				if ( ! is_array( $item ) || ! Cart_Item_Meta::is_bundle_line( $item ) ) {
					continue;
				}

				if ( ! isset( $item['data'] ) || ! is_object( $item['data'] ) || ! method_exists( $item['data'], 'set_price' ) ) {
					continue;
				}

				$qty  = isset( $item['quantity'] ) ? max( 1, (int) $item['quantity'] ) : 1;
				$mode = Cart_Item_Meta::get_display_mode( $item );
				$hide = Cart_Item_Meta::DISPLAY_MODE_HIDE_CHILDREN === $mode;

				if ( Cart_Item_Meta::is_parent( $item ) ) {
					if ( ! $hide ) {
						$item['data']->set_price( 0 );
						continue;
					}

					$instance_id = (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::INSTANCE_ID, '' );
					$line_total  = Cart_Item_Meta::get( $item, Cart_Item_Meta::ORIGINAL_PRICE, null );
					if ( ( null === $line_total || ! is_numeric( $line_total ) || (float) $line_total <= 0 )
						&& '' !== $instance_id
						&& isset( $child_totals[ $instance_id ] )
					) {
						$line_total = $child_totals[ $instance_id ];
					}

					$unit = ( is_numeric( $line_total ) ? (float) $line_total : 0.0 ) / $qty;
					if ( $unit < 0 ) {
						$unit = 0;
					}
					$item['data']->set_price( $unit );
					continue;
				}

				if ( $hide ) {
					$item['data']->set_price( 0 );
					continue;
				}

				$line_total = Cart_Item_Meta::get( $item, Cart_Item_Meta::ORIGINAL_PRICE, null );
				if ( null === $line_total || ! is_numeric( $line_total ) ) {
					continue;
				}

				$unit = (float) $line_total / $qty;
				if ( $unit < 0 ) {
					$unit = 0;
				}

				$item['data']->set_price( $unit );
			}
		} finally {
			$this->calculating_totals = false;
		}
	}

	/**
	 * Identify bundles whose components cannot currently be fulfilled, and tell
	 * the shopper in terms of the bundle rather than the hidden component.
	 *
	 * @return void
	 */
	private function flag_unpurchasable_bundles() {
		$this->unpurchasable_instances = array();

		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		$parents  = array();
		$problems = array();

		foreach ( WC()->cart->get_cart() as $item ) {
			if ( ! is_array( $item ) || ! Cart_Item_Meta::is_bundle_line( $item ) ) {
				continue;
			}

			$instance_id = (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::INSTANCE_ID, '' );
			if ( '' === $instance_id ) {
				continue;
			}

			if ( Cart_Item_Meta::is_parent( $item ) ) {
				$parents[ $instance_id ] = $item;
				continue;
			}

			$lookup  = isset( $item['variation_id'] ) && (int) $item['variation_id'] > 0
				? (int) $item['variation_id']
				: ( isset( $item['product_id'] ) ? (int) $item['product_id'] : 0 );
			$product = $lookup > 0 ? wc_get_product( $lookup ) : null;
			$qty     = isset( $item['quantity'] ) ? max( 1, (int) $item['quantity'] ) : 1;

			if ( ! $product
				|| ! $product->is_in_stock()
				|| ( method_exists( $product, 'has_enough_stock' ) && ! $product->has_enough_stock( $qty ) )
			) {
				$problems[ $instance_id ] = true;
			}
		}

		if ( empty( $problems ) || ! function_exists( 'wc_add_notice' ) ) {
			$this->unpurchasable_instances = $problems;
			return;
		}

		$this->unpurchasable_instances = $problems;

		foreach ( array_keys( $problems ) as $instance_id ) {
			$parent = isset( $parents[ $instance_id ] ) ? $parents[ $instance_id ] : null;
			$name   = '';
			if ( $parent && isset( $parent['data'] ) && is_object( $parent['data'] ) && method_exists( $parent['data'], 'get_name' ) ) {
				$name = (string) $parent['data']->get_name();
			}

			wc_add_notice(
				'' !== $name
					? sprintf(
						/* translators: %s: bundle product name */
						__( '"%s" cannot be ordered right now because one of its items is unavailable. Remove the bundle to continue checking out.', 'offerkit-bundle-offers-for-woocommerce' ),
						$name
					)
					: __( 'A bundle in your cart cannot be ordered right now because one of its items is unavailable. Remove it to continue checking out.', 'offerkit-bundle-offers-for-woocommerce' ),
				'error'
			);
		}
	}

	/**
	 * Re-derive bundle prices from current component prices.
	 *
	 * Line totals used to be frozen into cart meta at add-to-cart time and never
	 * revisited. The configuration hash catches offer edits, but it does not
	 * change when a component product's own price changes — so a shopper with a
	 * persistent cart kept a stale total indefinitely. Raise your prices and old
	 * carts still checked out cheap; drop a price and the shopper overpaid
	 * relative to the page they were looking at.
	 *
	 * @param object $cart WC_Cart.
	 * @return void
	 */
	private function reprice_stale_bundles( $cart ) {
		$cart_contents = $cart->get_cart();

		$instances = array();
		foreach ( $cart_contents as $key => $item ) {
			if ( ! is_array( $item ) || ! Cart_Item_Meta::is_bundle_line( $item ) ) {
				continue;
			}
			$instance_id = (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::INSTANCE_ID, '' );
			if ( '' === $instance_id ) {
				continue;
			}
			$item['key'] = $key;
			if ( Cart_Item_Meta::is_parent( $item ) ) {
				$instances[ $instance_id ]['parent'] = $item;
			} else {
				$instances[ $instance_id ]['children'][ $key ] = $item;
			}
		}

		foreach ( $instances as $group ) {
			if ( empty( $group['parent'] ) || empty( $group['children'] ) ) {
				continue;
			}

			$parent     = $group['parent'];
			$parent_pid = (int) Cart_Item_Meta::get( $parent, Cart_Item_Meta::PARENT_PRODUCT_ID, 0 );
			if ( $parent_pid < 1 ) {
				continue;
			}

			$configuration = $this->repository->get( $parent_pid );
			if ( null === $configuration ) {
				continue;
			}

			$config     = $configuration->to_array();
			$bundle_qty = isset( $parent['quantity'] ) ? max( 1, (int) $parent['quantity'] ) : 1;
			$selected   = $this->cart_service->selected_from_children_for_hash(
				$group['children'],
				$config,
				$bundle_qty
			);
			if ( empty( $selected ) ) {
				continue;
			}

			$context = new Bundle_Context( $parent_pid, $config, $selected, array( 'bundle' => $bundle_qty ) );
			$type    = $this->types->get( isset( $config['type'] ) ? (string) $config['type'] : '' );
			$price   = ( null !== $type && method_exists( $type, 'calculate_price' ) )
				? $type->calculate_price( $context )
				: $this->pricing->calculate( $context );

			if ( ! $price instanceof Price_Result ) {
				continue;
			}

			$fresh_lines  = $this->cart_service->build_cart_lines( $context, $price, (string) Cart_Item_Meta::get( $parent, Cart_Item_Meta::INSTANCE_ID, '' ) );
			$by_component = array();
			$fresh_parent = null;
			foreach ( $fresh_lines as $line ) {
				if ( isset( $line['role'] ) && 'parent' === $line['role'] ) {
					$fresh_parent = $line;
					continue;
				}
				$component_id = isset( $line['component_id'] ) ? (string) $line['component_id'] : '';
				if ( '' !== $component_id ) {
					$by_component[ $component_id ] = $line;
				}
			}

			if ( null !== $fresh_parent && isset( $fresh_parent['priced'] ) ) {
				$this->refresh_line_price( $cart, (string) $parent['key'], (string) $fresh_parent['priced'] );
			}

			foreach ( $group['children'] as $child_key => $child ) {
				$component_id = (string) Cart_Item_Meta::get( $child, Cart_Item_Meta::COMPONENT_ID, '' );
				if ( '' === $component_id || ! isset( $by_component[ $component_id ]['priced'] ) ) {
					continue;
				}
				$this->refresh_line_price( $cart, (string) $child_key, (string) $by_component[ $component_id ]['priced'] );
			}
		}
	}

	/**
	 * Update a cart line's stored line total when it has drifted.
	 *
	 * @param object $cart       WC_Cart.
	 * @param string $cart_key   Cart item key.
	 * @param string $line_total Fresh line total.
	 * @return void
	 */
	private function refresh_line_price( $cart, $cart_key, $line_total ) {
		if ( '' === $cart_key || ! isset( $cart->cart_contents[ $cart_key ] ) ) {
			return;
		}

		$current = isset( $cart->cart_contents[ $cart_key ][ Cart_Item_Meta::ORIGINAL_PRICE ] )
			? (string) $cart->cart_contents[ $cart_key ][ Cart_Item_Meta::ORIGINAL_PRICE ]
			: '';

		if ( $current === $line_total ) {
			return;
		}

		$cart->cart_contents[ $cart_key ][ Cart_Item_Meta::ORIGINAL_PRICE ] = $line_total;
	}

	/**
	 * Cascade removals: parent removes children; required child removes siblings + parent.
	 *
	 * @param string $cart_item_key Removed key.
	 * @param mixed  $cart          Cart object.
	 * @return void
	 */
	public function cart_item_removed( $cart_item_key, $cart ) {
		if ( $this->removing_cascade ) {
			return;
		}

		if ( ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) || ! method_exists( $cart, 'remove_cart_item' ) ) {
			return;
		}

		$removed = null;
		if ( method_exists( $cart, 'removed_cart_contents' ) ) {
			$removed_contents = $cart->removed_cart_contents;
			if ( is_array( $removed_contents ) && isset( $removed_contents[ $cart_item_key ] ) ) {
				$removed = $removed_contents[ $cart_item_key ];
			}
		}

		if ( null === $removed && isset( $cart->removed_cart_contents[ $cart_item_key ] ) ) {
			$removed = $cart->removed_cart_contents[ $cart_item_key ];
		}

		if ( ! is_array( $removed ) || ! Cart_Item_Meta::is_bundle_line( $removed ) ) {
			return;
		}

		$instance_id = (string) Cart_Item_Meta::get( $removed, Cart_Item_Meta::INSTANCE_ID, '' );
		if ( '' === $instance_id ) {
			return;
		}

		$this->removing_cascade = true;

		try {
			foreach ( $cart->get_cart() as $key => $item ) {
				if ( ! is_array( $item ) || ! Cart_Item_Meta::is_bundle_line( $item ) ) {
					continue;
				}
				if ( (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::INSTANCE_ID, '' ) !== $instance_id ) {
					continue;
				}
				if ( (string) $key === (string) $cart_item_key ) {
					continue;
				}
				$cart->remove_cart_item( $key );
			}
		} finally {
			$this->removing_cascade = false;
		}
	}

	/**
	 * Cart / checkout item integrity check.
	 *
	 * @return void
	 */
	public function check_cart_items() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		$this->flag_unpurchasable_bundles();

		$cart_items     = array();
		$configurations = array();

		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$item['key']        = $key;
			$cart_items[ $key ] = $item;

			if ( Cart_Item_Meta::is_parent( $item ) ) {
				$parent_pid = (int) Cart_Item_Meta::get(
					$item,
					Cart_Item_Meta::PARENT_PRODUCT_ID,
					isset( $item['product_id'] ) ? $item['product_id'] : 0
				);
				if ( $parent_pid > 0 && ! isset( $configurations[ $parent_pid ] ) ) {
					$loaded = $this->repository->get( $parent_pid );
					if ( null !== $loaded ) {
						$configurations[ $parent_pid ] = $loaded->to_array();
					}
				}
			}
		}

		$removed_unavailable = $this->purge_unavailable_type_parents( $cart_items, $configurations );
		if ( $removed_unavailable > 0 ) {
			$cart_items = array();
			foreach ( WC()->cart->get_cart() as $key => $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$item['key']        = $key;
				$cart_items[ $key ] = $item;
			}
			if ( function_exists( 'wc_add_notice' ) ) {
				wc_add_notice(
					__( 'An unavailable offer was removed from your cart.', 'offerkit-bundle-offers-for-woocommerce' ),
					'notice'
				);
			}
		}

		$removed_orphans = $this->purge_orphan_children( $cart_items );
		if ( $removed_orphans > 0 ) {
			$cart_items = array();
			foreach ( WC()->cart->get_cart() as $key => $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$item['key']        = $key;
				$cart_items[ $key ] = $item;
			}
		}

		$result = $this->cart_service->validate_cart_state( $cart_items, $configurations );
		if ( ! $result->is_failure() || ! function_exists( 'wc_add_notice' ) ) {
			return;
		}

		$relevant = array();
		foreach ( $result->get_errors() as $code => $message ) {
			if ( is_string( $code ) && 0 === strpos( $code, 'orphan.' ) ) {
				continue;
			}
			$relevant[ $code ] = $message;
		}

		if ( empty( $relevant ) ) {
			return;
		}

		// Component ids and hashes mean nothing to a shopper: log them, show one sentence.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			foreach ( $relevant as $code => $message ) {
				error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug-only diagnostic detail.
					sprintf( 'OfferKit cart validation [%s]: %s', $code, $message )
				);
			}
		}

		wc_add_notice(
			__( 'One of the bundles in your cart is no longer available as configured. Please remove it and add it again.', 'offerkit-bundle-offers-for-woocommerce' ),
			'error'
		);
	}

	/**
	 * Remove parent kit lines whose type implementation is unavailable.
	 *
	 * @param array<string, array>             $cart_items     Indexed cart items.
	 * @param array<int, array<string, mixed>> $configurations Kit configs by product id.
	 * @return int Number of parent lines removed.
	 */
	private function purge_unavailable_type_parents( array $cart_items, array $configurations ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || $this->removing_cascade ) {
			return 0;
		}

		$to_remove = array();
		foreach ( $cart_items as $key => $item ) {
			if ( ! is_array( $item ) || ! Cart_Item_Meta::is_parent( $item ) ) {
				continue;
			}
			$parent_pid = (int) Cart_Item_Meta::get(
				$item,
				Cart_Item_Meta::PARENT_PRODUCT_ID,
				isset( $item['product_id'] ) ? $item['product_id'] : 0
			);
			if ( $parent_pid < 1 || ! isset( $configurations[ $parent_pid ] ) ) {
				continue;
			}
			$type_id = isset( $configurations[ $parent_pid ]['type'] )
				? (string) $configurations[ $parent_pid ]['type']
				: 'fixed';
			if ( $this->types->has( $type_id ) ) {
				continue;
			}
			$to_remove[] = $key;
		}

		if ( empty( $to_remove ) ) {
			return 0;
		}

		foreach ( $to_remove as $key ) {
			WC()->cart->remove_cart_item( $key );
		}

		return count( $to_remove );
	}

	/**
	 * Remove child lines whose parent instance is no longer in the cart.
	 *
	 * @param array<string, array> $cart_items Indexed cart items.
	 * @return int Number of orphan lines removed.
	 */
	private function purge_orphan_children( array $cart_items ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || $this->removing_cascade ) {
			return 0;
		}

		$parents = array();
		foreach ( $cart_items as $item ) {
			if ( ! is_array( $item ) || ! Cart_Item_Meta::is_parent( $item ) ) {
				continue;
			}
			$instance_id = (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::INSTANCE_ID, '' );
			if ( '' !== $instance_id ) {
				$parents[ $instance_id ] = true;
			}
		}

		$to_remove = array();
		foreach ( $cart_items as $key => $item ) {
			if ( ! is_array( $item ) || ! Cart_Item_Meta::is_child( $item ) ) {
				continue;
			}
			$instance_id = (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::INSTANCE_ID, '' );
			if ( '' === $instance_id || isset( $parents[ $instance_id ] ) ) {
				continue;
			}
			$to_remove[] = $key;
		}

		if ( empty( $to_remove ) ) {
			return 0;
		}

		$this->removing_cascade = true;
		try {
			foreach ( $to_remove as $key ) {
				WC()->cart->remove_cart_item( $key );
			}
		} finally {
			$this->removing_cascade = false;
		}

		return count( $to_remove );
	}

	/**
	 * Hide child lines when display_mode is hide_children.
	 *
	 * @param bool  $visible  Visibility.
	 * @param array $cart_item Cart item.
	 * @return bool
	 */
	public function cart_item_visible( $visible, $cart_item ) {
		if ( ! $visible || ! is_array( $cart_item ) || ! Cart_Item_Meta::is_child( $cart_item ) ) {
			return $visible;
		}

		// Reveal children when the bundle is blocked, so the shopper can see what to fix.
		$instance_id = (string) Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::INSTANCE_ID, '' );
		if ( '' !== $instance_id && isset( $this->unpurchasable_instances[ $instance_id ] ) ) {
			return true;
		}

		$mode = Cart_Item_Meta::get_display_mode( $cart_item );
		if ( Cart_Item_Meta::DISPLAY_MODE_HIDE_CHILDREN === $mode ) {
			return false;
		}

		return $visible;
	}

	/**
	 * Prepare validated parent + child line descriptors.
	 *
	 * @param int $product_id Bundle product id.
	 * @param int $quantity   Bundle quantity.
	 * @return array|\WP_Error
	 */
	private function prepare_bundle_add( $product_id, $quantity ) {
		$configuration = $this->repository->get( $product_id );
		if ( null === $configuration ) {
			return $this->error( 'offerkit_missing_config', __( 'This bundle is not configured.', 'offerkit-bundle-offers-for-woocommerce' ) );
		}

		$config_array = $configuration->to_array();
		$validation   = $this->config_validator->validate( $config_array );
		if ( $validation->is_failure() ) {
			$errors  = $validation->get_errors();
			$message = reset( $errors );
			return $this->error( 'offerkit_invalid_config', is_string( $message ) ? $message : __( 'Invalid bundle configuration.', 'offerkit-bundle-offers-for-woocommerce' ) );
		}

		$type_id = isset( $config_array['type'] ) ? (string) $config_array['type'] : 'fixed';
		if ( ! $this->types->has( $type_id ) ) {
			return $this->error(
				'offerkit_type_unavailable',
				__( 'This offer type is not available.', 'offerkit-bundle-offers-for-woocommerce' )
			);
		}

		$selected = $this->parse_selected_items_from_request();
		if ( empty( $selected ) ) {
			$selected = isset( $config_array['items'] ) && is_array( $config_array['items'] )
				? $config_array['items']
				: array();
		} else {
			$normalized = $this->selection_normalizer->normalize( $config_array, $selected );
			if ( ! empty( $normalized['errors'] ) ) {
				$message = reset( $normalized['errors'] );
				return $this->error(
					'offerkit_invalid_selection',
					is_string( $message )
						? $message
						: __( 'This bundle selection is invalid. Refresh the page and try again.', 'offerkit-bundle-offers-for-woocommerce' )
				);
			}
			$selected = $normalized['items'];
		}

		$bundle_qty = (int) apply_filters(
			'offerkit_bundle_context_quantity',
			max( 1, (int) $quantity ),
			$type_id,
			$config_array,
			$selected
		);

		$context = new Bundle_Context(
			$product_id,
			$config_array,
			$selected,
			array( 'bundle' => $bundle_qty )
		);

		$type = $this->types->get( $type_id );
		if ( null !== $type ) {
			$type_cart = $type->validate_cart( $context );
			if ( $type_cart->is_failure() ) {
				$errors  = $type_cart->get_errors();
				$message = reset( $errors );
				return $this->error( 'offerkit_cart_invalid', is_string( $message ) ? $message : __( 'Bundle cart validation failed.', 'offerkit-bundle-offers-for-woocommerce' ) );
			}
		}

		$inventory_result = $this->inventory->validate( $context, max( 1, (int) $quantity ) );
		if ( $inventory_result->is_failure() ) {
			$errors  = $inventory_result->get_errors();
			$message = reset( $errors );
			return $this->error( 'offerkit_inventory', is_string( $message ) ? $message : __( 'Insufficient stock for this bundle.', 'offerkit-bundle-offers-for-woocommerce' ) );
		}

		$price = $this->pricing->calculate( $context );
		$lines = $this->cart_service->build_cart_lines( $context, $price );

		foreach ( $lines as $line ) {
			if ( isset( $line['priced'] ) && is_numeric( $line['priced'] ) && (float) $line['priced'] < 0 ) {
				return $this->error( 'offerkit_negative_price', __( 'Bundle pricing produced a negative line total.', 'offerkit-bundle-offers-for-woocommerce' ) );
			}

			// Last line of defence: a nested bundle would recurse through this method.
			if ( isset( $line['role'] ) && 'child' === $line['role'] && $this->is_bundle_product( (int) $line['product_id'] ) ) {
				return $this->error(
					'offerkit_nested_bundle',
					__( 'This bundle is misconfigured and cannot be added to the cart. Please contact the store.', 'offerkit-bundle-offers-for-woocommerce' )
				);
			}
		}

		return $lines;
	}

	/**
	 * Add prepared descriptors to the WC cart.
	 *
	 * @param array $lines Line descriptors.
	 * @return void
	 */
	private function add_lines_to_cart( array $lines ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		$transaction = new Cart_Transaction( WC()->cart );
		$parent_line = null;
		$child_lines = array();
		foreach ( $lines as $line ) {
			if ( isset( $line['role'] ) && 'parent' === $line['role'] ) {
				$parent_line = $line;
			} else {
				$child_lines[] = $line;
			}
		}

		if ( null === $parent_line ) {
			return;
		}

		$kit_id            = (int) $parent_line['product_id'];
		$replaced_instance = false;
		$instance_mode     = 'merge';
		if ( $kit_id > 0 ) {
			$config = $this->repository->get( $kit_id );
			if ( null !== $config ) {
				$instance_mode = (string) apply_filters(
					'offerkit_cart_instance_mode',
					'merge',
					$config->to_array(),
					$kit_id
				);
				if ( 'replace' === $instance_mode ) {
					$replaced_instance = $this->remove_existing_instances_for_kit( $kit_id ) > 0;
				}
			}
		}

		// Fixed kits: same configuration → bump quantity on the existing line.
		if ( 'merge' === $instance_mode && $this->merge_identical_fixed_bundle( $parent_line, $child_lines ) ) {
			$transaction->commit();
			/**
			 * Fires after an OfferKit kit parent + children are added to the cart.
			 *
			 * @param int   $kit_id   Kit product ID.
			 * @param int   $quantity Parent quantity added.
			 * @param array $lines    Line descriptors.
			 */
			do_action(
				'offerkit_bundle_added_to_cart',
				(int) $parent_line['product_id'],
				(int) $parent_line['quantity'],
				$lines
			);
			if ( function_exists( 'wc_add_to_cart_message' ) ) {
				wc_add_to_cart_message( array( (int) $parent_line['product_id'] => (int) $parent_line['quantity'] ), true );
			}
			return;
		}

		$this->pending_lines       = $lines;
		$this->adding_bundle_lines = true;

		try {
			$parent_meta                  = isset( $parent_line['meta'] ) && is_array( $parent_line['meta'] )
				? $parent_line['meta']
				: array();
			$parent_meta['_offerkit_unique'] = isset( $parent_line['instance_id'] )
				? (string) $parent_line['instance_id']
				: uniqid( 'bp_', true );

			$parent_key = WC()->cart->add_to_cart(
				(int) $parent_line['product_id'],
				(int) $parent_line['quantity'],
				0,
				array(),
				$parent_meta
			);

			if ( ! $parent_key ) {
				throw new \RuntimeException( 'offerkit_parent_add_failed' );
			}

			$cart_contents     = WC()->cart->get_cart();
			$live_parent       = isset( $cart_contents[ $parent_key ] ) && is_array( $cart_contents[ $parent_key ] )
				? $cart_contents[ $parent_key ]
				: null;
			$live_instance     = is_array( $live_parent )
				? (string) Cart_Item_Meta::get( $live_parent, Cart_Item_Meta::INSTANCE_ID, '' )
				: '';
			$expected_instance = isset( $parent_line['instance_id'] ) ? (string) $parent_line['instance_id'] : '';

			if ( '' !== $live_instance && $live_instance !== $expected_instance ) {
				foreach ( $child_lines as $i => $child ) {
					if ( ! isset( $child_lines[ $i ]['meta'] ) || ! is_array( $child_lines[ $i ]['meta'] ) ) {
						$child_lines[ $i ]['meta'] = array();
					}
					$child_lines[ $i ]['meta'][ Cart_Item_Meta::INSTANCE_ID ]        = $live_instance;
					$child_lines[ $i ]['meta'][ Cart_Item_Meta::CONFIGURATION_HASH ] = (string) Cart_Item_Meta::get(
						$live_parent,
						Cart_Item_Meta::CONFIGURATION_HASH,
						isset( $child_lines[ $i ]['meta'][ Cart_Item_Meta::CONFIGURATION_HASH ] )
							? $child_lines[ $i ]['meta'][ Cart_Item_Meta::CONFIGURATION_HASH ]
							: ''
					);
					$child_lines[ $i ]['instance_id']                                = $live_instance;
				}
			}

			$child_lines = $this->cart_service->with_parent_key( $child_lines, $parent_key );

			foreach ( $child_lines as $child ) {
				$variation_id                = isset( $child['variation_id'] ) ? (int) $child['variation_id'] : 0;
				$child_meta                  = isset( $child['meta'] ) && is_array( $child['meta'] ) ? $child['meta'] : array();
				$child_meta['_offerkit_unique'] = ( isset( $child['instance_id'] ) ? (string) $child['instance_id'] : '' )
					. '_'
					. ( isset( $child['component_id'] ) ? (string) $child['component_id'] : uniqid( 'c_', true ) );

				$child_key = WC()->cart->add_to_cart(
					(int) $child['product_id'],
					(int) $child['quantity'],
					$variation_id,
					array(),
					$child_meta
				);
				if ( ! $child_key ) {
					throw new \RuntimeException( 'offerkit_child_add_failed' );
				}
			}
			$transaction->commit();
		} catch ( \Throwable $error ) {
			$transaction->rollback();
			if ( function_exists( 'wc_add_notice' ) && ( ! function_exists( 'wc_notice_count' ) || ! wc_notice_count( 'error' ) ) ) {
				wc_add_notice(
					__( 'The complete offer could not be added. Your cart was left unchanged; please refresh and try again.', 'offerkit-bundle-offers-for-woocommerce' ),
					'error'
				);
			}
		} finally {
			$this->adding_bundle_lines = false;
		}

		if ( ! $transaction->is_committed() ) {
			return;
		}

		if ( $replaced_instance && function_exists( 'wc_add_notice' ) ) {
			wc_add_notice(
				__( 'Updated the offer in your cart.', 'offerkit-bundle-offers-for-woocommerce' ),
				'success'
			);
		} elseif ( function_exists( 'wc_add_to_cart_message' ) ) {
			wc_add_to_cart_message( array( (int) $parent_line['product_id'] => (int) $parent_line['quantity'] ), true );
		}

		/**
		 * Fires after an OfferKit kit parent + children are added to the cart.
		 *
		 * @param int   $kit_id   Kit product ID.
		 * @param int   $quantity Parent quantity.
		 * @param array $lines    Line descriptors.
		 */
		do_action(
			'offerkit_bundle_added_to_cart',
			(int) $parent_line['product_id'],
			(int) $parent_line['quantity'],
			$lines
		);
	}

	/**
	 * Use the first component image for kit parent lines in the cart.
	 *
	 * @param string $thumbnail    HTML thumbnail.
	 * @param array  $cart_item    Cart item.
	 * @param string $cart_item_key Cart key.
	 * @return string
	 */
	public function cart_item_thumbnail( $thumbnail, $cart_item, $cart_item_key = '' ) {
		unset( $cart_item_key );
		if ( ! is_array( $cart_item ) || ! Cart_Item_Meta::is_parent( $cart_item ) ) {
			return $thumbnail;
		}

		$image_html = $this->resolve_parent_component_image_html( $cart_item );
		return '' !== $image_html ? $image_html : $thumbnail;
	}

	/**
	 * Show original (struck) + discounted unit price for bundle parent lines.
	 *
	 * @param string $price_html    Price HTML.
	 * @param array  $cart_item     Cart item.
	 * @param string $cart_item_key Cart key.
	 * @return string
	 */
	public function cart_item_price( $price_html, $cart_item, $cart_item_key = '' ) {
		unset( $cart_item_key );
		$formatted = $this->format_bundle_sale_price_html( $cart_item, false );
		return null !== $formatted ? $formatted : $price_html;
	}

	/**
	 * Show original (struck) + discounted line subtotal for bundle parent lines.
	 *
	 * @param string $subtotal_html Subtotal HTML.
	 * @param array  $cart_item     Cart item.
	 * @param string $cart_item_key Cart key.
	 * @return string
	 */
	public function cart_item_subtotal( $subtotal_html, $cart_item, $cart_item_key = '' ) {
		unset( $cart_item_key );
		$formatted = $this->format_bundle_sale_price_html( $cart_item, true );
		return null !== $formatted ? $formatted : $subtotal_html;
	}

	/**
	 * When a parent quantity changes in the cart, scale children + priced meta.
	 *
	 * @param string $cart_item_key Cart key.
	 * @param int    $quantity      New quantity.
	 * @param int    $old_quantity  Previous quantity.
	 * @param mixed  $cart          Cart object.
	 * @return void
	 */
	public function after_cart_item_quantity_update( $cart_item_key, $quantity, $old_quantity = 0, $cart = null ) {
		if ( $this->syncing_quantities || $this->adding_bundle_lines || $this->removing_cascade ) {
			return;
		}

		if ( ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) ) {
			if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
				return;
			}
			$cart = WC()->cart;
		}

		$cart_contents = $cart->get_cart();
		if ( ! isset( $cart_contents[ $cart_item_key ] ) || ! is_array( $cart_contents[ $cart_item_key ] ) ) {
			return;
		}

		$item = $cart_contents[ $cart_item_key ];
		if ( ! Cart_Item_Meta::is_parent( $item ) ) {
			return;
		}

		$old_quantity = max( 1, (int) $old_quantity );
		$quantity     = max( 0, (int) $quantity );
		if ( $quantity < 1 || $quantity === $old_quantity ) {
			return;
		}

		$kit_id = (int) Cart_Item_Meta::get(
			$item,
			Cart_Item_Meta::PARENT_PRODUCT_ID,
			isset( $item['product_id'] ) ? $item['product_id'] : 0
		);
		if ( $kit_id > 0 ) {
			$config = $this->repository->get( $kit_id );
			if (
				null !== $config
				&& ! apply_filters( 'offerkit_parent_quantity_scales_children', true, $config->to_array(), $kit_id )
			) {
				return;
			}
		}

		$factor                   = $quantity / $old_quantity;
		$this->syncing_quantities = true;

		try {
			$this->scale_instance_line_totals( $cart, $cart_item_key, $factor );
			$this->scale_instance_child_quantities( $cart, $item, $factor );
		} finally {
			$this->syncing_quantities = false;
		}
	}

	/**
	 * Prefer a useful offer name on cart and checkout.
	 *
	 * @param string $name         Product name HTML.
	 * @param array  $cart_item    Cart item.
	 * @param string $cart_item_key Cart key.
	 * @return string
	 */
	public function cart_item_name( $name, $cart_item, $cart_item_key = '' ) {
		unset( $cart_item_key );
		if ( ! is_array( $cart_item ) || ! Cart_Item_Meta::is_parent( $cart_item ) ) {
			return $name;
		}

		$label = $this->resolve_parent_display_label( $cart_item );
		if ( '' === $label ) {
			return $name;
		}

		$permalink = $this->resolve_parent_component_permalink( $cart_item );
		if ( '' !== $permalink ) {
			return sprintf( '<a href="%s">%s</a>', esc_url( $permalink ), esc_html( $label ) );
		}

		return esc_html( $label );
	}

	/**
	 * Link the kit parent line to the first component product page.
	 *
	 * @param string $permalink    Permalink.
	 * @param array  $cart_item    Cart item.
	 * @param string $cart_item_key Cart key.
	 * @return string
	 */
	public function cart_item_permalink( $permalink, $cart_item, $cart_item_key = '' ) {
		unset( $cart_item_key );
		if ( ! is_array( $cart_item ) || ! Cart_Item_Meta::is_parent( $cart_item ) ) {
			return $permalink;
		}

		$component_url = $this->resolve_parent_component_permalink( $cart_item );
		return '' !== $component_url ? $component_url : $permalink;
	}

	/**
	 * Add bundle metadata beneath the cart item title.
	 *
	 * @param array $item_data Cart item data rows.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public function cart_item_data( $item_data, $cart_item ) {
		if ( ! is_array( $item_data ) ) {
			$item_data = array();
		}
		if ( ! is_array( $cart_item ) || ! Cart_Item_Meta::is_parent( $cart_item ) ) {
			return $item_data;
		}

		$kit_id = (int) Cart_Item_Meta::get(
			$cart_item,
			Cart_Item_Meta::PARENT_PRODUCT_ID,
			isset( $cart_item['product_id'] ) ? $cart_item['product_id'] : 0
		);
		if ( $kit_id < 1 ) {
			return $item_data;
		}

		$config = $this->repository->get( $kit_id );
		if ( null === $config ) {
			return $item_data;
		}

		$item_data = apply_filters(
			'offerkit_bundle_cart_item_data',
			$item_data,
			$config->to_array(),
			$cart_item
		);

		$line_discount = Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::DISCOUNT_AMOUNT, null );
		if ( null !== $line_discount && is_numeric( $line_discount ) && (float) $line_discount > 0 && function_exists( 'wc_price' ) ) {
			$item_data[] = array(
				'key'   => __( 'You save', 'offerkit-bundle-offers-for-woocommerce' ),
				'value' => wp_strip_all_tags( wc_price( (float) $line_discount ) ),
			);
		}

		return $item_data;
	}

	/**
	 * @param array $cart_item Parent cart item.
	 * @return string
	 */
	private function resolve_parent_display_label( array $cart_item ) {
		$kit_id = (int) Cart_Item_Meta::get(
			$cart_item,
			Cart_Item_Meta::PARENT_PRODUCT_ID,
			isset( $cart_item['product_id'] ) ? $cart_item['product_id'] : 0
		);
		if ( $kit_id < 1 ) {
			return '';
		}

		$config = $this->repository->get( $kit_id );
		if ( null === $config ) {
			return '';
		}

		$config_array  = $config->to_array();
		$first         = $this->first_component_product( $cart_item, $config_array );
		$component_qty = $this->first_component_quantity( $cart_item );

		$extended_label = (string) apply_filters(
			'offerkit_bundle_parent_display_label',
			'',
			$config_array,
			$first,
			$component_qty
		);
		if ( '' !== $extended_label ) {
			return $extended_label;
		}

		$contents = $this->resolve_bundle_contents_label( $cart_item, $config_array );
		if ( '' !== $contents ) {
			return $contents;
		}

		$kit_product = function_exists( 'wc_get_product' ) ? wc_get_product( $kit_id ) : null;
		if ( $kit_product && method_exists( $kit_product, 'get_name' ) ) {
			$kit_name = trim( (string) $kit_product->get_name() );
			if ( '' !== $kit_name ) {
				return $kit_name;
			}
		}

		if ( $first && method_exists( $first, 'get_name' ) ) {
			return (string) $first->get_name();
		}

		return '';
	}

	/**
	 * Build a shopper-facing label from bundle component product names.
	 *
	 * Example: "Bike + Download Lime Juice" or "2 × Bike + Download Lime Juice".
	 *
	 * @param array                $cart_item Parent cart item.
	 * @param array<string, mixed> $config    Kit config.
	 * @return string
	 */
	private function resolve_bundle_contents_label( array $cart_item, array $config ) {
		unset( $config );

		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! function_exists( 'wc_get_product' ) ) {
			return '';
		}

		$instance_id = (string) Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::INSTANCE_ID, '' );
		if ( '' === $instance_id ) {
			return '';
		}

		$parent_qty = isset( $cart_item['quantity'] ) ? max( 1, (int) $cart_item['quantity'] ) : 1;
		$parts      = array();

		foreach ( WC()->cart->get_cart() as $item ) {
			if ( ! is_array( $item ) || ! Cart_Item_Meta::is_child( $item ) ) {
				continue;
			}
			if ( (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::INSTANCE_ID, '' ) !== $instance_id ) {
				continue;
			}

			$variation_id = isset( $item['variation_id'] ) ? (int) $item['variation_id'] : 0;
			$product_id   = isset( $item['product_id'] ) ? (int) $item['product_id'] : 0;
			$lookup_id    = $variation_id > 0 ? $variation_id : $product_id;
			$product      = $lookup_id > 0 ? wc_get_product( $lookup_id ) : null;
			if ( ! $product || ! method_exists( $product, 'get_name' ) ) {
				continue;
			}

			$name = trim( (string) $product->get_name() );
			if ( '' === $name ) {
				continue;
			}

			$line_qty   = isset( $item['quantity'] ) ? max( 1, (int) $item['quantity'] ) : 1;
			$per_bundle = (int) max( 1, (int) floor( $line_qty / $parent_qty ) );
			$parts[]    = $per_bundle > 1
				? sprintf(
					/* translators: 1: quantity, 2: product name */
					_x( '%1$d × %2$s', 'cart bundle component', 'offerkit-bundle-offers-for-woocommerce' ),
					$per_bundle,
					$name
				)
				: $name;
		}

		if ( empty( $parts ) ) {
			return '';
		}

		return implode( ' + ', $parts );
	}

	/**
	 * Merge an incoming fixed kit into an existing cart line with the same hash.
	 *
	 * @param array $parent_line  Parent line descriptor.
	 * @param array $child_lines  Child line descriptors.
	 * @return bool True when merged (caller should not add a new instance).
	 */
	private function merge_identical_fixed_bundle( array $parent_line, array $child_lines ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}

		$kit_id = (int) $parent_line['product_id'];
		$hash   = '';
		if ( isset( $parent_line['meta'][ Cart_Item_Meta::CONFIGURATION_HASH ] ) ) {
			$hash = (string) $parent_line['meta'][ Cart_Item_Meta::CONFIGURATION_HASH ];
		}
		if ( $kit_id < 1 || '' === $hash ) {
			return false;
		}

		$add_qty      = isset( $parent_line['quantity'] ) ? max( 1, (int) $parent_line['quantity'] ) : 1;
		$add_priced   = isset( $parent_line['meta'][ Cart_Item_Meta::ORIGINAL_PRICE ] )
			? (float) $parent_line['meta'][ Cart_Item_Meta::ORIGINAL_PRICE ]
			: ( isset( $parent_line['priced'] ) ? (float) $parent_line['priced'] : 0.0 );
		$add_discount = isset( $parent_line['meta'][ Cart_Item_Meta::DISCOUNT_AMOUNT ] )
			? (float) $parent_line['meta'][ Cart_Item_Meta::DISCOUNT_AMOUNT ]
			: 0.0;

		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( ! is_array( $item ) || ! Cart_Item_Meta::is_parent( $item ) ) {
				continue;
			}

			$parent_pid = (int) Cart_Item_Meta::get(
				$item,
				Cart_Item_Meta::PARENT_PRODUCT_ID,
				isset( $item['product_id'] ) ? $item['product_id'] : 0
			);
			if ( $parent_pid !== $kit_id ) {
				continue;
			}

			$existing_hash = (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::CONFIGURATION_HASH, '' );
			if ( $existing_hash !== $hash ) {
				continue;
			}

			$old_qty = isset( $item['quantity'] ) ? max( 1, (int) $item['quantity'] ) : 1;
			$new_qty = $old_qty + $add_qty;

			$this->syncing_quantities = true;
			try {
				WC()->cart->set_quantity( $key, $new_qty, false );

				$old_priced = (float) Cart_Item_Meta::get( $item, Cart_Item_Meta::ORIGINAL_PRICE, 0 );
				$old_disc   = (float) Cart_Item_Meta::get( $item, Cart_Item_Meta::DISCOUNT_AMOUNT, 0 );
				$this->write_cart_item_meta(
					$key,
					array(
						Cart_Item_Meta::ORIGINAL_PRICE  => $this->format_money( $old_priced + $add_priced ),
						Cart_Item_Meta::DISCOUNT_AMOUNT => $this->format_money( $old_disc + $add_discount ),
					)
				);

				$instance_id = (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::INSTANCE_ID, '' );
				foreach ( $child_lines as $child ) {
					if ( ! is_array( $child ) ) {
						continue;
					}
					$component_id = isset( $child['component_id'] ) ? (string) $child['component_id'] : '';
					if ( '' === $component_id || '' === $instance_id ) {
						continue;
					}

					$child_key = $this->find_child_cart_key( $instance_id, $component_id );
					if ( null === $child_key ) {
						continue;
					}

					$cart       = WC()->cart->get_cart();
					$child_item = isset( $cart[ $child_key ] ) && is_array( $cart[ $child_key ] ) ? $cart[ $child_key ] : null;
					if ( null === $child_item ) {
						continue;
					}

					$add_cq = isset( $child['quantity'] ) ? max( 1, (int) $child['quantity'] ) : 1;
					$old_cq = isset( $child_item['quantity'] ) ? max( 1, (int) $child_item['quantity'] ) : 1;
					WC()->cart->set_quantity( $child_key, $old_cq + $add_cq, false );

					$add_c_priced = isset( $child['meta'][ Cart_Item_Meta::ORIGINAL_PRICE ] )
						? (float) $child['meta'][ Cart_Item_Meta::ORIGINAL_PRICE ]
						: ( isset( $child['priced'] ) ? (float) $child['priced'] : 0.0 );
					$add_c_disc   = isset( $child['meta'][ Cart_Item_Meta::DISCOUNT_AMOUNT ] )
						? (float) $child['meta'][ Cart_Item_Meta::DISCOUNT_AMOUNT ]
						: 0.0;
					$old_c_priced = (float) Cart_Item_Meta::get( $child_item, Cart_Item_Meta::ORIGINAL_PRICE, 0 );
					$old_c_disc   = (float) Cart_Item_Meta::get( $child_item, Cart_Item_Meta::DISCOUNT_AMOUNT, 0 );

					$this->write_cart_item_meta(
						$child_key,
						array(
							Cart_Item_Meta::ORIGINAL_PRICE => $this->format_money( $old_c_priced + $add_c_priced ),
							Cart_Item_Meta::DISCOUNT_AMOUNT => $this->format_money( $old_c_disc + $add_c_disc ),
						)
					);
				}

				if ( method_exists( WC()->cart, 'calculate_totals' ) ) {
					WC()->cart->calculate_totals();
				}
			} finally {
				$this->syncing_quantities = false;
			}

			return true;
		}

		return false;
	}

	/**
	 * @param string $instance_id  Bundle instance id.
	 * @param string $component_id Component id.
	 * @return string|null Cart key.
	 */
	private function find_child_cart_key( $instance_id, $component_id ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return null;
		}

		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( ! is_array( $item ) || ! Cart_Item_Meta::is_child( $item ) ) {
				continue;
			}
			if ( (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::INSTANCE_ID, '' ) !== (string) $instance_id ) {
				continue;
			}
			if ( (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::COMPONENT_ID, '' ) !== (string) $component_id ) {
				continue;
			}
			return (string) $key;
		}

		return null;
	}

	/**
	 * Persist meta onto a live cart line and session.
	 *
	 * @param string               $cart_item_key Cart key.
	 * @param array<string, mixed> $meta          Meta map.
	 * @return void
	 */
	private function write_cart_item_meta( $cart_item_key, array $meta ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		if ( ! isset( WC()->cart->cart_contents[ $cart_item_key ] ) || ! is_array( WC()->cart->cart_contents[ $cart_item_key ] ) ) {
			return;
		}

		foreach ( $meta as $key => $value ) {
			WC()->cart->cart_contents[ $cart_item_key ][ $key ] = $value;
		}

		if ( method_exists( WC()->cart, 'set_session' ) ) {
			WC()->cart->set_session();
		}
	}

	/**
	 * Scale ORIGINAL_PRICE / DISCOUNT_AMOUNT for every line in a parent instance.
	 *
	 * @param mixed  $cart          Cart object.
	 * @param string $parent_key    Parent cart key.
	 * @param float  $factor        Multiplier (new_qty / old_qty).
	 * @return void
	 */
	private function scale_instance_line_totals( $cart, $parent_key, $factor ) {
		if ( ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) || $factor <= 0 ) {
			return;
		}

		$contents = $cart->get_cart();
		if ( ! isset( $contents[ $parent_key ] ) || ! is_array( $contents[ $parent_key ] ) ) {
			return;
		}

		$instance_id = (string) Cart_Item_Meta::get( $contents[ $parent_key ], Cart_Item_Meta::INSTANCE_ID, '' );
		if ( '' === $instance_id ) {
			return;
		}

		foreach ( $contents as $key => $item ) {
			if ( ! is_array( $item ) || ! Cart_Item_Meta::is_bundle_line( $item ) ) {
				continue;
			}
			if ( (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::INSTANCE_ID, '' ) !== $instance_id ) {
				continue;
			}

			$priced = (float) Cart_Item_Meta::get( $item, Cart_Item_Meta::ORIGINAL_PRICE, 0 );
			$disc   = (float) Cart_Item_Meta::get( $item, Cart_Item_Meta::DISCOUNT_AMOUNT, 0 );
			$this->write_cart_item_meta(
				(string) $key,
				array(
					Cart_Item_Meta::ORIGINAL_PRICE  => $this->format_money( $priced * $factor ),
					Cart_Item_Meta::DISCOUNT_AMOUNT => $this->format_money( $disc * $factor ),
				)
			);
		}
	}

	/**
	 * Scale child quantities for a parent instance.
	 *
	 * @param mixed $cart   Cart object.
	 * @param array $parent_item Parent cart item.
	 * @param float $factor Multiplier.
	 * @return void
	 */
	private function scale_instance_child_quantities( $cart, array $parent_item, $factor ) {
		if ( ! is_object( $cart ) || ! method_exists( $cart, 'set_quantity' ) || $factor <= 0 ) {
			return;
		}

		$instance_id = (string) Cart_Item_Meta::get( $parent_item, Cart_Item_Meta::INSTANCE_ID, '' );
		if ( '' === $instance_id ) {
			return;
		}

		foreach ( $cart->get_cart() as $key => $item ) {
			if ( ! is_array( $item ) || ! Cart_Item_Meta::is_child( $item ) ) {
				continue;
			}
			if ( (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::INSTANCE_ID, '' ) !== $instance_id ) {
				continue;
			}
			$old_cq = isset( $item['quantity'] ) ? max( 1, (int) $item['quantity'] ) : 1;
			$new_cq = max( 1, (int) round( $old_cq * $factor ) );
			$cart->set_quantity( $key, $new_cq, false );
		}
	}

	/**
	 * Build sale-price HTML (struck original + discounted) when a discount exists.
	 *
	 * @param array $cart_item      Cart item.
	 * @param bool  $for_line_total True for subtotal column; false for unit price.
	 * @return string|null Null when this filter should not override.
	 */
	private function format_bundle_sale_price_html( array $cart_item, $for_line_total ) {
		if ( ! Cart_Item_Meta::is_bundle_line( $cart_item ) ) {
			return null;
		}

		$mode = Cart_Item_Meta::get_display_mode( $cart_item );
		$hide = Cart_Item_Meta::DISPLAY_MODE_HIDE_CHILDREN === $mode;

		if ( Cart_Item_Meta::is_child( $cart_item ) && $hide ) {
			return null;
		}
		if ( Cart_Item_Meta::is_parent( $cart_item ) && ! $hide ) {
			return null;
		}

		$line_total    = Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::ORIGINAL_PRICE, null );
		$line_discount = Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::DISCOUNT_AMOUNT, null );
		if ( null === $line_total || ! is_numeric( $line_total ) ) {
			return null;
		}
		if ( null === $line_discount || ! is_numeric( $line_discount ) || (float) $line_discount <= 0 ) {
			return null;
		}

		$discounted = (float) $line_total;
		$original   = $discounted + (float) $line_discount;
		if ( $original <= $discounted ) {
			return null;
		}

		$qty = isset( $cart_item['quantity'] ) ? max( 1, (int) $cart_item['quantity'] ) : 1;
		if ( ! $for_line_total ) {
			$discounted = $discounted / $qty;
			$original   = $original / $qty;
		}

		if ( ! function_exists( 'wc_format_sale_price' ) || ! function_exists( 'wc_price' ) ) {
			return null;
		}

		return wc_format_sale_price( $original, $discounted );
	}

	/**
	 * @param float $amount Amount.
	 * @return string
	 */
	private function format_money( $amount ) {
		$amount = max( 0.0, (float) $amount );
		if ( function_exists( 'wc_format_decimal' ) ) {
			return (string) wc_format_decimal( $amount, 2 );
		}
		return Decimal_Math::money( $amount );
	}

	/**
	 * Remove existing instances of a kit from the cart.
	 *
	 * Parent removal cascades to child lines via cart_item_removed.
	 *
	 * @param int $kit_id Kit product ID.
	 * @return int Number of parent lines removed.
	 */
	private function remove_existing_instances_for_kit( $kit_id ) {
		$kit_id = (int) $kit_id;
		if ( $kit_id < 1 || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return 0;
		}

		$keys = array();
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( ! is_array( $item ) || ! Cart_Item_Meta::is_parent( $item ) ) {
				continue;
			}

			$parent_pid = (int) Cart_Item_Meta::get(
				$item,
				Cart_Item_Meta::PARENT_PRODUCT_ID,
				isset( $item['product_id'] ) ? $item['product_id'] : 0
			);
			if ( $parent_pid !== $kit_id ) {
				continue;
			}

			$keys[] = $key;
		}

		if ( empty( $keys ) ) {
			return 0;
		}

		foreach ( $keys as $key ) {
			WC()->cart->remove_cart_item( $key );
		}

		return count( $keys );
	}

	/**
	 * Quantity of the first child component for a parent cart line.
	 *
	 * @param array $cart_item Parent cart item.
	 * @return int
	 */
	private function first_component_quantity( array $cart_item ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return 1;
		}

		$instance_id = (string) Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::INSTANCE_ID, '' );
		if ( '' === $instance_id ) {
			return 1;
		}

		foreach ( WC()->cart->get_cart() as $item ) {
			if ( ! is_array( $item ) || ! Cart_Item_Meta::is_child( $item ) ) {
				continue;
			}
			if ( (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::INSTANCE_ID, '' ) !== $instance_id ) {
				continue;
			}
			return isset( $item['quantity'] ) ? max( 1, (int) $item['quantity'] ) : 1;
		}

		return 1;
	}

	/**
	 * @param array $cart_item Parent cart item.
	 * @return string
	 */
	private function resolve_parent_component_permalink( array $cart_item ) {
		$kit_id = (int) Cart_Item_Meta::get(
			$cart_item,
			Cart_Item_Meta::PARENT_PRODUCT_ID,
			isset( $cart_item['product_id'] ) ? $cart_item['product_id'] : 0
		);
		$config = $kit_id > 0 ? $this->repository->get( $kit_id ) : null;
		$first  = $this->first_component_product(
			$cart_item,
			null !== $config ? $config->to_array() : array()
		);
		if ( $first && method_exists( $first, 'get_permalink' ) ) {
			return (string) $first->get_permalink();
		}
		return '';
	}

	/**
	 * @param array $cart_item Parent cart item.
	 * @return string HTML image or empty.
	 */
	private function resolve_parent_component_image_html( array $cart_item ) {
		$kit_id = (int) Cart_Item_Meta::get(
			$cart_item,
			Cart_Item_Meta::PARENT_PRODUCT_ID,
			isset( $cart_item['product_id'] ) ? $cart_item['product_id'] : 0
		);
		$config = $kit_id > 0 ? $this->repository->get( $kit_id ) : null;
		$first  = $this->first_component_product(
			$cart_item,
			null !== $config ? $config->to_array() : array()
		);
		if ( $first && method_exists( $first, 'get_image' ) ) {
			return (string) $first->get_image( 'woocommerce_thumbnail' );
		}
		return '';
	}

	/**
	 * Prefer a sibling child line product; fall back to first config item.
	 *
	 * @param array                $cart_item Parent cart item.
	 * @param array<string, mixed> $config    Kit config.
	 * @return \WC_Product|null
	 */
	private function first_component_product( array $cart_item, array $config ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$instance_id = (string) Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::INSTANCE_ID, '' );
		if ( '' !== $instance_id ) {
			foreach ( WC()->cart->get_cart() as $item ) {
				if ( ! is_array( $item ) || ! Cart_Item_Meta::is_child( $item ) ) {
					continue;
				}
				if ( (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::INSTANCE_ID, '' ) !== $instance_id ) {
					continue;
				}
				$pid     = isset( $item['variation_id'] ) && (int) $item['variation_id'] > 0
					? (int) $item['variation_id']
					: (int) ( isset( $item['product_id'] ) ? $item['product_id'] : 0 );
				$product = $pid > 0 ? wc_get_product( $pid ) : null;
				if ( $product ) {
					return $product;
				}
			}
		}

		$items = isset( $config['items'] ) && is_array( $config['items'] ) ? $config['items'] : array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$variation_id = isset( $item['variationId'] ) ? (int) $item['variationId'] : 0;
			$product_id   = isset( $item['productId'] ) ? (int) $item['productId'] : 0;
			$lookup       = $variation_id > 0 ? $variation_id : $product_id;
			$product      = $lookup > 0 ? wc_get_product( $lookup ) : null;
			if ( $product ) {
				return $product;
			}
		}

		return null;
	}

	/**
	 * Persist OfferKit cart meta onto order line items (required for analytics).
	 *
	 * @param \WC_Order_Item_Product $item          Order line item.
	 * @param string                 $cart_item_key Cart key.
	 * @param array                  $values        Cart item values.
	 * @param \WC_Order              $order         Order.
	 * @return void
	 */
	public function checkout_create_order_line_item( $item, $cart_item_key, $values, $order ) {
		unset( $cart_item_key, $order );

		if ( ! is_object( $item ) || ! method_exists( $item, 'add_meta_data' ) || ! is_array( $values ) ) {
			return;
		}

		if ( ! Cart_Item_Meta::is_bundle_line( $values ) ) {
			return;
		}

		foreach ( Cart_Item_Meta::keys() as $key ) {
			if ( ! array_key_exists( $key, $values ) ) {
				continue;
			}
			$item->add_meta_data( $key, $values[ $key ], true );
		}
	}

	/**
	 * Parse selected items JSON from the request.
	 *
	 * @return array
	 */
	private function parse_selected_items_from_request() {
		$raw = null;

		if ( isset( $_REQUEST['offerkit_selected'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$raw = wp_unslash( $_REQUEST['offerkit_selected'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		} elseif ( isset( $_REQUEST['offerkit_items'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$raw = wp_unslash( $_REQUEST['offerkit_items'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		if ( null === $raw ) {
			return array();
		}

		if ( is_array( $raw ) ) {
			return $raw;
		}

		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}

		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * @param int $product_id Product id.
	 * @return bool
	 */
	private function is_bundle_product( $product_id ) {
		if ( $product_id < 1 || ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || ! method_exists( $product, 'get_type' ) ) {
			return false;
		}

		return Bundle_Product_Type::TYPE === $product->get_type();
	}

	/**
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @return \WP_Error|object
	 */
	private function error( $code, $message ) {
		if ( class_exists( 'WP_Error' ) ) {
			return new \WP_Error( $code, $message );
		}

		return (object) array(
			'errors' => array( $code => array( $message ) ),
		);
	}

	/**
	 * @param mixed $value Value.
	 * @return bool
	 */
	private function is_error( $value ) {
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $value ) ) {
			return true;
		}

		return is_object( $value ) && isset( $value->errors );
	}

	/**
	 * @param mixed $error Error object.
	 * @return string
	 */
	private function error_message( $error ) {
		if ( is_object( $error ) && method_exists( $error, 'get_error_message' ) ) {
			return (string) $error->get_error_message();
		}

		if ( is_object( $error ) && isset( $error->errors ) && is_array( $error->errors ) ) {
			$first = reset( $error->errors );
			if ( is_array( $first ) ) {
				$msg = reset( $first );
				return is_string( $msg ) ? $msg : '';
			}
		}

		return '';
	}
}
