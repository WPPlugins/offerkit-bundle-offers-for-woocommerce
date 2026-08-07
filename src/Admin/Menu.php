<?php
/**
 * Admin menu registration.
 *
 * @package OfferKit
 */

namespace OfferKit\Admin;

use OfferKit\Admin\Dashboard\Dashboard_Page;
use OfferKit\Admin\Settings\Settings_Page;
use OfferKit\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the single OfferKit page under WooCommerce.
 *
 * Freemius menu.slug is `offerkit` (same slug). Sibling features are
 * in-app tabs — not separate wp-admin submenu items.
 */
final class Menu {

	/**
	 * WooCommerce top-level menu slug.
	 */
	const PARENT_SLUG = 'woocommerce';

	/**
	 * Unified admin page slug (must match Freemius menu.slug).
	 */
	const DASHBOARD_SLUG = 'offerkit';

	/**
	 * Settings page renderer (Settings API registration only).
	 *
	 * @var Settings_Page
	 */
	private $settings_page;

	/**
	 * Dashboard page renderer.
	 *
	 * @var Dashboard_Page
	 */
	private $dashboard_page;

	/**
	 * Constructor.
	 *
	 * @param Settings_Page|null  $settings_page  Settings page.
	 * @param Dashboard_Page|null $dashboard_page Dashboard page.
	 */
	public function __construct( ?Settings_Page $settings_page = null, ?Dashboard_Page $dashboard_page = null ) {
		$this->settings_page  = null !== $settings_page ? $settings_page : new Settings_Page();
		$this->dashboard_page = null !== $dashboard_page ? $dashboard_page : new Dashboard_Page();
	}

	/**
	 * Build a URL into the unified admin app.
	 *
	 * @param string               $tab  Tab id (home, offers, …).
	 * @param array<string, mixed> $args Extra query args.
	 * @return string
	 */
	public static function app_url( $tab = 'home', array $args = array() ) {
		$query = array_merge(
			array(
				'page' => self::DASHBOARD_SLUG,
				'tab'  => sanitize_key( $tab ),
			),
			$args
		);

		return add_query_arg( $query, admin_url( 'admin.php' ) );
	}

	/**
	 * Register menu hooks.
	 *
	 * @return void
	 */
	public function register() {
		$this->settings_page->register();
		add_action( 'admin_menu', array( $this, 'register_menu' ), 99 );
		// Freemius may re-label the shared slug; force the merchant-facing title late.
		add_action( 'admin_menu', array( $this, 'relabel_menu' ), 999 );
		add_filter( 'admin_body_class', array( $this, 'admin_body_class' ) );
		add_filter(
			'plugin_action_links_' . OFFERKIT_BASENAME,
			array( $this, 'add_settings_action_link' )
		);
	}

	/**
	 * Add a direct Settings link to the plugin row.
	 *
	 * @param array<string, string> $links Existing plugin action links.
	 * @return array<string, string>
	 */
	public function add_settings_action_link( array $links ) {
		$settings_link = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( self::app_url( 'home' ) ),
			esc_html__( 'Settings', 'offerkit-bundle-offers-for-woocommerce' )
		);

		return array_merge( array( 'settings' => $settings_link ), $links );
	}

	/**
	 * Body class for full-bleed admin chrome.
	 *
	 * @param string $classes Existing classes.
	 * @return string
	 */
	public function admin_body_class( $classes ) {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return $classes;
		}
		$screen = get_current_screen();
		if ( $screen && false !== strpos( (string) $screen->id, self::DASHBOARD_SLUG ) ) {
			$classes .= ' offerkit-admin-screen';
		}
		return $classes;
	}

	/**
	 * Register WooCommerce → Product Bundles.
	 *
	 * @return void
	 */
	public function register_menu() {
		if ( ! Capabilities::current_user_can_manage() ) {
			return;
		}

		add_submenu_page(
			self::PARENT_SLUG,
			__( 'Product Bundles', 'offerkit-bundle-offers-for-woocommerce' ),
			__( 'Product Bundles', 'offerkit-bundle-offers-for-woocommerce' ),
			Capabilities::manage_settings_cap(),
			self::DASHBOARD_SLUG,
			array( $this->dashboard_page, 'render' )
		);
	}

	/**
	 * Ensure the WooCommerce submenu label stays "Product Bundles".
	 *
	 * @return void
	 */
	public function relabel_menu() {
		global $submenu;

		if ( ! isset( $submenu[ self::PARENT_SLUG ] ) || ! is_array( $submenu[ self::PARENT_SLUG ] ) ) {
			return;
		}

		$label = __( 'Product Bundles', 'offerkit-bundle-offers-for-woocommerce' );

		foreach ( $submenu[ self::PARENT_SLUG ] as $index => $item ) {
			if ( ! is_array( $item ) || ! isset( $item[2] ) ) {
				continue;
			}
			if ( self::DASHBOARD_SLUG === $item[2] ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This hook intentionally updates WordPress's global submenu label in place.
				$submenu[ self::PARENT_SLUG ][ $index ][0] = $label;
			}
		}
	}
}
