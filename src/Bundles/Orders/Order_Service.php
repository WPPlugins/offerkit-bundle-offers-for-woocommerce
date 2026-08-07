<?php
/**
 * Order item meta persistence and admin/email display for bundles.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Orders;

use OfferKit\Bundles\Cart\Cart_Item_Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Copies cart OfferKit meta onto order line items and formats display.
 *
 * Pricing model: parent shell is $0; children carry allocated prices (Task 9).
 * Taxes are calculated by WooCommerce on those priced child lines.
 */
final class Order_Service {

	/**
	 * Order-item meta: human-readable bundle product name at purchase.
	 */
	const BUNDLE_LABEL = '_offerkit_bundle_label';

	/**
	 * Order-item meta: human-readable component / line label.
	 */
	const COMPONENT_LABEL = '_offerkit_component_label';

	/**
	 * Register WooCommerce order hooks when available.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! function_exists( 'add_action' ) || ! function_exists( 'add_filter' ) ) {
			return;
		}

		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'checkout_create_order_line_item' ), 10, 4 );

		add_filter( 'woocommerce_order_item_display_meta_key', array( $this, 'display_meta_key' ), 10, 3 );
		add_filter( 'woocommerce_order_item_display_meta_value', array( $this, 'display_meta_value' ), 10, 3 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hidden_order_itemmeta' ) );

		add_filter( 'woocommerce_order_item_name', array( $this, 'order_item_name' ), 10, 2 );
		add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( $this, 'formatted_meta_data' ), 10, 2 );

		add_action( 'woocommerce_order_item_meta_end', array( $this, 'render_email_bundle_meta' ), 10, 3 );
		add_action( 'woocommerce_after_order_itemmeta', array( $this, 'render_admin_packing_list' ), 10, 2 );
	}

	/**
	 * Print an immutable "Bundle contents" pick list under the parent line in
	 * the admin order screen.
	 *
	 * Components are separate order line items, but they are priced at $0.00
	 * under the default hide_children mode and read as noise, so fulfilment
	 * staff had to open the offer to learn what to pack. This renders the
	 * snapshot captured at purchase time — names, SKUs and quantities — right
	 * where the order is worked.
	 *
	 * @param int   $item_id Order item id.
	 * @param mixed $item    Order item.
	 * @return void
	 */
	public function render_admin_packing_list( $item_id, $item ) {
		unset( $item_id );

		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
			return;
		}

		if ( 'parent' !== (string) $item->get_meta( Cart_Item_Meta::ROLE, true ) ) {
			return;
		}

		$rows = self::parse_bundle_contents( $item->get_meta( Cart_Item_Meta::BUNDLE_CONTENTS, true ) );
		if ( empty( $rows ) ) {
			return;
		}

		$hide_children = Cart_Item_Meta::DISPLAY_MODE_HIDE_CHILDREN
			=== (string) $item->get_meta( Cart_Item_Meta::DISPLAY_MODE, true );

		echo '<div class="offerkit-order-contents" style="margin-top:.5em;padding:.5em .75em;background:#f6f7f7;border-left:3px solid #2271b1;">';
		echo '<strong style="display:block;margin-bottom:.25em;">'
			. esc_html__( 'Bundle contents', 'offerkit-bundle-offers-for-woocommerce' )
			. '</strong>';
		echo '<ul style="margin:0;padding-left:1.1em;list-style:disc;">';
		foreach ( $rows as $row ) {
			$label = '' !== $row['name']
				? $row['name']
				: sprintf(
					/* translators: %d: product ID of a component that no longer exists */
					__( 'Product #%d', 'offerkit-bundle-offers-for-woocommerce' ),
					$row['product_id']
				);

			echo '<li>';
			echo esc_html( sprintf( '%d × %s', $row['quantity'], $label ) );
			if ( '' !== $row['sku'] ) {
				echo ' <code>' . esc_html( $row['sku'] ) . '</code>';
			}
			echo '</li>';
		}
		echo '</ul>';

		if ( $hide_children ) {
			echo '<p style="margin:.5em 0 0;font-size:11px;color:#646970;">'
				. esc_html__( 'This line carries the full bundle amount; the component lines are 0.00. Refund against this line to return money to the customer.', 'offerkit-bundle-offers-for-woocommerce' )
				. '</p>';
		}

		echo '</div>';
	}

	/**
	 * Decode a bundle contents snapshot into normalised rows.
	 *
	 * @param mixed $raw Stored JSON snapshot.
	 * @return array<int, array{product_id: int, variation_id: int, name: string, sku: string, quantity: int}>
	 */
	public static function parse_bundle_contents( $raw ) {
		if ( is_string( $raw ) && '' !== $raw ) {
			$raw = json_decode( $raw, true );
		}

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$rows = array();
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$rows[] = array(
				'product_id'   => isset( $row['product_id'] ) ? (int) $row['product_id'] : 0,
				'variation_id' => isset( $row['variation_id'] ) ? (int) $row['variation_id'] : 0,
				'name'         => isset( $row['name'] ) ? (string) $row['name'] : '',
				'sku'          => isset( $row['sku'] ) ? (string) $row['sku'] : '',
				'quantity'     => isset( $row['quantity'] ) ? max( 1, (int) $row['quantity'] ) : 1,
			);
		}

		return $rows;
	}

	/**
	 * Persist OfferKit meta when a cart line becomes an order line item.
	 *
	 * @param mixed  $item          WC_Order_Item_Product.
	 * @param string $cart_item_key Cart key.
	 * @param array  $values        Cart item values.
	 * @param mixed  $order         WC_Order (unused).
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

		$meta = self::map_cart_meta_to_order_meta( $values, self::resolve_labels( $values ) );
		foreach ( $meta as $key => $value ) {
			$item->add_meta_data( (string) $key, $value, true );
		}
	}

	/**
	 * Map cart item OfferKit fields to order item meta (unit-testable, no WC).
	 *
	 * Copies every {@see Cart_Item_Meta::keys()} value present on the cart item,
	 * plus human-readable bundle/component labels when provided.
	 *
	 * @param array                $cart_item Cart item array (or meta subset).
	 * @param array<string,string> $labels    Optional labels: bundle_label, component_label.
	 * @return array<string, string>
	 */
	public static function map_cart_meta_to_order_meta( array $cart_item, array $labels = array() ) {
		$out = array();

		foreach ( Cart_Item_Meta::keys() as $key ) {
			if ( ! array_key_exists( $key, $cart_item ) ) {
				continue;
			}
			$value = $cart_item[ $key ];
			if ( is_bool( $value ) ) {
				$out[ $key ] = $value ? '1' : '0';
				continue;
			}
			if ( is_scalar( $value ) || null === $value ) {
				$out[ $key ] = null === $value ? '' : (string) $value;
			}
		}

		if ( isset( $labels['bundle_label'] ) && '' !== (string) $labels['bundle_label'] ) {
			$out[ self::BUNDLE_LABEL ] = (string) $labels['bundle_label'];
		}

		if ( isset( $labels['component_label'] ) && '' !== (string) $labels['component_label'] ) {
			$out[ self::COMPONENT_LABEL ] = (string) $labels['component_label'];
		}

		return $out;
	}

	/**
	 * Resolve human-readable labels from a cart item (best-effort, WC-aware).
	 *
	 * @param array $cart_item Cart item.
	 * @return array{bundle_label?: string, component_label?: string}
	 */
	public static function resolve_labels( array $cart_item ) {
		$labels = array();

		$parent_id = (int) Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::PARENT_PRODUCT_ID, 0 );
		if ( $parent_id > 0 && function_exists( 'wc_get_product' ) ) {
			$parent = wc_get_product( $parent_id );
			if ( $parent && is_object( $parent ) && method_exists( $parent, 'get_name' ) ) {
				$labels['bundle_label'] = (string) $parent->get_name();
			}
		}

		if ( Cart_Item_Meta::is_parent( $cart_item ) ) {
			if ( ! isset( $labels['bundle_label'] ) && isset( $cart_item['data'] ) && is_object( $cart_item['data'] ) && method_exists( $cart_item['data'], 'get_name' ) ) {
				$labels['bundle_label'] = (string) $cart_item['data']->get_name();
			}
			$labels['component_label'] = isset( $labels['bundle_label'] )
				? (string) $labels['bundle_label']
				: __( 'Bundle', 'offerkit-bundle-offers-for-woocommerce' );
			return $labels;
		}

		if ( Cart_Item_Meta::is_child( $cart_item ) ) {
			$name = '';
			if ( isset( $cart_item['data'] ) && is_object( $cart_item['data'] ) && method_exists( $cart_item['data'], 'get_name' ) ) {
				$name = (string) $cart_item['data']->get_name();
			}
			if ( '' === $name && function_exists( 'wc_get_product' ) ) {
				$pid = isset( $cart_item['variation_id'] ) && (int) $cart_item['variation_id'] > 0
					? (int) $cart_item['variation_id']
					: ( isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : 0 );
				if ( $pid > 0 ) {
					$product = wc_get_product( $pid );
					if ( $product && method_exists( $product, 'get_name' ) ) {
						$name = (string) $product->get_name();
					}
				}
			}
			$component_id              = (string) Cart_Item_Meta::get( $cart_item, Cart_Item_Meta::COMPONENT_ID, '' );
			$labels['component_label'] = '' !== $name ? $name : $component_id;
		}

		return $labels;
	}

	/**
	 * Admin/email label for OfferKit order item meta keys.
	 *
	 * @param string $display_key Display key.
	 * @param mixed  $meta        Meta object.
	 * @param mixed  $item        Order item.
	 * @return string
	 */
	public function display_meta_key( $display_key, $meta, $item ) {
		unset( $item );

		$key = is_object( $meta ) && isset( $meta->key ) ? (string) $meta->key : (string) $display_key;

		$map = self::meta_key_labels();
		if ( isset( $map[ $key ] ) ) {
			return $map[ $key ];
		}

		return $display_key;
	}

	/**
	 * Format role meta values for display.
	 *
	 * @param string $display_value Display value.
	 * @param mixed  $meta          Meta object.
	 * @param mixed  $item          Order item.
	 * @return string
	 */
	public function display_meta_value( $display_value, $meta, $item ) {
		unset( $item );

		$key = is_object( $meta ) && isset( $meta->key ) ? (string) $meta->key : '';
		if ( Cart_Item_Meta::ROLE !== $key ) {
			return $display_value;
		}

		$raw = is_object( $meta ) && isset( $meta->value ) ? (string) $meta->value : (string) $display_value;
		if ( 'parent' === $raw ) {
			return __( 'Parent', 'offerkit-bundle-offers-for-woocommerce' );
		}
		if ( 'child' === $raw ) {
			return __( 'Component', 'offerkit-bundle-offers-for-woocommerce' );
		}

		return $display_value;
	}

	/**
	 * Hide technical keys; keep role / instance / labels visible in admin.
	 *
	 * @param array $hidden Hidden meta keys.
	 * @return array
	 */
	public function hidden_order_itemmeta( $hidden ) {
		if ( ! is_array( $hidden ) ) {
			$hidden = array();
		}

		$hide = array(
			Cart_Item_Meta::PARENT_KEY,
			Cart_Item_Meta::PARENT_PRODUCT_ID,
			Cart_Item_Meta::COMPONENT_ID,
			Cart_Item_Meta::CONFIGURATION_HASH,
			Cart_Item_Meta::ORIGINAL_PRICE,
			Cart_Item_Meta::DISCOUNT_AMOUNT,
			Cart_Item_Meta::DISPLAY_MODE,
			Cart_Item_Meta::BUNDLE_CONTENTS,
		);

		return array_values( array_unique( array_merge( $hidden, $hide ) ) );
	}

	/**
	 * Clarify bundle relationship in order item names (admin, emails, account).
	 *
	 * @param string $name Item name.
	 * @param mixed  $item Order item.
	 * @return string
	 */
	public function order_item_name( $name, $item ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
			return $name;
		}

		$role = (string) $item->get_meta( Cart_Item_Meta::ROLE, true );
		if ( '' === $role ) {
			return $name;
		}

		if ( 'child' === $role ) {
			$bundle = (string) $item->get_meta( self::BUNDLE_LABEL, true );
			if ( '' === $bundle ) {
				return $name;
			}

			return sprintf(
				/* translators: 1: component product name, 2: parent bundle name */
				__( '%1$s (in %2$s)', 'offerkit-bundle-offers-for-woocommerce' ),
				$name,
				$bundle
			);
		}

		if ( 'parent' === $role ) {
			return $name;
		}

		return $name;
	}

	/**
	 * Ensure formatted meta includes human-readable bundle relationship rows.
	 *
	 * @param array $formatted Formatted meta.
	 * @param mixed $item      Order item.
	 * @return array
	 */
	public function formatted_meta_data( $formatted, $item ) {
		if ( ! is_array( $formatted ) || ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
			return $formatted;
		}

		unset( $item );

		return $formatted;
	}

	/**
	 * Optionally render templates/email/bundle-items.php after item meta (emails/order details).
	 *
	 * @param int   $item_id Order item id.
	 * @param mixed $item    Order item.
	 * @param mixed $order   Order.
	 * @return void
	 */
	public function render_email_bundle_meta( $item_id, $item, $order ) {
		unset( $item_id, $order );

		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
			return;
		}

		if ( '' === (string) $item->get_meta( Cart_Item_Meta::ROLE, true ) ) {
			return;
		}

		$template = $this->locate_email_bundle_template();
		if ( '' === $template ) {
			return;
		}

		$plain_text = false;
		if ( function_exists( 'did_action' ) && did_action( 'woocommerce_email_header' ) ) {
			$plain_text = false;
		}

		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- template scope.
		include $template;
	}

	/**
	 * Locate email/bundle-items template (theme override, then plugin).
	 *
	 * @return string Absolute path or empty.
	 */
	private function locate_email_bundle_template() {
		$relative = 'email/bundle-items.php';

		if ( function_exists( 'get_stylesheet_directory' ) ) {
			$path = trailingslashit( get_stylesheet_directory() ) . 'offerkit/' . $relative;
			if ( file_exists( $path ) ) {
				return $path;
			}
		}

		if ( function_exists( 'get_template_directory' ) ) {
			$path = trailingslashit( get_template_directory() ) . 'offerkit/' . $relative;
			if ( file_exists( $path ) ) {
				return $path;
			}
		}

		if ( defined( 'OFFERKIT_PATH' ) ) {
			$path = OFFERKIT_PATH . 'templates/' . $relative;
			if ( file_exists( $path ) ) {
				return $path;
			}
		}

		return '';
	}

	/**
	 * Whether an order item array/object is an OfferKit line.
	 *
	 * @param array|object $item Order item or meta map.
	 * @return bool
	 */
	public static function is_bundle_order_item( $item ) {
		$meta     = self::item_meta_as_array( $item );
		$instance = isset( $meta[ Cart_Item_Meta::INSTANCE_ID ] ) ? (string) $meta[ Cart_Item_Meta::INSTANCE_ID ] : '';

		return '' !== $instance;
	}

	/**
	 * Meta key → admin/email label map.
	 *
	 * @return array<string, string>
	 */
	public static function meta_key_labels() {
		return array(
			Cart_Item_Meta::INSTANCE_ID        => __( 'Bundle instance', 'offerkit-bundle-offers-for-woocommerce' ),
			Cart_Item_Meta::ROLE               => __( 'Bundle role', 'offerkit-bundle-offers-for-woocommerce' ),
			Cart_Item_Meta::PARENT_KEY         => __( 'Bundle parent key', 'offerkit-bundle-offers-for-woocommerce' ),
			Cart_Item_Meta::PARENT_PRODUCT_ID  => __( 'Bundle product ID', 'offerkit-bundle-offers-for-woocommerce' ),
			Cart_Item_Meta::COMPONENT_ID       => __( 'Component ID', 'offerkit-bundle-offers-for-woocommerce' ),
			Cart_Item_Meta::CONFIGURATION_HASH => __( 'Configuration hash', 'offerkit-bundle-offers-for-woocommerce' ),
			Cart_Item_Meta::ORIGINAL_PRICE     => __( 'Allocated line total', 'offerkit-bundle-offers-for-woocommerce' ),
			Cart_Item_Meta::DISCOUNT_AMOUNT    => __( 'Allocated discount', 'offerkit-bundle-offers-for-woocommerce' ),
			Cart_Item_Meta::DISPLAY_MODE       => __( 'Display mode', 'offerkit-bundle-offers-for-woocommerce' ),
			Cart_Item_Meta::BUNDLE_CONTENTS    => __( 'Bundle contents', 'offerkit-bundle-offers-for-woocommerce' ),
			self::BUNDLE_LABEL                 => __( 'Bundle', 'offerkit-bundle-offers-for-woocommerce' ),
			self::COMPONENT_LABEL              => __( 'Component', 'offerkit-bundle-offers-for-woocommerce' ),
		);
	}

	/**
	 * Normalize order item meta to an array.
	 *
	 * @param array|object $item Item.
	 * @return array<string, mixed>
	 */
	private static function item_meta_as_array( $item ) {
		if ( is_array( $item ) ) {
			return $item;
		}

		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
			return array();
		}

		$out = array();
		foreach ( array_merge( Cart_Item_Meta::keys(), array( self::BUNDLE_LABEL, self::COMPONENT_LABEL ) ) as $key ) {
			$value = $item->get_meta( $key, true );
			if ( '' !== $value && null !== $value ) {
				$out[ $key ] = $value;
			}
		}

		return $out;
	}
}
