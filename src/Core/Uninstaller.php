<?php
/**
 * Plugin data cleanup for Freemius after_uninstall.
 *
 * Freemius forbids uninstall.php — cleanup must run on after_uninstall
 * so uninstall events and feedback still reach Freemius.
 *
 * @package OfferKit
 */

namespace OfferKit\Core;

use OfferKit\Bundles\Schema\Schema_V1;

defined( 'ABSPATH' ) || exit;

/**
 * Multisite-safe OfferKit option/transient cleanup.
 */
final class Uninstaller {

	/**
	 * Freemius after_uninstall callback.
	 *
	 * @return void
	 */
	public static function cleanup() {
		if ( ! is_multisite() ) {
			self::cleanup_site();
			return;
		}

		$site_ids = get_sites(
			array(
				'fields'   => 'ids',
				'number'   => 0,
				'archived' => 0,
				'deleted'  => 0,
				'spam'     => 0,
			)
		);

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			self::cleanup_site();
			restore_current_blog();
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
				$wpdb->esc_like( '_site_transient_offerkit_' ) . '%',
				$wpdb->esc_like( '_site_transient_timeout_offerkit_' ) . '%'
			)
		);
	}

	/**
	 * Whether the merchant opted in to delete data on uninstall.
	 *
	 * @return bool
	 */
	private static function should_delete_data() {
		$value = get_option( 'offerkit_delete_data_on_uninstall', 'no' );
		return ( 'yes' === $value || true === $value || '1' === $value );
	}

	/**
	 * Delete OfferKit options and transients for the current site.
	 *
	 * Product bundle post meta is preserved by default.
	 *
	 * @return void
	 */
	private static function cleanup_site() {
		global $wpdb;

		$delete_data = self::should_delete_data();
		self::transition_bundle_products( $delete_data );

		delete_option( 'offerkit_flush_rewrite_rules' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_offerkit_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_offerkit_' ) . '%'
			)
		);

		if ( ! $delete_data ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$option_names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( 'offerkit_' ) . '%'
			)
		);

		if ( is_array( $option_names ) ) {
			foreach ( $option_names as $option_name ) {
				delete_option( $option_name );
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
				$wpdb->esc_like( '_offerkit_' ) . '%'
			)
		);

		// Order line item meta carries the same prefix. esc_like(): `_` is a LIKE wildcard.
		$order_itemmeta = $wpdb->prefix . 'woocommerce_order_itemmeta';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$has_itemmeta = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $order_itemmeta ) ) );
		if ( $has_itemmeta === $order_itemmeta ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE meta_key LIKE %s',
					$order_itemmeta,
					$wpdb->esc_like( '_offerkit_' ) . '%'
				)
			);
		}

		$analytics_table = $wpdb->prefix . 'offerkit_analytics';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$has_analytics = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $analytics_table ) ) );
		if ( $has_analytics === $analytics_table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes this plugin's table only after explicit merchant opt-in.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $analytics_table ) );
		}

		wp_clear_scheduled_hook( 'offerkit_flush_rewrite_rules' );
	}

	/**
	 * Remove kit products from the storefront before plugin data is unavailable.
	 *
	 * Retained configurations become drafts so the merchant can review and
	 * republish them after reinstalling. An explicit delete-data uninstall
	 * moves the corresponding product shells to Trash.
	 *
	 * @internal
	 *
	 * @param bool $delete_data Whether permanent plugin-data deletion is enabled.
	 * @return void
	 */
	public static function transition_bundle_products( $delete_data ) {
		$product_ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'future', 'pending', 'private', 'draft' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'orderby'        => 'none',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- canonical bundle marker in a one-time uninstall operation.
					array(
						'key'     => Schema_V1::META_SCHEMA_VERSION,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		if ( ! is_array( $product_ids ) ) {
			return;
		}

		foreach ( $product_ids as $product_id ) {
			$product_id = (int) $product_id;
			if ( $product_id < 1 ) {
				continue;
			}

			if ( $delete_data ) {
				wp_trash_post( $product_id );
				continue;
			}

			$product = get_post( $product_id );
			if ( ! $product || 'draft' === (string) $product->post_status ) {
				continue;
			}

			wp_update_post(
				array(
					'ID'          => $product_id,
					'post_status' => 'draft',
				)
			);
		}
	}
}
