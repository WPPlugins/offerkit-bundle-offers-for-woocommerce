<?php
/**
 * Dismissible post-activation onboarding notice.
 *
 * @package OfferKit
 */

namespace OfferKit\Admin\Onboarding;

use OfferKit\Admin\Menu;
use OfferKit\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Non-intrusive welcome notice pointing merchants to the Create offer wizard.
 */
final class Onboarding {

	/**
	 * Option: show onboarding after activation.
	 */
	const PENDING_OPTION = 'offerkit_onboarding_pending';

	/**
	 * User meta: dismissed flag.
	 */
	const DISMISSED_META = 'offerkit_onboarding_dismissed';

	/**
	 * Admin action to dismiss.
	 */
	const DISMISS_ACTION = 'offerkit_dismiss_onboarding';

	/**
	 * Register notice hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_notices', array( $this, 'render_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_notice_styles' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( $this, 'handle_dismiss' ) );
	}

	/**
	 * Whether the notice should display for the current user.
	 *
	 * @return bool
	 */
	private function should_show() {
		if ( ! Capabilities::current_user_can_manage() ) {
			return false;
		}

		if ( 'yes' !== get_option( self::PENDING_OPTION, 'no' ) ) {
			return false;
		}

		$user_id = get_current_user_id();
		if ( $user_id && get_user_meta( $user_id, self::DISMISSED_META, true ) ) {
			return false;
		}

		// Limit to WooCommerce / OfferKit / plugin screens.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}

		$allowed = array(
			'dashboard',
			'plugins',
			'woocommerce_page_offerkit',
			'product',
		);
		$id      = (string) $screen->id;
		$base    = (string) $screen->base;

		if ( in_array( $id, $allowed, true ) || in_array( $base, array( 'dashboard', 'plugins' ), true ) ) {
			return true;
		}

		if ( false !== strpos( $id, 'offerkit' ) || false !== strpos( $id, 'woocommerce' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Enqueue compact styles for the welcome notice.
	 *
	 * @return void
	 */
	public function enqueue_notice_styles() {
		if ( ! $this->should_show() ) {
			return;
		}

		$css = '
			.offerkit-onboarding {
				border-left-color: #2271b1;
				padding: 14px 16px;
			}
			.offerkit-onboarding__inner {
				display: flex;
				flex-wrap: wrap;
				align-items: center;
				justify-content: space-between;
				gap: 12px 20px;
			}
			.offerkit-onboarding__copy {
				margin: 0;
				flex: 1 1 280px;
				line-height: 1.5;
			}
			.offerkit-onboarding__copy strong {
				display: inline;
				font-size: 14px;
			}
			.offerkit-onboarding__actions {
				display: flex;
				flex-wrap: wrap;
				align-items: center;
				gap: 8px;
				margin: 0;
			}
			.offerkit-onboarding__actions .button {
				margin: 0;
			}
			.offerkit-onboarding__cta.button-primary {
				background: #2271b1;
				border-color: #2271b1;
				box-shadow: none;
				color: #fff;
				font-weight: 600;
				height: auto;
				line-height: 1.4;
				min-height: 36px;
				padding: 8px 16px;
				text-shadow: none;
			}
			.offerkit-onboarding__cta.button-primary:hover,
			.offerkit-onboarding__cta.button-primary:focus {
				background: #135e96;
				border-color: #135e96;
				color: #fff;
			}
			.offerkit-onboarding__actions .button-secondary {
				background: #fff;
				border-color: #2271b1;
				color: #2271b1;
				height: auto;
				line-height: 1.4;
				min-height: 36px;
				padding: 7px 14px;
			}
			.offerkit-onboarding__actions .button-secondary:hover,
			.offerkit-onboarding__actions .button-secondary:focus {
				background: #f0f6fc;
				border-color: #135e96;
				color: #135e96;
			}
		';

		wp_register_style( 'offerkit-onboarding', false, array(), OFFERKIT_VERSION );
		wp_enqueue_style( 'offerkit-onboarding' );
		wp_add_inline_style( 'offerkit-onboarding', $css );
	}

	/**
	 * Render the dismissible admin notice.
	 *
	 * @return void
	 */
	public function render_notice() {
		if ( ! $this->should_show() ) {
			return;
		}

		$create_url   = Menu::app_url( 'offers', array( 'action' => 'create' ) );
		$settings_url = Menu::app_url( 'settings' );
		$dismiss      = wp_nonce_url(
			admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ),
			self::DISMISS_ACTION
		);
		?>
		<div class="notice notice-info is-dismissible offerkit-onboarding">
			<div class="offerkit-onboarding__inner">
				<p class="offerkit-onboarding__copy">
					<strong><?php esc_html_e( 'Welcome to OfferKit', 'offerkit-bundle-offers-for-woocommerce' ); ?></strong>
					—
					<?php esc_html_e( 'Use the Create offer wizard to build your first kit in a few steps.', 'offerkit-bundle-offers-for-woocommerce' ); ?>
				</p>
				<p class="offerkit-onboarding__actions">
					<a class="button button-primary offerkit-onboarding__cta" href="<?php echo esc_url( $create_url ); ?>">
						<?php esc_html_e( 'Create your first bundle', 'offerkit-bundle-offers-for-woocommerce' ); ?>
					</a>
					<a class="button button-secondary" href="<?php echo esc_url( $settings_url ); ?>">
						<?php esc_html_e( 'Open settings', 'offerkit-bundle-offers-for-woocommerce' ); ?>
					</a>
					<a class="button button-secondary" href="<?php echo esc_url( $dismiss ); ?>">
						<?php esc_html_e( 'Dismiss', 'offerkit-bundle-offers-for-woocommerce' ); ?>
					</a>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Persist dismissal for the current user and clear the pending flag.
	 *
	 * @return void
	 */
	public function handle_dismiss() {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to dismiss this notice.', 'offerkit-bundle-offers-for-woocommerce' ) );
		}

		check_admin_referer( self::DISMISS_ACTION );

		$user_id = get_current_user_id();
		if ( $user_id ) {
			update_user_meta( $user_id, self::DISMISSED_META, '1' );
		}
		update_option( self::PENDING_OPTION, 'no', false );

		$redirect = wp_get_referer() ? wp_get_referer() : admin_url();
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Mark onboarding as pending (called from Activator).
	 *
	 * @return void
	 */
	public static function mark_pending() {
		update_option( self::PENDING_OPTION, 'yes', false );
	}
}
