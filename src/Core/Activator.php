<?php
/**
 * Plugin activation.
 *
 * @package OfferKit
 */

namespace OfferKit\Core;

use OfferKit\Admin\Onboarding\Onboarding;

defined( 'ABSPATH' ) || exit;

/**
 * Runs on plugin activation.
 */
final class Activator {

	/**
	 * Activate the plugin.
	 *
	 * @return void
	 */
	public static function activate() {
		update_option( 'offerkit_version', OFFERKIT_VERSION, false );

		update_option( 'offerkit_flush_rewrite_rules', '1', false );

		if ( ! get_option( 'offerkit_delete_data_on_uninstall' ) ) {
			add_option( 'offerkit_delete_data_on_uninstall', 'no', '', false );
		}

		Onboarding::mark_pending();
	}
}
