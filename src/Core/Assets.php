<?php
/**
 * Admin and storefront asset loading.
 *
 * @package OfferKit
 */

namespace OfferKit\Core;

use OfferKit\Admin\Menu;
use OfferKit\Admin\Settings\Settings_Page;
use OfferKit\Bundles\Product_Type\Bundle_Product_Type;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues OfferKit scripts and styles where needed.
 */
final class Assets {

	/**
	 * Admin script handle.
	 */
	const ADMIN_HANDLE = 'offerkit-admin';

	/**
	 * Offers admin script handle.
	 */
	const ADMIN_OFFERS_HANDLE = 'offerkit-admin-offers';

	/**
	 * Storefront script handle.
	 */
	const STOREFRONT_HANDLE = 'offerkit-storefront';

	/**
	 * Product IDs requested by shortcode/block for storefront assets.
	 *
	 * @var array<int, int>
	 */
	private static $requested_product_ids = array();

	/**
	 * Optional storefront view model for localization (set by Renderer boot).
	 *
	 * @var callable|null
	 */
	private $storefront_localize;

	/**
	 * Optional offers-admin localize builder (types from Type_Registry, etc.).
	 *
	 * @var callable|null
	 */
	private $offers_admin_localize;

	/**
	 * Constructor.
	 *
	 * @param callable|null $storefront_localize    Optional callback returning localize array for the current product.
	 * @param callable|null $offers_admin_localize Optional callback merging offers-admin localize data.
	 */
	public function __construct( $storefront_localize = null, $offers_admin_localize = null ) {
		$this->storefront_localize   = is_callable( $storefront_localize ) ? $storefront_localize : null;
		$this->offers_admin_localize = is_callable( $offers_admin_localize ) ? $offers_admin_localize : null;
	}

	/**
	 * Request storefront assets for a product (shortcode / block).
	 *
	 * Safe to call during render; enqueues immediately when scripts already printed,
	 * otherwise marks the product for the next wp_enqueue_scripts pass.
	 *
	 * @param int $product_id Bundle product ID.
	 * @return void
	 */
	public static function request_storefront_assets( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id < 1 ) {
			return;
		}

		self::$requested_product_ids[ $product_id ] = $product_id;

		if ( function_exists( 'wp_script_is' ) && wp_script_is( self::STOREFRONT_HANDLE, 'enqueued' ) ) {
			return;
		}

		if ( function_exists( 'did_action' ) && did_action( 'wp_enqueue_scripts' ) && function_exists( 'wp_enqueue_script' ) ) {
			$instance = new self();
			$instance->enqueue_storefront();
		}
	}

	/**
	 * Register asset hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
		// Late priority so storefront CSS wins over most theme stylesheets.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_storefront' ), 100 );
	}

	/**
	 * Enqueue free storefront assets on bundle product pages or explicit requests.
	 *
	 * @return void
	 */
	public function enqueue_storefront() {
		if ( ! $this->should_enqueue_storefront_assets() ) {
			return;
		}

		/**
		 * Filter the registered storefront asset bundle.
		 *
		 * Extensions may replace the Free bundle after registering their runtime.
		 *
		 * @param string $bundle Bundle path without extension.
		 */
		$bundle = (string) apply_filters(
			'offerkit_storefront_asset_bundle',
			'build/free/storefront'
		);
		$asset  = $this->load_asset_php( $bundle . '.asset.php' );
		$js     = OFFERKIT_URL . $bundle . '.js';
		$css    = OFFERKIT_URL . $bundle . '.css';

		if ( ! file_exists( OFFERKIT_PATH . $bundle . '.js' ) ) {
			return;
		}

		wp_enqueue_script(
			self::STOREFRONT_HANDLE,
			$js,
			$asset['dependencies'],
			$asset['version'],
			true
		);

		if ( file_exists( OFFERKIT_PATH . $bundle . '.css' ) ) {
			wp_enqueue_style(
				self::STOREFRONT_HANDLE,
				$css,
				array(),
				$asset['version']
			);
			wp_add_inline_style( self::STOREFRONT_HANDLE, Settings_Page::get_inline_css() );
		}

		$localize = array(
			'restUrl'        => esc_url_raw( rest_url( 'offerkit/v1' ) ),
			'productId'      => $this->resolve_storefront_product_id(),
			'useRestPreview' => true,
			'priceDecimals'  => function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2,
			'currencySymbol' => function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '',
			'pricing'        => array(),
			'strings'        => array(
				'previewError'  => __( 'Could not update the price. Please try again.', 'offerkit-bundle-offers-for-woocommerce' ),
				'quantityError' => __( 'Check the quantities in this bundle.', 'offerkit-bundle-offers-for-woocommerce' ),
				'unavailable'   => __( 'This selection is not available.', 'offerkit-bundle-offers-for-woocommerce' ),
			),
		);

		if ( null !== $this->storefront_localize ) {
			$extra = call_user_func( $this->storefront_localize, $localize );
			if ( is_array( $extra ) ) {
				$localize = array_merge( $localize, $extra );
			}
		}

		wp_localize_script( self::STOREFRONT_HANDLE, 'offerkitStorefront', $localize );
	}

	/**
	 * Whether storefront assets should load on this request.
	 *
	 * @return bool
	 */
	private function should_enqueue_storefront_assets() {
		if ( ! empty( self::$requested_product_ids ) ) {
			return true;
		}

		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return false;
		}

		$product_id = $this->get_queried_product_id();
		if ( $product_id < 1 || ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		if ( class_exists( '\OfferKit\Storefront\Offer_Placement' ) ) {
			$kit_ids = \OfferKit\Storefront\Offer_Placement::resolve_kits_for_product_page( $product_id );
			if ( ! empty( $kit_ids ) ) {
				return true;
			}
		}

		$product = wc_get_product( $product_id );
		return $product && Bundle_Product_Type::TYPE === $product->get_type();
	}

	/**
	 * Best-effort product ID for localization (queried product or first requested).
	 *
	 * @return int
	 */
	private function resolve_storefront_product_id() {
		$queried = $this->get_queried_product_id();
		if ( $queried > 0 && class_exists( '\OfferKit\Storefront\Offer_Placement' ) ) {
			$kit_ids = \OfferKit\Storefront\Offer_Placement::resolve_kits_for_product_page( $queried );
			if ( ! empty( $kit_ids ) ) {
				return (int) $kit_ids[0];
			}
		}
		if ( $queried > 0 && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $queried );
			if ( $product && Bundle_Product_Type::TYPE === $product->get_type() ) {
				return $queried;
			}
		}

		if ( ! empty( self::$requested_product_ids ) ) {
			return (int) reset( self::$requested_product_ids );
		}

		return $queried;
	}

	/**
	 * Queried product ID on single product pages.
	 *
	 * @return int
	 */
	private function get_queried_product_id() {
		if ( function_exists( 'get_queried_object_id' ) ) {
			return (int) get_queried_object_id();
		}

		return function_exists( 'get_the_ID' ) ? (int) get_the_ID() : 0;
	}

	/**
	 * Enqueue free admin assets on product screens or the unified OfferKit app.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_admin( $hook_suffix ) {
		if ( $this->is_offerkit_admin_page( $hook_suffix ) ) {
			$this->enqueue_offers_admin();
			return;
		}

		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'product' !== $screen->post_type ) {
			return;
		}

		if ( ! Capabilities::current_user_can_edit_products() ) {
			return;
		}

		if ( ! $this->should_enqueue_admin_assets() ) {
			return;
		}

		$asset = $this->load_asset_php( 'build/free/admin.asset.php' );
		$js    = OFFERKIT_URL . 'build/free/admin.js';
		$css   = OFFERKIT_URL . 'build/free/admin.css';

		if ( ! file_exists( OFFERKIT_PATH . 'build/free/admin.js' ) ) {
			return;
		}

		wp_enqueue_script(
			self::ADMIN_HANDLE,
			$js,
			$asset['dependencies'],
			$asset['version'],
			true
		);

		if ( file_exists( OFFERKIT_PATH . 'build/free/admin.css' ) ) {
			wp_enqueue_style(
				self::ADMIN_HANDLE,
				$css,
				array(),
				$asset['version']
			);
		}

		$product_id = $this->get_current_product_id();

		wp_localize_script(
			self::ADMIN_HANDLE,
			'offerkitAdmin',
			array(
				'restUrl'   => esc_url_raw( rest_url( 'offerkit/v1' ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'ajaxNonce' => wp_create_nonce( 'offerkit_save_items' ),
				'productId' => $product_id,
				'strings'   => array(
					'itemsHeading'      => __( 'Bundle items', 'offerkit-bundle-offers-for-woocommerce' ),
					'saveHint'          => __( 'Items save with the product, or use Save items below.', 'offerkit-bundle-offers-for-woocommerce' ),
					'builderPending'    => __( 'Item builder loading…', 'offerkit-bundle-offers-for-woocommerce' ),
					'searchPlaceholder' => __( 'Search by name, SKU, or ID…', 'offerkit-bundle-offers-for-woocommerce' ),
					'addItem'           => __( 'Add to bundle', 'offerkit-bundle-offers-for-woocommerce' ),
					'saveItems'         => __( 'Save items', 'offerkit-bundle-offers-for-woocommerce' ),
					'removeItem'        => __( 'Remove', 'offerkit-bundle-offers-for-woocommerce' ),
					'moveUp'            => __( 'Move up', 'offerkit-bundle-offers-for-woocommerce' ),
					'moveDown'          => __( 'Move down', 'offerkit-bundle-offers-for-woocommerce' ),
					'noItems'           => __( 'No bundle items yet. Search for a product to add.', 'offerkit-bundle-offers-for-woocommerce' ),
					'duplicateWarning'  => __( 'This product is already in the bundle. Duplicates are disabled.', 'offerkit-bundle-offers-for-woocommerce' ),
					'loadError'         => __( 'Could not load bundle configuration.', 'offerkit-bundle-offers-for-woocommerce' ),
					'saveError'         => __( 'Could not save bundle items.', 'offerkit-bundle-offers-for-woocommerce' ),
					'saveSuccess'       => __( 'Bundle items saved.', 'offerkit-bundle-offers-for-woocommerce' ),
					'required'          => __( 'Required', 'offerkit-bundle-offers-for-woocommerce' ),
					'optional'          => __( 'Optional', 'offerkit-bundle-offers-for-woocommerce' ),
					'customerQty'       => __( 'Customer can adjust qty', 'offerkit-bundle-offers-for-woocommerce' ),
					'defaultQty'        => __( 'Default', 'offerkit-bundle-offers-for-woocommerce' ),
					'minQty'            => __( 'Min', 'offerkit-bundle-offers-for-woocommerce' ),
					'maxQty'            => __( 'Max', 'offerkit-bundle-offers-for-woocommerce' ),
					'discountType'      => __( 'Item discount', 'offerkit-bundle-offers-for-woocommerce' ),
					'discountValue'     => __( 'Value', 'offerkit-bundle-offers-for-woocommerce' ),
					'variation'         => __( 'Variation', 'offerkit-bundle-offers-for-woocommerce' ),
					'variationOptions'  => __( 'Variation options', 'offerkit-bundle-offers-for-woocommerce' ),
					'selectVariation'   => __( 'Select variation…', 'offerkit-bundle-offers-for-woocommerce' ),
					'outOfStock'        => __( 'Out of stock', 'offerkit-bundle-offers-for-woocommerce' ),
					'loading'           => __( 'Loading…', 'offerkit-bundle-offers-for-woocommerce' ),
					'searching'         => __( 'Searching…', 'offerkit-bundle-offers-for-woocommerce' ),
					'noResults'         => __( 'No products found.', 'offerkit-bundle-offers-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Enqueue Offers admin React app assets.
	 *
	 * @return void
	 */
	private function enqueue_offers_admin() {
		if ( ! Capabilities::current_user_can_manage() ) {
			return;
		}

		/**
		 * Filter the registered offers-admin asset bundle.
		 *
		 * Extensions may replace the Free bundle after registering their runtime.
		 *
		 * @param string $bundle Bundle path without extension.
		 */
		$bundle = (string) apply_filters(
			'offerkit_admin_offers_asset_bundle',
			'build/free/admin-offers'
		);
		$asset  = $this->load_asset_php( $bundle . '.asset.php' );
		$js     = OFFERKIT_URL . $bundle . '.js';
		$css    = OFFERKIT_URL . $bundle . '.css';

		if ( ! file_exists( OFFERKIT_PATH . $bundle . '.js' ) ) {
			return;
		}

		wp_enqueue_script(
			self::ADMIN_OFFERS_HANDLE,
			$js,
			$asset['dependencies'],
			$asset['version'],
			true
		);

		if ( file_exists( OFFERKIT_PATH . $bundle . '.css' ) ) {
			wp_enqueue_style(
				self::ADMIN_OFFERS_HANDLE,
				$css,
				array(),
				$asset['version']
			);
		}

		$localize = array(
			'restUrl'       => esc_url_raw( rest_url( 'offerkit/v1' ) ),
			'currency'      => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
			'proRestUrl'    => '',
			'nonce'         => wp_create_nonce( 'wp_rest' ),
			'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
			'ajaxNonce'     => wp_create_nonce( 'offerkit_offer_wizard' ),
			'isPro'         => false,
			'types'         => array(),
			'settings'      => Settings_Page::get_settings(),
			'settingsNonce' => wp_create_nonce( Settings_Page::AJAX_SAVE_NONCE ),
			'appUrl'        => Menu::app_url( 'home' ),
			'upgradeUrl'    => Menu::app_url( 'upgrade' ),
			'listUrl'       => Menu::app_url( 'home' ),
			'strings'       => array(
				'loading'        => __( 'Loading…', 'offerkit-bundle-offers-for-woocommerce' ),
				'loadError'      => __( 'Could not load offers.', 'offerkit-bundle-offers-for-woocommerce' ),
				'offerNotFound'  => __( 'Offer not found.', 'offerkit-bundle-offers-for-woocommerce' ),
				'createOffer'    => __( 'Create offer', 'offerkit-bundle-offers-for-woocommerce' ),
				'editOffer'      => __( 'Edit offer', 'offerkit-bundle-offers-for-woocommerce' ),
				'applyChanges'   => __( 'Apply changes', 'offerkit-bundle-offers-for-woocommerce' ),
				'applySuccess'   => __( 'Your offer changes are live.', 'offerkit-bundle-offers-for-woocommerce' ),
				'emptyTitle'     => __( 'No offers yet', 'offerkit-bundle-offers-for-woocommerce' ),
				'emptyBody'      => __( 'Create your first product bundle.', 'offerkit-bundle-offers-for-woocommerce' ),
				'saveDraft'      => __( 'Save draft', 'offerkit-bundle-offers-for-woocommerce' ),
				'publish'        => __( 'Publish', 'offerkit-bundle-offers-for-woocommerce' ),
				'publishSuccess' => __( 'Offer published successfully.', 'offerkit-bundle-offers-for-woocommerce' ),
				'backToList'     => __( 'Overview', 'offerkit-bundle-offers-for-woocommerce' ),
				'upgrade'        => __( 'Upgrade', 'offerkit-bundle-offers-for-woocommerce' ),
				'saveError'      => __( 'Could not save the offer.', 'offerkit-bundle-offers-for-woocommerce' ),
				'settingsSaved'  => __( 'Settings saved.', 'offerkit-bundle-offers-for-woocommerce' ),
				'saveSettings'   => __( 'Save settings', 'offerkit-bundle-offers-for-woocommerce' ),
			),
		);

		if ( null !== $this->offers_admin_localize ) {
			$extra = call_user_func( $this->offers_admin_localize, $localize );
			if ( is_array( $extra ) ) {
				$localize = array_merge( $localize, $extra );
			}
		}

		wp_localize_script( self::ADMIN_OFFERS_HANDLE, 'offerkitOffersAdmin', $localize );
	}

	/**
	 * Whether the current admin screen is the unified OfferKit app.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return bool
	 */
	private function is_offerkit_admin_page( $hook_suffix ) {
		if ( is_string( $hook_suffix ) && false !== strpos( $hook_suffix, 'page_' . Menu::DASHBOARD_SLUG ) ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['page'] ) && Menu::DASHBOARD_SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Whether admin assets should load on this product screen.
	 *
	 * WooCommerce renders every registered product-data panel into the DOM on
	 * every product edit screen and toggles visibility client-side via the
	 * `show_if_<type>` classes as the Product type dropdown changes — so the
	 * OfferKit panel (and its "Bundle items" mount point) can become
	 * visible for a product not yet saved as a bundle. The script must load
	 * unconditionally here; callers already gate this to product edit screens
	 * for users who can edit products.
	 *
	 * @return bool
	 */
	private function should_enqueue_admin_assets() {
		return true;
	}

	/**
	 * Current product ID on edit screens.
	 *
	 * @return int
	 */
	private function get_current_product_id() {
		$product_id = 0;

		if ( isset( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$product_id = absint( $_GET['post'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		return $product_id;
	}

	/**
	 * Load a webpack asset.php manifest.
	 *
	 * @param string $relative Relative path from plugin root.
	 * @return array{dependencies: array<int, string>, version: string}
	 */
	private function load_asset_php( $relative ) {
		$path = OFFERKIT_PATH . ltrim( $relative, '/' );
		if ( file_exists( $path ) ) {
			$asset = include $path;
			if ( is_array( $asset ) ) {
				return array(
					'dependencies' => isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] )
						? $asset['dependencies']
						: array(),
					'version'      => isset( $asset['version'] ) ? (string) $asset['version'] : OFFERKIT_VERSION,
				);
			}
		}

		return array(
			'dependencies' => array(),
			'version'      => OFFERKIT_VERSION,
		);
	}
}
