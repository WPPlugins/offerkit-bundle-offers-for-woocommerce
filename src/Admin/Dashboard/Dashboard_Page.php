<?php
/**
 * OfferKit unified admin app mount (WooCommerce → OfferKit).
 *
 * @package OfferKit
 */

namespace OfferKit\Admin\Dashboard;

use OfferKit\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Primary OfferKit admin page — React shell for all sections.
 */
final class Dashboard_Page {

	/**
	 * Render the admin app mount point.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'offerkit-bundle-offers-for-woocommerce' ) );
		}

		$tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'home'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action   = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$offer_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$allowed_tabs = array(
			'home',
			'offers',
			'analytics',
			'tools',
			'settings',
			'upgrade',
		);
		if ( ! in_array( $tab, $allowed_tabs, true ) ) {
			if ( 'csv' === $tab ) {
				$tab = 'tools';
			} elseif ( 'pro-analytics' === $tab ) {
				$tab = 'analytics';
			} else {
				$tab = 'home';
			}
		}

		if ( in_array( $action, array( 'create', 'edit' ), true ) ) {
			$tab = 'home';
		}
		if ( 'offers' === $tab ) {
			$tab = 'home';
		}

		$view = 'list';
		if ( 'create' === $action ) {
			$view = 'create';
		} elseif ( 'edit' === $action ) {
			$view = 'edit';
		}
		?>
		<div class="wrap offerkit-admin-wrap">
			<div
				id="offerkit-admin-app"
				data-tab="<?php echo esc_attr( $tab ); ?>"
				data-view="<?php echo esc_attr( $view ); ?>"
				data-offer-id="<?php echo esc_attr( (string) $offer_id ); ?>"
			></div>
		</div>
		<?php
	}
}
