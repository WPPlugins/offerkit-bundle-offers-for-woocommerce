<?php
/**
 * Plugin deactivation.
 *
 * @package OfferKit
 */

namespace OfferKit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Runs on plugin deactivation.
 */
final class Deactivator {

	/**
	 * Deactivate the plugin — clear OfferKit transients only.
	 *
	 * @return void
	 */
	public static function deactivate() {
		self::delete_transients();
	}

	/**
	 * Delete OfferKit-prefixed transients from the options table.
	 *
	 * @return void
	 */
	private static function delete_transients() {
		global $wpdb;

		if ( ! isset( $wpdb ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_offerkit_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_offerkit_' ) . '%'
			)
		);

		if ( is_multisite() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
					$wpdb->esc_like( '_site_transient_offerkit_' ) . '%',
					$wpdb->esc_like( '_site_transient_timeout_offerkit_' ) . '%'
				)
			);
		}
	}
}
