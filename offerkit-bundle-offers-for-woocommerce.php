<?php
/**
 * Plugin Name:       OfferKit - Product Bundle Offers for WooCommerce
 * Description:       Bundle WooCommerce products together, offer a discount and let shoppers choose sizes and quantities right on the product page.
 * Version:           1.0.2
 * Author:            WPVOID
 * Text Domain:       offerkit-bundle-offers-for-woocommerce
 * Domain Path:       /languages
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
   *
 * @package OfferKit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


if ( function_exists( 'offerkit_fs' ) ) {
	offerkit_fs()->set_basename( false, __FILE__ );
} else {
	/**
	 * DO NOT REMOVE THIS IF, IT IS ESSENTIAL FOR THE
	 * `function_exists` CALL ABOVE TO PROPERLY WORK.
	 */
	if ( ! function_exists( 'offerkit_fs' ) ) {
		define( 'OFFERKIT_VERSION', '1.0.2' );
		define( 'OFFERKIT_FILE', __FILE__ );
		define( 'OFFERKIT_PATH', plugin_dir_path( __FILE__ ) );
		define( 'OFFERKIT_URL', plugin_dir_url( __FILE__ ) );
		define( 'OFFERKIT_BASENAME', plugin_basename( __FILE__ ) );

		// Lightweight Free autoloader (no Composer).
		require_once OFFERKIT_PATH . 'src/Core/Autoloader.php';
		\OfferKit\Core\Autoloader::register_free();

		require_once OFFERKIT_PATH . 'src/Freemius/Bootstrap.php';

		// Custom cleanup via Freemius (do not ship uninstall.php).
		offerkit_fs()->add_action( 'after_uninstall', array( 'OfferKit\\Core\\Uninstaller', 'cleanup' ) );
	}

	register_activation_hook( __FILE__, array( 'OfferKit\\Core\\Activator', 'activate' ) );
	register_deactivation_hook( __FILE__, array( 'OfferKit\\Core\\Deactivator', 'deactivate' ) );

	add_action(
		'plugins_loaded',
		static function () {
			if ( ! OfferKit\Core\Requirements::met() ) {
				OfferKit\Core\Requirements::admin_notice();
				return;
			}
			OfferKit\Core\Plugin::instance()->boot();
		},
		20
	);
}
