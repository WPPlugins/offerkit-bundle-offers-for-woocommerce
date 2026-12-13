<?php
/**
 * Free-tier service provider.
 *
 * @package OfferKit
 */

namespace OfferKit\Core;

defined( 'ABSPATH' ) || exit;

use OfferKit\Admin\Analytics\Free_Analytics;
use OfferKit\Admin\Dashboard\Dashboard_Page;
use OfferKit\Admin\Diagnostics\Diagnostics_Page;
use OfferKit\Admin\Import_Export\Json_Import_Export;
use OfferKit\Admin\Menu;
use OfferKit\Admin\Offers\Offer_Wizard_Ajax;
use OfferKit\Admin\Onboarding\Onboarding;
use OfferKit\Admin\Product_Data\Product_Data_Panel;
use OfferKit\Admin\Settings\Settings_Page;
use OfferKit\Bundles\Cart\Cart_Hooks;
use OfferKit\Bundles\Cart\Cart_Service;
use OfferKit\Bundles\Checkout\Checkout_Validator;
use OfferKit\Bundles\Contracts\Meta_Store_Interface;
use OfferKit\Bundles\Inventory\Inventory_Service;
use OfferKit\Bundles\Inventory\Stock_Lookup_Interface;
use OfferKit\Bundles\Inventory\WooCommerce_Stock_Lookup;
use OfferKit\Bundles\Orders\Order_Service;
use OfferKit\Bundles\Pricing\Decimal_Math;
use OfferKit\Bundles\Pricing\Line_Items_Resolver;
use OfferKit\Bundles\Pricing\Price_Lookup_Interface;
use OfferKit\Bundles\Pricing\Pricing_Engine;
use OfferKit\Bundles\Pricing\WooCommerce_Price_Lookup;
use OfferKit\Bundles\Product_Type\Bundle_Product_Type;
use OfferKit\Bundles\Refunds\Refund_Service;
use OfferKit\Bundles\Repository\Bundle_Repository;
use OfferKit\Bundles\Repository\Wp_Meta_Store;
use OfferKit\Bundles\Types\Fixed\Fixed_Bundle_Type;
use OfferKit\Bundles\Types\Type_Registry;
use OfferKit\Bundles\Validation\Configuration_Validator;
use OfferKit\Compatibility\Cart_Checkout_Blocks;
use OfferKit\Compatibility\Coupons;
use OfferKit\Compatibility\HPOS;
use OfferKit\Compatibility\Taxes;
use OfferKit\Freemius\Upgrade_Page;
use OfferKit\Privacy\Privacy_Policy;
use OfferKit\REST\Bundle_Controller;
use OfferKit\REST\Offers_Controller;
use OfferKit\REST\Price_Preview_Controller;
use OfferKit\REST\Product_Search_Controller;
use OfferKit\Storefront\Offer_Placement;
use OfferKit\Storefront\Renderer;
use OfferKit\Storefront\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Registers free OfferKit services.
 */
final class Free_Service_Provider implements Service_Provider_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function register( Container $container ) {
		$container->bind(
			Decimal_Math::class,
			static function () {
				return new Decimal_Math();
			}
		);

		$container->bind(
			Price_Lookup_Interface::class,
			static function ( Container $c ) {
				return new WooCommerce_Price_Lookup( $c->get( Decimal_Math::class ) );
			}
		);

		$container->bind(
			Line_Items_Resolver::class,
			static function ( Container $c ) {
				return new Line_Items_Resolver(
					$c->get( Price_Lookup_Interface::class ),
					$c->get( Decimal_Math::class )
				);
			}
		);

		$container->bind(
			Pricing_Engine::class,
			static function ( Container $c ) {
				return new Pricing_Engine(
					$c->get( Line_Items_Resolver::class ),
					$c->get( Decimal_Math::class )
				);
			}
		);

		$container->bind(
			Stock_Lookup_Interface::class,
			static function () {
				return new WooCommerce_Stock_Lookup();
			}
		);

		$container->bind(
			Inventory_Service::class,
			static function ( Container $c ) {
				return new Inventory_Service( $c->get( Stock_Lookup_Interface::class ) );
			}
		);

		$container->bind(
			Cart_Service::class,
			static function () {
				return new Cart_Service();
			}
		);

		$container->bind(
			Order_Service::class,
			static function () {
				return new Order_Service();
			}
		);

		$container->bind(
			Refund_Service::class,
			static function () {
				return new Refund_Service();
			}
		);

		$container->bind(
			Taxes::class,
			static function () {
				return new Taxes();
			}
		);

		$container->bind(
			Coupons::class,
			static function () {
				return new Coupons();
			}
		);

		$container->bind(
			Type_Registry::class,
			static function ( Container $c ) {
				$engine    = $c->get( Pricing_Engine::class );
				$inventory = $c->get( Inventory_Service::class );
				$cart      = $c->get( Cart_Service::class );
				$registry  = new Type_Registry();
				$registry->register( new Fixed_Bundle_Type( $engine, $inventory, $cart ) );
				return $registry;
			}
		);

		$container->bind(
			Meta_Store_Interface::class,
			static function () {
				return new Wp_Meta_Store();
			}
		);

		$container->bind(
			Configuration_Validator::class,
			static function () {
				return new Configuration_Validator();
			}
		);

		$container->bind(
			Bundle_Repository::class,
			static function ( Container $c ) {
				return new Bundle_Repository(
					$c->get( Meta_Store_Interface::class ),
					$c->get( Configuration_Validator::class )
				);
			}
		);

		$container->bind(
			Templates::class,
			static function () {
				return new Templates();
			}
		);

		$container->bind(
			Renderer::class,
			static function ( Container $c ) {
				return new Renderer(
					$c->get( Bundle_Repository::class ),
					$c->get( Type_Registry::class ),
					$c->get( Pricing_Engine::class ),
					$c->get( Inventory_Service::class ),
					$c->get( Templates::class )
				);
			}
		);

		$container->bind(
			HPOS::class,
			static function () {
				return new HPOS();
			}
		);

		$container->bind(
			Cart_Checkout_Blocks::class,
			static function () {
				return new Cart_Checkout_Blocks();
			}
		);

		$container->bind(
			Settings_Page::class,
			static function () {
				return new Settings_Page();
			}
		);

		$container->bind(
			Json_Import_Export::class,
			static function ( Container $c ) {
				return new Json_Import_Export(
					$c->get( Bundle_Repository::class ),
					$c->get( Configuration_Validator::class )
				);
			}
		);

		$container->bind(
			Diagnostics_Page::class,
			static function ( Container $c ) {
				return new Diagnostics_Page( $c->get( Json_Import_Export::class ) );
			}
		);

		$container->bind(
			Onboarding::class,
			static function () {
				return new Onboarding();
			}
		);

		$container->bind(
			Free_Analytics::class,
			static function () {
				return new Free_Analytics();
			}
		);

		$container->bind(
			Privacy_Policy::class,
			static function () {
				return new Privacy_Policy();
			}
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function boot( Container $container ) {
		$product_type = new Bundle_Product_Type();
		$product_type->register();

		$panel = new Product_Data_Panel(
			$container->get( Bundle_Repository::class ),
			$container->get( Configuration_Validator::class ),
			$container->get( Meta_Store_Interface::class ),
			$container->get( Type_Registry::class )
		);
		$panel->register();

		$wizard_ajax = new Offer_Wizard_Ajax(
			$container->get( Bundle_Repository::class ),
			$container->get( Configuration_Validator::class ),
			$container->get( Meta_Store_Interface::class ),
			$container->get( Type_Registry::class )
		);
		$wizard_ajax->register();

		$menu = new Menu(
			$container->get( Settings_Page::class ),
			new Dashboard_Page()
		);
		$menu->register();

		$container->get( Json_Import_Export::class )->register();
		$container->get( Diagnostics_Page::class )->register();
		$container->get( Onboarding::class )->register();
		$container->get( Free_Analytics::class )->register();
		$container->get( Privacy_Policy::class )->register();
		Upgrade_Page::register();

		$renderer = $container->get( Renderer::class );
		$renderer->register();

		add_action( 'admin_init', array( self::class, 'run_placement_resync' ) );

		$assets = new Assets(
			static function ( array $localize ) use ( $container ) {
				$product_id = isset( $localize['productId'] ) ? (int) $localize['productId'] : 0;
				if ( $product_id < 1 ) {
					return $localize;
				}

				$repository = $container->get( Bundle_Repository::class );
				$config     = $repository->get( $product_id );
				if ( null === $config ) {
					return $localize;
				}

				$pricing             = $config->get_pricing();
				$localize['pricing'] = array(
					'method'        => isset( $pricing['method'] ) ? (string) $pricing['method'] : 'component_sum',
					'discountType'  => isset( $pricing['discountType'] ) ? (string) $pricing['discountType'] : 'none',
					'discountValue' => isset( $pricing['discountValue'] ) ? $pricing['discountValue'] : 0,
					'fixedPrice'    => array_key_exists( 'fixedPrice', $pricing ) ? $pricing['fixedPrice'] : null,
					'tiers'         => isset( $pricing['tiers'] ) && is_array( $pricing['tiers'] ) ? $pricing['tiers'] : array(),
				);

				return $localize;
			},
			static function ( array $localize ) use ( $container ) {
				$localize['types'] = array(
					array(
						'id'          => 'fixed',
						'label'       => __( 'Bundle', 'offerkit-bundle-offers-for-woocommerce' ),
						'description' => __( 'Offer several products together with one clear discount.', 'offerkit-bundle-offers-for-woocommerce' ),
						'kind'        => 'kit',
						'primary'     => true,
						'locked'      => false,
					),
					array(
						'id'          => 'upgrade_volume',
						'label'       => __( 'Volume Discount', 'offerkit-bundle-offers-for-woocommerce' ),
						'description' => __( 'Reward shoppers when they buy more of the same product.', 'offerkit-bundle-offers-for-woocommerce' ),
						'kind'        => 'marketing',
						'locked'      => true,
					),
					array(
						'id'          => 'upgrade_fbt',
						'label'       => __( 'Complementary Product Offers', 'offerkit-bundle-offers-for-woocommerce' ),
						'description' => __( 'Suggest companion products on a host product page.', 'offerkit-bundle-offers-for-woocommerce' ),
						'kind'        => 'marketing',
						'locked'      => true,
					),
					array(
						'id'          => 'upgrade_gift',
						'label'       => __( 'Gift with Purchase', 'offerkit-bundle-offers-for-woocommerce' ),
						'description' => __( 'Attach a free gift when customers buy a product.', 'offerkit-bundle-offers-for-woocommerce' ),
						'kind'        => 'marketing',
						'locked'      => true,
					),
					array(
						'id'          => 'upgrade_campaign',
						'label'       => __( 'Dynamic Campaign', 'offerkit-bundle-offers-for-woocommerce' ),
						'description' => __( 'Run conditional product-page campaigns with targeting rules.', 'offerkit-bundle-offers-for-woocommerce' ),
						'kind'        => 'marketing',
						'locked'      => true,
					),
				);
				$localize['isPro'] = false;

				$totals = Free_Analytics::get_totals();
				$money  = static function ( $amount ) {
					if ( ! function_exists( 'wc_price' ) ) {
						return (string) $amount;
					}
					return html_entity_decode(
						wp_strip_all_tags( wc_price( $amount ) ),
						ENT_QUOTES | ENT_HTML5,
						'UTF-8'
					);
				};

				$localize['analytics'] = array(
					'orders'            => (int) $totals['orders'],
					'revenue'           => (float) $totals['revenue'],
					'revenueHtml'       => $money( $totals['revenue'] ),
					'units'             => (int) $totals['units'],
					'addToCart'         => (int) ( $totals['add_to_cart'] ?? 0 ),
					'last30Orders'      => (int) $totals['last30_orders'],
					'last30Revenue'     => (float) $totals['last30_revenue'],
					'last30RevenueHtml' => $money( $totals['last30_revenue'] ),
					'last30AddToCart'   => (int) ( $totals['last30_add_to_cart'] ?? 0 ),
					'top'               => $totals['top'],
					'series'            => Free_Analytics::get_daily_series( 14 ),
					'seriesByRange'     => array(
						'7d'   => Free_Analytics::get_daily_series( 7 ),
						'14d'  => Free_Analytics::get_daily_series( 14 ),
						'30d'  => Free_Analytics::get_daily_series( 30 ),
						'90d'  => Free_Analytics::get_daily_series( 90 ),
						'365d' => Free_Analytics::get_daily_series( 365 ),
					),
				);

				$diag_map  = $container->get( Diagnostics_Page::class )->get_diagnostics();
				$diag_rows = array();
				if ( is_array( $diag_map ) ) {
					foreach ( $diag_map as $label => $value ) {
						$diag_rows[] = array(
							'label' => (string) $label,
							'value' => (string) $value,
						);
					}
				}
				$localize['diagnostics']   = $diag_rows;
				$localize['upgradeRows']   = Upgrade_Page::comparison_rows();
				$localize['checkoutUrl']   = Upgrade_Page::checkout_url();
				$localize['trialUrl']      = Upgrade_Page::trial_url();
				$localize['deleteData']    = get_option( Settings_Page::DELETE_DATA_OPTION, 'no' );
				$localize['settingsNonce'] = wp_create_nonce( Settings_Page::AJAX_SAVE_NONCE );
				$localize['tools']         = array(
					'adminPostUrl' => admin_url( 'admin-post.php' ),
					'exportAction' => Json_Import_Export::EXPORT_ACTION,
					'importAction' => Json_Import_Export::IMPORT_ACTION,
					'exportNonce'  => wp_create_nonce( Json_Import_Export::EXPORT_ACTION ),
					'importNonce'  => wp_create_nonce( Json_Import_Export::IMPORT_ACTION ),
				);

				/**
				 * Filter offers-admin localize payload (Pro swaps analytics, etc.).
				 *
				 * @param array $localize Localize data.
				 */
				return apply_filters( 'offerkit_offers_admin_localize', $localize );
			}
		);
		$assets->register();

		if ( function_exists( 'add_action' ) ) {
			$repository = $container->get( Bundle_Repository::class );
			$pricing    = $container->get( Pricing_Engine::class );
			$inventory  = $container->get( Inventory_Service::class );
			$types      = $container->get( Type_Registry::class );
			add_action(
				'rest_api_init',
				static function () use ( $repository, $pricing, $inventory, $types ) {
					$bundle_controller = new Bundle_Controller( $repository );
					$bundle_controller->register_routes();

					$offers_controller = new Offers_Controller( $repository, $types );
					$offers_controller->register_routes();

					$search_controller = new Product_Search_Controller();
					$search_controller->register_routes();

					$preview_controller = new Price_Preview_Controller(
						$repository,
						$pricing,
						$inventory,
						$types
					);
					$preview_controller->register_routes();
				}
			);
		}

		$cart_hooks = new Cart_Hooks(
			$container->get( Cart_Service::class ),
			$container->get( Bundle_Repository::class ),
			$container->get( Pricing_Engine::class ),
			$container->get( Inventory_Service::class ),
			$container->get( Type_Registry::class ),
			$container->get( Configuration_Validator::class )
		);
		$cart_hooks->register();

		$checkout_validator = new Checkout_Validator(
			$container->get( Cart_Service::class ),
			$container->get( Bundle_Repository::class )
		);
		$checkout_validator->register();

		$container->get( Order_Service::class )->register();
		$container->get( Refund_Service::class )->register();
		$container->get( Taxes::class )->register();
		$container->get( Coupons::class )->register();

		$container->get( HPOS::class )->register();
		$container->get( Cart_Checkout_Blocks::class )->register();
	}

	/**
	 * Option: resync cursor / completion state.
	 */
	const RESYNC_OPTION = 'offerkit_placement_resync_v2';

	/**
	 * Option: how many times the resync has been attempted.
	 */
	const RESYNC_ATTEMPTS_OPTION = 'offerkit_placement_resync_v2_attempts';

	/**
	 * Kits processed per admin request.
	 */
	const RESYNC_BATCH = 50;

	/**
	 * Give up after this many attempts rather than retrying forever.
	 */
	const RESYNC_MAX_ATTEMPTS = 40;

	/**
	 * One-time placement resync, batched so it can never brick the admin.
	 *
	 * This used to run unbounded (`posts_per_page => -1`) and only wrote its
	 * completion flag *after* finishing. On a large catalogue the request
	 * exhausted execution time, the flag was never written, and every
	 * subsequent admin request — including every admin-ajax call — retried it,
	 * leaving no way into wp-admin to deactivate the plugin.
	 *
	 * Now: a bounded batch per request, a cursor persisted after each batch, and
	 * an attempt counter that permanently gives up instead of looping.
	 *
	 * @return void
	 */
	public static function run_placement_resync() {
		$state = get_option( self::RESYNC_OPTION, '' );
		if ( '1' === (string) $state || 'failed' === (string) $state ) {
			return;
		}

		// Count the attempt *before* the work, so a fatal still advances it.
		$attempts = (int) get_option( self::RESYNC_ATTEMPTS_OPTION, 0 ) + 1;
		update_option( self::RESYNC_ATTEMPTS_OPTION, $attempts, false );
		if ( $attempts > self::RESYNC_MAX_ATTEMPTS ) {
			update_option( self::RESYNC_OPTION, 'failed', false );
			return;
		}

		$offset    = ctype_digit( (string) $state ) ? (int) $state : 0;
		$processed = Offer_Placement::resync_all_kits( self::RESYNC_BATCH, $offset );

		if ( $processed < self::RESYNC_BATCH ) {
			update_option( self::RESYNC_OPTION, '1', false );
			delete_option( self::RESYNC_ATTEMPTS_OPTION );
			return;
		}

		update_option( self::RESYNC_OPTION, (string) ( $offset + $processed ), false );
	}
}
