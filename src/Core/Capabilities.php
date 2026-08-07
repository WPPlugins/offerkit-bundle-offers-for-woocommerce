<?php
/**
 * Capability helpers.
 *
 * @package OfferKit
 */

namespace OfferKit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Thin wrappers around WordPress capability checks used by OfferKit.
 */
final class Capabilities {

	/**
	 * Capability required to manage OfferKit settings.
	 *
	 * @return string
	 */
	public static function manage_settings_cap() {
		return 'manage_woocommerce';
	}

	/**
	 * Capability required to edit bundle products.
	 *
	 * @return string
	 */
	public static function edit_products_cap() {
		return 'edit_products';
	}

	/**
	 * Whether the current user can manage OfferKit settings.
	 *
	 * @return bool
	 */
	public static function current_user_can_manage() {
		return current_user_can( self::manage_settings_cap() );
	}

	/**
	 * Whether the current user can edit products (bundle builder).
	 *
	 * @return bool
	 */
	public static function current_user_can_edit_products() {
		return current_user_can( self::edit_products_cap() );
	}
}
