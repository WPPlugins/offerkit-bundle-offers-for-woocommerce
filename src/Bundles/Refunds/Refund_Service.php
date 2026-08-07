<?php
/**
 * Refund compatibility for OfferKit parent/child order lines.
 *
 * Free edition: valid standard WooCommerce refund/restock behaviour only.
 * No Pro refund assistant.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Refunds;

use OfferKit\Bundles\Cart\Cart_Item_Meta;
use OfferKit\Bundles\Orders\Order_Service;

defined( 'ABSPATH' ) || exit;

/**
 * Ensures refunds are not blocked and parent–child meta survives refunds.
 *
 * Stock restoration uses WooCommerce APIs when the restock flag is set.
 * Parent lines are $0 shells; restock targets priced child component products.
 */
final class Refund_Service {

	/**
	 * Register refund hooks when WooCommerce is available.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! function_exists( 'add_action' ) || ! function_exists( 'add_filter' ) ) {
			return;
		}

		add_filter( 'woocommerce_order_is_partially_refunded', array( $this, 'passthrough_bool' ), 5, 1 );

		add_action( 'woocommerce_refund_created', array( $this, 'on_refund_created' ), 10, 2 );
		add_action( 'woocommerce_order_refunded', array( $this, 'on_order_refunded' ), 10, 2 );
	}

	/**
	 * Passthrough helper so we do not alter WC refund eligibility flags.
	 *
	 * @param mixed $value Incoming filter value.
	 * @return mixed
	 */
	public function passthrough_bool( $value ) {
		return $value;
	}

	/**
	 * After a refund is created: preserve meta on refund lines; restock children when asked.
	 *
	 * @param int   $refund_id Refund order id.
	 * @param array $args      Refund args (may include restock_items).
	 * @return void
	 */
	public function on_refund_created( $refund_id, $args ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$refund = wc_get_order( $refund_id );
		if ( ! $refund || ! is_object( $refund ) ) {
			return;
		}

		$parent_order_id = method_exists( $refund, 'get_parent_id' ) ? (int) $refund->get_parent_id() : 0;
		$order           = $parent_order_id > 0 ? wc_get_order( $parent_order_id ) : null;

		$this->preserve_bundle_meta_on_refund_items( $refund, $order );

		$restock = is_array( $args ) && ! empty( $args['restock_items'] );
		if ( $restock && is_object( $refund ) && function_exists( 'do_action' ) ) {
			/**
			 * Fires after OfferKit acknowledges a restock-flagged refund.
			 * Listeners may call Refund_Service::restock_refunded_children() if needed.
			 *
			 * @param mixed $refund Refund order.
			 * @param array $args   Refund args.
			 */
			do_action( 'offerkit_refund_restock_requested', $refund, $args );
		}

		if ( $order ) {
			$this->maybe_note_children_when_parent_fully_refunded( $order, $refund );
			$this->warn_on_zero_value_component_refund( $order, $refund );
		}
	}

	/**
	 * Flag refunds that returned no money because they only touched $0 lines.
	 *
	 * In the default hide_children pricing model the parent line carries the
	 * whole bundle amount and components are $0.00. Refunding "1 of 3
	 * components" through WooCommerce's normal refund form therefore restocks
	 * the item and returns nothing to the customer, with no indication that
	 * nothing happened financially. Leave an explicit order note so the mistake
	 * is visible instead of silent.
	 *
	 * @param mixed $order  Parent order.
	 * @param mixed $refund Refund order.
	 * @return void
	 */
	private function warn_on_zero_value_component_refund( $order, $refund ) {
		if ( ! is_object( $refund ) || ! method_exists( $refund, 'get_items' ) ) {
			return;
		}
		if ( ! is_object( $order ) || ! method_exists( $order, 'add_order_note' ) ) {
			return;
		}

		$child_qty     = 0;
		$child_amount  = 0.0;
		$parent_amount = 0.0;

		foreach ( $refund->get_items( 'line_item' ) as $item ) {
			if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
				continue;
			}

			$role = (string) $item->get_meta( Cart_Item_Meta::ROLE, true );
			if ( '' === $role ) {
				continue;
			}

			$total = method_exists( $item, 'get_total' ) ? abs( (float) $item->get_total() ) : 0.0;
			if ( 'parent' === $role ) {
				$parent_amount += $total;
				continue;
			}

			$child_amount += $total;
			$child_qty    += method_exists( $item, 'get_quantity' ) ? abs( (int) $item->get_quantity() ) : 0;
		}

		if ( $child_qty < 1 || $child_amount > 0.0001 || $parent_amount > 0.0001 ) {
			return;
		}

		$order->add_order_note(
			__( 'OfferKit: this refund returned no money. Bundle components are recorded at 0.00 because the bundle line carries the full amount — refund against the bundle line itself to return funds to the customer. Stock was still adjusted.', 'offerkit-bundle-offers-for-woocommerce' )
		);
	}

	/**
	 * Order-level refund hook (status updates). Meta preservation is handled on create.
	 *
	 * @param int $order_id  Order id.
	 * @param int $refund_id Refund id.
	 * @return void
	 */
	public function on_order_refunded( $order_id, $refund_id ) {
		unset( $order_id, $refund_id );
		// Intentionally empty: free version relies on standard WC behaviour.
	}

	/**
	 * Copy missing OfferKit meta from original order items onto refund line items.
	 *
	 * @param mixed      $refund Refund order.
	 * @param mixed|null $order  Parent order.
	 * @return void
	 */
	public function preserve_bundle_meta_on_refund_items( $refund, $order = null ) {
		if ( ! is_object( $refund ) || ! method_exists( $refund, 'get_items' ) ) {
			return;
		}

		foreach ( $refund->get_items() as $refund_item ) {
			if ( ! is_object( $refund_item ) || ! method_exists( $refund_item, 'get_meta' ) ) {
				continue;
			}

			$keys = array_merge(
				Cart_Item_Meta::keys(),
				array( Order_Service::BUNDLE_LABEL, Order_Service::COMPONENT_LABEL )
			);

			$has_bundle = '' !== (string) $refund_item->get_meta( Cart_Item_Meta::INSTANCE_ID, true );
			if ( $has_bundle ) {
				continue;
			}

			$source = $this->resolve_source_order_item( $refund_item, $order );
			if ( null === $source ) {
				continue;
			}

			foreach ( $keys as $key ) {
				$value = $source->get_meta( $key, true );
				if ( '' === $value || null === $value ) {
					continue;
				}
				if ( '' === (string) $refund_item->get_meta( $key, true ) && method_exists( $refund_item, 'add_meta_data' ) ) {
					$refund_item->add_meta_data( $key, $value, true );
				}
			}

			if ( method_exists( $refund_item, 'save' ) ) {
				$refund_item->save();
			}
		}
	}

	/**
	 * Restock refunded child component products via WooCommerce stock APIs.
	 *
	 * Skips parent shells (not inventory-bearing in the parent-$0 model).
	 * Safe to call when WC already restocked: uses increase only for managing_stock products
	 * on refund line quantities; callers should invoke only when restock_items was requested.
	 *
	 * Note: WooCommerce's own refund restock usually runs first. This method is a
	 * targeted helper for child lines and is idempotent with respect to meta only —
	 * it does not double-adjust when the product does not manage stock.
	 *
	 * @param mixed $refund Refund order.
	 * @return void
	 */
	public function restock_refunded_children( $refund ) {
		if ( ! is_object( $refund ) || ! method_exists( $refund, 'get_items' ) ) {
			return;
		}

		if ( ! function_exists( 'wc_get_product' ) || ! function_exists( 'wc_update_product_stock' ) ) {
			return;
		}

		foreach ( $refund->get_items() as $item ) {
			if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
				continue;
			}

			$role = (string) $item->get_meta( Cart_Item_Meta::ROLE, true );
			if ( 'child' !== $role && ! $this->item_looks_like_child( $item ) ) {
				continue;
			}

			$qty = method_exists( $item, 'get_quantity' ) ? abs( (float) $item->get_quantity() ) : 0;
			if ( $qty <= 0 ) {
				continue;
			}

			$this->restock_order_item_via_wc( $item, $qty );
		}
	}

	/**
	 * Increase stock for an order/refund line item using WC APIs.
	 *
	 * @param mixed $item     Order or refund line item.
	 * @param float $quantity Quantity to restore.
	 * @return bool True when a stock increase was attempted.
	 */
	public function restock_order_item_via_wc( $item, $quantity ) {
		$quantity = abs( (float) $quantity );
		if ( $quantity <= 0 || ! is_object( $item ) ) {
			return false;
		}

		$product = null;
		if ( method_exists( $item, 'get_product' ) ) {
			$product = $item->get_product();
		}

		if ( ( ! $product || ! is_object( $product ) ) && method_exists( $item, 'get_product_id' ) && function_exists( 'wc_get_product' ) ) {
			$variation_id = method_exists( $item, 'get_variation_id' ) ? (int) $item->get_variation_id() : 0;
			$product_id   = $variation_id > 0 ? $variation_id : (int) $item->get_product_id();
			$product      = $product_id > 0 ? wc_get_product( $product_id ) : null;
		}

		if ( ! $product || ! is_object( $product ) ) {
			return false;
		}

		if ( method_exists( $product, 'managing_stock' ) && ! $product->managing_stock() ) {
			return false;
		}

		if ( ! function_exists( 'wc_update_product_stock' ) ) {
			return false;
		}

		wc_update_product_stock( $product, $quantity, 'increase' );

		return true;
	}

	/**
	 * When a parent shell is fully refunded, leave a note listing child lines (free: note only).
	 *
	 * @param mixed $order  WC order.
	 * @param mixed $refund WC refund.
	 * @return void
	 */
	public function maybe_note_children_when_parent_fully_refunded( $order, $refund ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_items' ) || ! is_object( $refund ) ) {
			return;
		}

		$refunded_parent_instances = array();
		if ( method_exists( $refund, 'get_items' ) ) {
			foreach ( $refund->get_items() as $item ) {
				if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
					continue;
				}
				if ( 'parent' !== (string) $item->get_meta( Cart_Item_Meta::ROLE, true ) ) {
					continue;
				}
				$instance = (string) $item->get_meta( Cart_Item_Meta::INSTANCE_ID, true );
				if ( '' !== $instance && $this->is_line_fully_refunded( $order, $item ) ) {
					$refunded_parent_instances[] = $instance;
				}
			}
		}

		$refunded_parent_instances = array_values( array_unique( $refunded_parent_instances ) );
		if ( empty( $refunded_parent_instances ) ) {
			return;
		}

		foreach ( $refunded_parent_instances as $instance_id ) {
			$child_names = array();
			foreach ( $order->get_items() as $item ) {
				if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
					continue;
				}
				if ( (string) $item->get_meta( Cart_Item_Meta::INSTANCE_ID, true ) !== $instance_id ) {
					continue;
				}
				if ( 'child' !== (string) $item->get_meta( Cart_Item_Meta::ROLE, true ) ) {
					continue;
				}
				$label = (string) $item->get_meta( Order_Service::COMPONENT_LABEL, true );
				if ( '' === $label && method_exists( $item, 'get_name' ) ) {
					$label = (string) $item->get_name();
				}
				if ( '' !== $label ) {
					$child_names[] = $label;
				}
			}

			if ( empty( $child_names ) || ! method_exists( $order, 'add_order_note' ) ) {
				continue;
			}

			$order->add_order_note(
				sprintf(
					/* translators: 1: bundle instance id, 2: comma-separated component names */
					__( 'OfferKit: parent line fully refunded for instance %1$s. Related components: %2$s. Refund or restock components separately if needed.', 'offerkit-bundle-offers-for-woocommerce' ),
					$instance_id,
					implode( ', ', $child_names )
				)
			);
		}
	}

	/**
	 * Whether the refunded quantity covers the original order line qty.
	 *
	 * @param mixed $order       Order.
	 * @param mixed $refund_item Refund line item.
	 * @return bool
	 */
	private function is_line_fully_refunded( $order, $refund_item ) {
		if ( ! is_object( $order ) || ! is_object( $refund_item ) ) {
			return false;
		}

		$refund_qty = method_exists( $refund_item, 'get_quantity' ) ? abs( (float) $refund_item->get_quantity() ) : 0;
		if ( $refund_qty <= 0 ) {
			return false;
		}

		$product_id   = method_exists( $refund_item, 'get_product_id' ) ? (int) $refund_item->get_product_id() : 0;
		$variation_id = method_exists( $refund_item, 'get_variation_id' ) ? (int) $refund_item->get_variation_id() : 0;
		$instance     = method_exists( $refund_item, 'get_meta' ) ? (string) $refund_item->get_meta( Cart_Item_Meta::INSTANCE_ID, true ) : '';

		foreach ( $order->get_items() as $item ) {
			if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
				continue;
			}
			if ( (string) $item->get_meta( Cart_Item_Meta::INSTANCE_ID, true ) !== $instance ) {
				continue;
			}
			if ( 'parent' !== (string) $item->get_meta( Cart_Item_Meta::ROLE, true ) ) {
				continue;
			}
			$item_pid = method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0;
			$item_vid = method_exists( $item, 'get_variation_id' ) ? (int) $item->get_variation_id() : 0;
			if ( $item_pid !== $product_id || $item_vid !== $variation_id ) {
				continue;
			}
			$ordered = method_exists( $item, 'get_quantity' ) ? (float) $item->get_quantity() : 0;
			return $refund_qty >= $ordered && $ordered > 0;
		}

		return $refund_qty > 0;
	}

	/**
	 * Resolve the original order item for a refund line.
	 *
	 * @param mixed      $refund_item Refund item.
	 * @param mixed|null $order       Parent order.
	 * @return object|null
	 */
	private function resolve_source_order_item( $refund_item, $order ) {
		if ( ! $order || ! is_object( $order ) || ! method_exists( $order, 'get_items' ) ) {
			return null;
		}

		$refunded_item_id = 0;
		if ( method_exists( $refund_item, 'get_meta' ) ) {
			$refunded_item_id = (int) $refund_item->get_meta( '_refunded_item_id', true );
		}

		if ( $refunded_item_id > 0 && method_exists( $order, 'get_item' ) ) {
			$source = $order->get_item( $refunded_item_id );
			if ( $source && is_object( $source ) && method_exists( $source, 'get_meta' ) ) {
				return $source;
			}
		}

		return null;
	}

	/**
	 * Heuristic when role meta missing but component id is present.
	 *
	 * @param mixed $item Item.
	 * @return bool
	 */
	private function item_looks_like_child( $item ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
			return false;
		}

		$component = (string) $item->get_meta( Cart_Item_Meta::COMPONENT_ID, true );
		$instance  = (string) $item->get_meta( Cart_Item_Meta::INSTANCE_ID, true );

		return '' !== $component && '' !== $instance;
	}
}
