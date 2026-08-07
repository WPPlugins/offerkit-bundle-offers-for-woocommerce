<?php
/**
 * Cart item meta keys and helpers for OfferKit parent/child lines.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Cart;

defined( 'ABSPATH' ) || exit;

/**
 * Constants and read/write helpers for cart item arrays.
 */
final class Cart_Item_Meta {

	/**
	 * Shared id linking parent + children for one add-to-cart instance.
	 */
	const INSTANCE_ID = '_offerkit_instance_id';

	/**
	 * Cart key of the parent line (children only).
	 */
	const PARENT_KEY = '_offerkit_parent_key';

	/**
	 * Bundle / parent product id.
	 */
	const PARENT_PRODUCT_ID = '_offerkit_parent_product_id';

	/**
	 * Configuration item id for a child component.
	 */
	const COMPONENT_ID = '_offerkit_component_id';

	/**
	 * Server-derived configuration hash.
	 */
	const CONFIGURATION_HASH = '_offerkit_configuration_hash';

	/**
	 * Authoritative server line total after discount allocation (decimal string).
	 *
	 * Used with quantity to enforce unit price; never trust client totals.
	 */
	const ORIGINAL_PRICE = '_offerkit_original_price';

	/**
	 * Discount allocated to this line (decimal string).
	 */
	const DISCOUNT_AMOUNT = '_offerkit_discount_amount';

	/**
	 * Cart/checkout visibility mode: hide_children|show_children.
	 */
	const DISPLAY_MODE = '_offerkit_display_mode';

	/**
	 * Role marker: parent|child.
	 */
	const ROLE = '_offerkit_role';

	/**
	 * JSON snapshot of what the bundle contained at purchase time (parent only).
	 *
	 * An order is an immutable record: editing or deleting the offer afterwards
	 * must not change what a past order says was sold. Stored as JSON so it
	 * survives the scalar-only cart→order meta copy.
	 */
	const BUNDLE_CONTENTS = '_offerkit_bundle_contents';

	/**
	 * Default display mode: hide child lines in cart for cleaner UX.
	 */
	const DISPLAY_MODE_HIDE_CHILDREN = 'hide_children';

	/**
	 * Show parent and child lines in cart.
	 */
	const DISPLAY_MODE_SHOW_CHILDREN = 'show_children';

	/**
	 * All known OfferKit cart meta keys.
	 *
	 * @return string[]
	 */
	public static function keys() {
		return array(
			self::INSTANCE_ID,
			self::PARENT_KEY,
			self::PARENT_PRODUCT_ID,
			self::COMPONENT_ID,
			self::CONFIGURATION_HASH,
			self::ORIGINAL_PRICE,
			self::DISCOUNT_AMOUNT,
			self::DISPLAY_MODE,
			self::ROLE,
			self::BUNDLE_CONTENTS,
		);
	}

	/**
	 * Read a meta value from a cart item array.
	 *
	 * @param array  $cart_item Cart item.
	 * @param string $key       Meta key.
	 * @param mixed  $fallback  Default when missing.
	 * @return mixed
	 */
	public static function get( array $cart_item, $key, $fallback = null ) {
		if ( array_key_exists( $key, $cart_item ) ) {
			return $cart_item[ $key ];
		}

		return $fallback;
	}

	/**
	 * Write a meta value onto a cart item array.
	 *
	 * @param array  $cart_item Cart item (by ref).
	 * @param string $key       Meta key.
	 * @param mixed  $value     Value.
	 * @return void
	 */
	public static function set( array &$cart_item, $key, $value ) {
		$cart_item[ $key ] = $value;
	}

	/**
	 * Merge meta into a cart item array (non-destructive for other keys).
	 *
	 * @param array $cart_item Cart item.
	 * @param array $meta      Meta map.
	 * @return array
	 */
	public static function merge( array $cart_item, array $meta ) {
		foreach ( $meta as $key => $value ) {
			$cart_item[ $key ] = $value;
		}

		return $cart_item;
	}

	/**
	 * Extract OfferKit meta from a cart item.
	 *
	 * @param array $cart_item Cart item.
	 * @return array<string, mixed>
	 */
	public static function extract( array $cart_item ) {
		$out = array();
		foreach ( self::keys() as $key ) {
			if ( array_key_exists( $key, $cart_item ) ) {
				$out[ $key ] = $cart_item[ $key ];
			}
		}

		return $out;
	}

	/**
	 * Whether the cart item is an OfferKit parent shell.
	 *
	 * @param array $cart_item Cart item.
	 * @return bool
	 */
	public static function is_parent( array $cart_item ) {
		$role = (string) self::get( $cart_item, self::ROLE, '' );
		if ( 'parent' === $role ) {
			return true;
		}

		$instance  = (string) self::get( $cart_item, self::INSTANCE_ID, '' );
		$component = (string) self::get( $cart_item, self::COMPONENT_ID, '' );

		return '' !== $instance && '' === $component && '' === (string) self::get( $cart_item, self::PARENT_KEY, '' );
	}

	/**
	 * Whether the cart item is an OfferKit child component.
	 *
	 * @param array $cart_item Cart item.
	 * @return bool
	 */
	public static function is_child( array $cart_item ) {
		$role = (string) self::get( $cart_item, self::ROLE, '' );
		if ( 'child' === $role ) {
			return true;
		}

		$instance  = (string) self::get( $cart_item, self::INSTANCE_ID, '' );
		$component = (string) self::get( $cart_item, self::COMPONENT_ID, '' );

		return '' !== $instance && '' !== $component;
	}

	/**
	 * Whether the cart item belongs to an OfferKit bundle instance.
	 *
	 * @param array $cart_item Cart item.
	 * @return bool
	 */
	public static function is_bundle_line( array $cart_item ) {
		return '' !== (string) self::get( $cart_item, self::INSTANCE_ID, '' );
	}

	/**
	 * Resolve display mode from cart item or default.
	 *
	 * @param array $cart_item Cart item.
	 * @return string
	 */
	public static function get_display_mode( array $cart_item ) {
		$mode = (string) self::get( $cart_item, self::DISPLAY_MODE, self::DISPLAY_MODE_HIDE_CHILDREN );
		if ( self::DISPLAY_MODE_SHOW_CHILDREN === $mode ) {
			return self::DISPLAY_MODE_SHOW_CHILDREN;
		}

		return self::DISPLAY_MODE_HIDE_CHILDREN;
	}
}
