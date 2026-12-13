<?php
/**
 * Free → Pro upgrade comparison page (static copy only).
 *
 * @package OfferKit
 */

namespace OfferKit\Freemius;

use OfferKit\Admin\Menu;
use OfferKit\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Restrained feature comparison and Freemius checkout link.
 *
 * Contains presentation data only — no Pro business logic.
 */
final class Upgrade_Page {

	/**
	 * Submenu slug.
	 */
	const SLUG = 'offerkit-upgrade';

	/**
	 * Register upgrade submenu under WooCommerce → OfferKit.
	 *
	 * @return void
	 */
	public static function register() {
		$page = new self();
		add_action( 'admin_menu', array( $page, 'register_menu' ), 70 );
	}

	/**
	 * Legacy submenu registration (disabled — Upgrade is a tab in the unified app).
	 *
	 * @return void
	 */
	public function register_menu() {
		// Intentionally empty: WooCommerce → OfferKit hosts all sections.
	}

	/**
	 * Static Free vs Pro comparison rows (presentation only).
	 *
	 * @return array<int, array{feature: string, free: string, pro: string}>
	 */
	public static function comparison_rows() {
		return array(
			array(
				'feature' => __( 'Product bundles with one clear discount', 'offerkit-bundle-offers-for-woocommerce' ),
				'free'    => __( 'Yes', 'offerkit-bundle-offers-for-woocommerce' ),
				'pro'     => __( 'Yes', 'offerkit-bundle-offers-for-woocommerce' ),
			),
			array(
				'feature' => __( 'Guided offer wizard + live preview', 'offerkit-bundle-offers-for-woocommerce' ),
				'free'    => __( 'Yes', 'offerkit-bundle-offers-for-woocommerce' ),
				'pro'     => __( 'Yes', 'offerkit-bundle-offers-for-woocommerce' ),
			),
			array(
				'feature' => __( 'Storefront widget, cart & order integrity', 'offerkit-bundle-offers-for-woocommerce' ),
				'free'    => __( 'Yes', 'offerkit-bundle-offers-for-woocommerce' ),
				'pro'     => __( 'Yes', 'offerkit-bundle-offers-for-woocommerce' ),
			),
			array(
				'feature' => __( 'Style presets', 'offerkit-bundle-offers-for-woocommerce' ),
				'free'    => __( 'Yes', 'offerkit-bundle-offers-for-woocommerce' ),
				'pro'     => __( 'Yes', 'offerkit-bundle-offers-for-woocommerce' ),
			),
			array(
				'feature' => __( 'Volume / quantity discounts', 'offerkit-bundle-offers-for-woocommerce' ),
				'free'    => __( '—', 'offerkit-bundle-offers-for-woocommerce' ),
				'pro'     => __( 'Yes', 'offerkit-bundle-offers-for-woocommerce' ),
			),
			array(
				'feature' => __( 'Shortcodes & block placement', 'offerkit-bundle-offers-for-woocommerce' ),
				'free'    => __( '—', 'offerkit-bundle-offers-for-woocommerce' ),
				'pro'     => __( 'Yes', 'offerkit-bundle-offers-for-woocommerce' ),
			),
			array(
				'feature' => __( 'Analytics dashboard', 'offerkit-bundle-offers-for-woocommerce' ),
				'free'    => __( '—', 'offerkit-bundle-offers-for-woocommerce' ),
				'pro'     => __( 'Yes', 'offerkit-bundle-offers-for-woocommerce' ),
			),
			array(
				'feature' => __( 'Complementary product offers', 'offerkit-bundle-offers-for-woocommerce' ),
				'free'    => __( '—', 'offerkit-bundle-offers-for-woocommerce' ),
				'pro'     => __( 'Yes', 'offerkit-bundle-offers-for-woocommerce' ),
			),
			array(
				'feature' => __( 'Gift with purchase', 'offerkit-bundle-offers-for-woocommerce' ),
				'free'    => __( '—', 'offerkit-bundle-offers-for-woocommerce' ),
				'pro'     => __( 'Yes', 'offerkit-bundle-offers-for-woocommerce' ),
			),
			array(
				'feature' => __( 'Offer scheduling', 'offerkit-bundle-offers-for-woocommerce' ),
				'free'    => __( '—', 'offerkit-bundle-offers-for-woocommerce' ),
				'pro'     => __( 'Yes', 'offerkit-bundle-offers-for-woocommerce' ),
			),
			array(
				'feature' => __( 'Dynamic campaigns & conditions', 'offerkit-bundle-offers-for-woocommerce' ),
				'free'    => __( '—', 'offerkit-bundle-offers-for-woocommerce' ),
				'pro'     => __( 'Yes', 'offerkit-bundle-offers-for-woocommerce' ),
			),
			array(
				'feature' => __( 'CSV bulk import / export', 'offerkit-bundle-offers-for-woocommerce' ),
				'free'    => __( 'JSON only', 'offerkit-bundle-offers-for-woocommerce' ),
				'pro'     => __( 'Yes', 'offerkit-bundle-offers-for-woocommerce' ),
			),
		);
	}

	/** Link to the separate Pro download for eligible stores. */
	public static function trial_url() {
		$fs = function_exists( 'offerkit_fs' ) ? offerkit_fs() : null;
		if ( ! is_object( $fs ) || ! method_exists( $fs, 'has_trial_plan' ) ) {
			return '';
		}

		return $fs->has_trial_plan() && ! $fs->is_trial_utilized() && ! $fs->is_trial() && ! $fs->can_use_premium_code() ? $fs->get_trial_url() : '';
	}

	/**
	 * Best-effort Freemius checkout / upgrade URL (no secrets).
	 *
	 * @return string
	 */
	public static function checkout_url() {
		if ( ! function_exists( 'offerkit_fs' ) ) {
			return 'https://wpvoid.com/';
		}

		$fs = offerkit_fs();
		if ( ! is_object( $fs ) ) {
			return 'https://wpvoid.com/';
		}

		if ( method_exists( $fs, 'checkout_url' ) ) {
			$period = defined( 'WP_FS__PERIOD_ANNUALLY' ) ? WP_FS__PERIOD_ANNUALLY : 'annual';
			try {
				$url = $fs->checkout_url( $period, false );
				if ( is_string( $url ) && '' !== $url ) {
					return $url;
				}
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			}
		}

		if ( method_exists( $fs, 'get_upgrade_url' ) ) {
			$url = $fs->get_upgrade_url();
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}

		if ( method_exists( $fs, 'pricing_url' ) ) {
			$url = $fs->pricing_url();
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}

		return 'https://wpvoid.com/';
	}

	/**
	 * Render the upgrade page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'offerkit-bundle-offers-for-woocommerce' ) );
		}

		$checkout = self::checkout_url();
		$trial    = self::trial_url();
		$rows     = self::comparison_rows();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Upgrade to OfferKit Pro', 'offerkit-bundle-offers-for-woocommerce' ); ?></h1>
			<p>
				<?php esc_html_e( 'The free plugin covers product bundles, the offer wizard, and storefront styling. Pro unlocks volume discounts, analytics, scheduling, shortcodes, and advanced offer types. The free plugin has no time limit.', 'offerkit-bundle-offers-for-woocommerce' ); ?>
			</p>

			<p>
				<?php if ( $trial ) : ?>
					<a class="button" href="<?php echo esc_url( $trial ); ?>"><?php esc_html_e( 'Try Pro free for 7 days', 'offerkit-bundle-offers-for-woocommerce' ); ?></a>
				<?php endif; ?>
				<a class="button button-primary" href="<?php echo esc_url( $checkout ); ?>">
					<?php esc_html_e( 'View Pro pricing / checkout', 'offerkit-bundle-offers-for-woocommerce' ); ?>
				</a>
			</p>

			<table class="widefat striped" style="max-width:800px;margin-top:1.5rem;">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Feature', 'offerkit-bundle-offers-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Free', 'offerkit-bundle-offers-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Pro', 'offerkit-bundle-offers-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td><?php echo esc_html( $row['feature'] ); ?></td>
							<td><?php echo esc_html( $row['free'] ); ?></td>
							<td><?php echo esc_html( $row['pro'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<p class="description" style="margin-top:1rem;">
				<?php esc_html_e( 'Licensing and checkout are handled by Freemius. The WordPress.org package does not include Pro implementation code.', 'offerkit-bundle-offers-for-woocommerce' ); ?>
			</p>
		</div>
		<?php
	}
}
