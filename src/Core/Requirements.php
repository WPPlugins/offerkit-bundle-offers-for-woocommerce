<?php
/**
 * Runtime environment requirements.
 *
 * @package OfferKit
 */

namespace OfferKit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Checks PHP, WordPress, and WooCommerce requirements.
 */
final class Requirements {

	const MIN_PHP = '7.4';
	const MIN_WP  = '6.5';
	const MIN_WC  = '8.0';

	/**
	 * Whether all requirements are met.
	 *
	 * @return bool
	 */
	public static function met() {
		if ( version_compare( PHP_VERSION, self::MIN_PHP, '<' ) ) {
			return false;
		}

		global $wp_version;
		if ( ! isset( $wp_version ) || version_compare( $wp_version, self::MIN_WP, '<' ) ) {
			return false;
		}

		if ( ! self::is_woocommerce_active() ) {
			return false;
		}

		if ( ! defined( 'WC_VERSION' ) || version_compare( WC_VERSION, self::MIN_WC, '<' ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Hook admin notice when requirements are not met.
	 *
	 * @return void
	 */
	public static function admin_notice() {
		add_action( 'admin_notices', array( __CLASS__, 'render_admin_notice' ) );
	}

	/**
	 * Render the admin notice explaining missing requirements.
	 *
	 * @return void
	 */
	public static function render_admin_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$message = self::get_notice_message();
		if ( '' === $message ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			wp_kses_post( $message )
		);
	}

	/**
	 * Build a human-readable notice message.
	 *
	 * @return string
	 */
	private static function get_notice_message() {
		if ( version_compare( PHP_VERSION, self::MIN_PHP, '<' ) ) {
			return sprintf(
				/* translators: 1: required PHP version, 2: current PHP version */
				__( 'OfferKit requires PHP %1$s or higher. You are running PHP %2$s.', 'offerkit-bundle-offers-for-woocommerce' ),
				self::MIN_PHP,
				PHP_VERSION
			);
		}

		global $wp_version;
		if ( ! isset( $wp_version ) || version_compare( $wp_version, self::MIN_WP, '<' ) ) {
			return sprintf(
				/* translators: 1: required WordPress version, 2: current WordPress version */
				__( 'OfferKit requires WordPress %1$s or higher. You are running WordPress %2$s.', 'offerkit-bundle-offers-for-woocommerce' ),
				self::MIN_WP,
				isset( $wp_version ) ? $wp_version : __( 'unknown', 'offerkit-bundle-offers-for-woocommerce' )
			);
		}

		if ( ! self::is_woocommerce_active() ) {
			$install_url = wp_nonce_url(
				self_admin_url( 'update.php?action=install-plugin&plugin=woocommerce' ),
				'install-plugin_woocommerce'
			);
			$activate    = self::get_woocommerce_activate_url();

			if ( $activate ) {
				return sprintf(
					/* translators: %s: WooCommerce activate link */
					__( 'OfferKit requires WooCommerce to be active. <a href="%s">Activate WooCommerce</a>.', 'offerkit-bundle-offers-for-woocommerce' ),
					esc_url( $activate )
				);
			}

			return sprintf(
				/* translators: %s: WooCommerce install link */
				__( 'OfferKit requires WooCommerce %1$s or higher. <a href="%2$s">Install WooCommerce</a>.', 'offerkit-bundle-offers-for-woocommerce' ),
				self::MIN_WC,
				esc_url( $install_url )
			);
		}

		if ( ! defined( 'WC_VERSION' ) || version_compare( WC_VERSION, self::MIN_WC, '<' ) ) {
			return sprintf(
				/* translators: 1: required WooCommerce version, 2: current WooCommerce version */
				__( 'OfferKit requires WooCommerce %1$s or higher. You are running WooCommerce %2$s.', 'offerkit-bundle-offers-for-woocommerce' ),
				self::MIN_WC,
				defined( 'WC_VERSION' ) ? WC_VERSION : __( 'unknown', 'offerkit-bundle-offers-for-woocommerce' )
			);
		}

		return '';
	}

	/**
	 * Whether WooCommerce is active (single site or network).
	 *
	 * @return bool
	 */
	private static function is_woocommerce_active() {
		if ( class_exists( 'WooCommerce' ) ) {
			return true;
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( 'woocommerce/woocommerce.php' )
			|| ( is_multisite() && is_plugin_active_for_network( 'woocommerce/woocommerce.php' ) );
	}

	/**
	 * Activation URL when WooCommerce is installed but inactive.
	 *
	 * @return string|null
	 */
	private static function get_woocommerce_activate_url() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = get_plugins();
		if ( ! isset( $plugins['woocommerce/woocommerce.php'] ) ) {
			return null;
		}

		return wp_nonce_url(
			self_admin_url( 'plugins.php?action=activate&plugin=woocommerce/woocommerce.php' ),
			'activate-plugin_woocommerce/woocommerce.php'
		);
	}
}
