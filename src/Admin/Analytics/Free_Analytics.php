<?php
/**
 * Lightweight Free analytics counters.
 *
 * @package OfferKit
 */

namespace OfferKit\Admin\Analytics;

use OfferKit\Admin\Menu;
use OfferKit\Bundles\Cart\Cart_Item_Meta;
use OfferKit\Bundles\Product_Type\Bundle_Product_Type;
use OfferKit\Core\Capabilities;
use OfferKit\Core\Escaping;

defined( 'ABSPATH' ) || exit;

/**
 * Increments local counters on bundle orders; simple admin totals view.
 *
 * Not the Pro analytics suite.
 */
final class Free_Analytics {

	/**
	 * Submenu slug.
	 */
	const SLUG = 'offerkit-analytics';

	/**
	 * Option: total bundle orders (unique instances).
	 */
	const OPTION_ORDERS = 'offerkit_analytics_orders';

	/**
	 * Option: total bundle revenue (decimal string).
	 */
	const OPTION_REVENUE = 'offerkit_analytics_revenue';

	/**
	 * Option: units sold (parent quantities).
	 */
	const OPTION_UNITS = 'offerkit_analytics_units';

	/**
	 * Option: total bundle add-to-cart events (parent lines).
	 */
	const OPTION_ADD_TO_CART = 'offerkit_analytics_add_to_cart';

	/**
	 * Option: per-product counts for top bundles.
	 */
	const OPTION_TOP = 'offerkit_analytics_top_bundles';

	/**
	 * Option: last 30 days rolling summary.
	 */
	const OPTION_LAST_30 = 'offerkit_analytics_last_30';

	/**
	 * Cap on per-product entries retained in OPTION_TOP.
	 */
	const MAX_TOP_BUNDLES = 200;

	/**
	 * Today's date in the store's own timezone.
	 *
	 * Day buckets used to be keyed by UTC while WooCommerce reports use site
	 * time, so orders placed near midnight landed on a different day here than
	 * in Woo's own analytics and the two never reconciled.
	 *
	 * @param int|null $timestamp Unix timestamp, or null for now.
	 * @return string Y-m-d
	 */
	public static function local_date( $timestamp = null ) {
		$timestamp = ( null === $timestamp ) ? time() : (int) $timestamp;

		if ( function_exists( 'wp_date' ) ) {
			$formatted = wp_date( 'Y-m-d', $timestamp );
			if ( is_string( $formatted ) && '' !== $formatted ) {
				return $formatted;
			}
		}

		return gmdate( 'Y-m-d', $timestamp );
	}

	/**
	 * Whether ATC was already recorded this request (avoid double-count).
	 *
	 * @var bool
	 */
	private static $atc_recorded_this_request = false;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 62 );
		add_action( 'wp_dashboard_setup', array( $this, 'register_dashboard_widget' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_dashboard_widget_style' ) );
		add_action( 'woocommerce_payment_complete', array( $this, 'on_order_processed' ), 20, 1 );
		add_action( 'woocommerce_order_status_processing', array( $this, 'on_order_processed' ), 20, 1 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'on_order_processed' ), 20, 1 );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'on_order_processed' ), 20, 1 );
		add_action( 'woocommerce_order_status_refunded', array( $this, 'on_order_processed' ), 20, 1 );
		add_action( 'woocommerce_order_refunded', array( $this, 'on_order_refunded' ), 20, 2 );
		add_action( 'woocommerce_add_to_cart', array( $this, 'on_add_to_cart' ), 20, 6 );
		add_action( 'offerkit_bundle_added_to_cart', array( $this, 'on_bundle_added_to_cart' ), 10, 2 );
	}

	/**
	 * Enqueue dashboard-widget CSS through WordPress.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_dashboard_widget_style( $hook_suffix ) {
		if ( 'index.php' !== (string) $hook_suffix || ! defined( 'OFFERKIT_PATH' ) || ! defined( 'OFFERKIT_URL' ) ) {
			return;
		}
		$css = 'build/free/dashboard-widget.css';
		if ( ! file_exists( OFFERKIT_PATH . $css ) ) {
			return;
		}
		$asset_file = OFFERKIT_PATH . 'build/free/dashboard-widget.asset.php';
		$asset      = file_exists( $asset_file ) ? include $asset_file : array();
		$version    = isset( $asset['version'] ) ? (string) $asset['version'] : ( defined( 'OFFERKIT_VERSION' ) ? OFFERKIT_VERSION : null );
		wp_enqueue_style( 'offerkit-dashboard-widget', OFFERKIT_URL . $css, array(), $version );
	}

	/**
	 * Record a bundle parent add-to-cart (ignore component/child lines).
	 *
	 * @param string $cart_item_key  Cart key.
	 * @param int    $product_id     Product ID.
	 * @param int    $quantity       Qty.
	 * @param int    $variation_id   Variation.
	 * @param array  $variation      Variation attrs.
	 * @param array  $cart_item_data Cart item data.
	 * @return void
	 */
	public function on_add_to_cart( $cart_item_key, $product_id, $quantity = 1, $variation_id = 0, $variation = array(), $cart_item_data = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		$role = '';
		if ( is_array( $cart_item_data ) && isset( $cart_item_data[ Cart_Item_Meta::ROLE ] ) ) {
			$role = (string) $cart_item_data[ Cart_Item_Meta::ROLE ];
		}

		if ( in_array( $role, array( 'component', 'child' ), true ) ) {
			return;
		}

		$product_id = (int) $product_id;
		$is_parent  = ( 'parent' === $role );
		$is_kit     = false;
		if ( ! $is_parent && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
			$is_kit  = $product && Bundle_Product_Type::TYPE === $product->get_type();
		}

		if ( ! $is_parent && ! $is_kit ) {
			return;
		}

		$this->record_add_to_cart( max( 1, (int) $quantity ) );
	}

	/**
	 * Reliable ATC counter after OfferKit finishes adding a kit.
	 *
	 * @param int $kit_id   Kit product ID.
	 * @param int $quantity Parent quantity.
	 * @return void
	 */
	public function on_bundle_added_to_cart( $kit_id, $quantity = 1 ) {
		unset( $kit_id );
		$this->record_add_to_cart( max( 1, (int) $quantity ) );
	}

	/**
	 * Increment ATC lifetime + daily counters.
	 *
	 * @param int $quantity Quantity added.
	 * @return void
	 */
	public function record_add_to_cart( $quantity = 1 ) {
		if ( self::$atc_recorded_this_request ) {
			return;
		}
		self::$atc_recorded_this_request = true;

		$quantity = max( 1, (int) $quantity );
		$lock     = $this->acquire_lock();

		try {
			$total = (int) $this->read_option_uncached( self::OPTION_ADD_TO_CART, 0 ) + $quantity;
			update_option( self::OPTION_ADD_TO_CART, $total, false );
			$this->bump_last_30( 0, 0.0, 0, $quantity );
		} finally {
			$this->release_lock( $lock );
		}
	}

	/**
	 * Legacy submenu registration (disabled — Analytics is a tab in the unified app).
	 *
	 * @return void
	 */
	public function register_menu() {
		// Intentionally empty: WooCommerce → OfferKit hosts all sections.
	}

	/**
	 * Dashboard widget with totals.
	 *
	 * @return void
	 */
	public function register_dashboard_widget() {
		if ( ! Capabilities::current_user_can_manage() ) {
			return;
		}

		wp_add_dashboard_widget(
			'offerkit_free_analytics',
			__( 'OfferKit — Bundle sales', 'offerkit-bundle-offers-for-woocommerce' ),
			array( $this, 'render_widget' )
		);
	}

	/**
	 * Record counters when a checkout order is processed.
	 *
	 * @param mixed $order_id Order ID or WC_Order.
	 * @return void
	 */
	public function on_order_processed( $order_id ) {
		$order = $this->resolve_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$meta_key = '_offerkit_analytics_recorded';
		$stored   = $order->get_meta( $meta_key, true );
		$is_paid  = method_exists( $order, 'is_paid' )
			? (bool) $order->is_paid()
			: ( method_exists( $order, 'has_status' ) && $order->has_status( array( 'processing', 'completed' ) ) );
		$stats    = $is_paid
			? $this->extract_bundle_stats( $order )
			: array(
				'orders'   => 0,
				'revenue'  => 0.0,
				'units'    => 0,
				'products' => array(),
			);

		if ( ! is_array( $stored ) && ! empty( $stored ) ) {
			$order->update_meta_data( $meta_key, $stats );
			$order->save();
			return;
		}

		$previous    = is_array( $stored )
			? $stored
			: array(
				'orders'   => 0,
				'revenue'  => 0.0,
				'units'    => 0,
				'products' => array(),
			);
		$delta       = array(
			'orders'   => (int) $stats['orders'] - (int) ( isset( $previous['orders'] ) ? $previous['orders'] : 0 ),
			'revenue'  => (float) $stats['revenue'] - (float) ( isset( $previous['revenue'] ) ? $previous['revenue'] : 0 ),
			'units'    => (int) $stats['units'] - (int) ( isset( $previous['units'] ) ? $previous['units'] : 0 ),
			'products' => array(),
		);
		$product_ids = array_unique(
			array_merge(
				array_keys( isset( $previous['products'] ) && is_array( $previous['products'] ) ? $previous['products'] : array() ),
				array_keys( $stats['products'] )
			)
		);
		foreach ( $product_ids as $product_id ) {
			$delta['products'][ $product_id ] = (int) ( isset( $stats['products'][ $product_id ] ) ? $stats['products'][ $product_id ] : 0 )
				- (int) ( isset( $previous['products'][ $product_id ] ) ? $previous['products'][ $product_id ] : 0 );
		}

		if ( 0 === $delta['orders'] && abs( $delta['revenue'] ) < 0.0001 && 0 === $delta['units'] && empty( array_filter( $delta['products'] ) ) ) {
			return;
		}

		$this->increment_totals( $delta );
		$order->update_meta_data( $meta_key, $stats );
		$order->save();
	}

	/**
	 * Reconcile a partially or fully refunded order.
	 *
	 * @param int $order_id  Order ID.
	 * @param int $refund_id Refund ID.
	 * @return void
	 */
	public function on_order_refunded( $order_id, $refund_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		$this->on_order_processed( $order_id );
	}

	/**
	 * Resolve a WC_Order from an ID or object.
	 *
	 * @param mixed $order_id Order ID or object.
	 * @return \WC_Order|null
	 */
	private function resolve_order( $order_id ) {
		if ( is_object( $order_id ) && is_a( $order_id, 'WC_Order' ) ) {
			return $order_id;
		}

		if ( ! function_exists( 'wc_get_order' ) ) {
			return null;
		}

		$order = wc_get_order( absint( $order_id ) );
		return $order ? $order : null;
	}

	/**
	 * Extract bundle order/revenue/units from order items.
	 *
	 * @param \WC_Order $order Order.
	 * @return array{orders: int, revenue: float, units: int, products: array<int, int>}
	 */
	private function extract_bundle_stats( $order ) {
		$instances = array();
		$revenue   = 0.0;
		$units     = 0;
		$products  = array();

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
				continue;
			}

			$instance       = (string) $item->get_meta( Cart_Item_Meta::INSTANCE_ID, true );
			$role           = (string) $item->get_meta( Cart_Item_Meta::ROLE, true );
			$parent_product = (int) $item->get_meta( Cart_Item_Meta::PARENT_PRODUCT_ID, true );

			if ( '' === $instance && function_exists( 'wc_get_product' ) && method_exists( $item, 'get_product_id' ) ) {
				$pid     = (int) $item->get_product_id();
				$product = $pid > 0 ? wc_get_product( $pid ) : null;
				if ( $product && Bundle_Product_Type::TYPE === $product->get_type() ) {
					$instance       = 'legacy_' . $pid . '_' . ( method_exists( $item, 'get_id' ) ? (int) $item->get_id() : 0 );
					$role           = 'parent';
					$parent_product = $pid;
				}
			}

			if ( '' === $instance ) {
				continue;
			}

			if ( 'parent' === $role || ( '' === (string) $item->get_meta( Cart_Item_Meta::COMPONENT_ID, true ) && $parent_product > 0 && 'child' !== $role ) ) {
				if ( ! isset( $instances[ $instance ] ) ) {
					$instances[ $instance ] = true;
					$qty                    = $this->net_item_quantity( $order, $item );
					$units                 += $qty;
					if ( $parent_product > 0 ) {
						if ( ! isset( $products[ $parent_product ] ) ) {
							$products[ $parent_product ] = 0;
						}
						$products[ $parent_product ] += $qty;
					}
				}
				if ( method_exists( $item, 'get_total' ) && 'parent' === $role ) {
					$line_total = $this->net_item_total( $order, $item );
					if ( $line_total > 0 ) {
						$revenue += $line_total;
					}
				}
				continue;
			}

			if ( method_exists( $item, 'get_total' ) ) {
				$revenue += $this->net_item_total( $order, $item );
			}
		}

		return array(
			'orders'   => count( $instances ),
			'revenue'  => $revenue,
			'units'    => $units,
			'products' => $products,
		);
	}

	/**
	 * @param \WC_Order              $order Order.
	 * @param \WC_Order_Item_Product $item  Item.
	 * @return int
	 */
	private function net_item_quantity( $order, $item ) {
		$quantity = method_exists( $item, 'get_quantity' ) ? max( 0, (int) $item->get_quantity() ) : 0;
		$item_id  = method_exists( $item, 'get_id' ) ? (int) $item->get_id() : 0;
		if ( $item_id > 0 && method_exists( $order, 'get_qty_refunded_for_item' ) ) {
			$quantity += (int) $order->get_qty_refunded_for_item( $item_id );
		}
		return max( 0, $quantity );
	}

	/**
	 * @param \WC_Order              $order Order.
	 * @param \WC_Order_Item_Product $item  Item.
	 * @return float
	 */
	private function net_item_total( $order, $item ) {
		$total   = method_exists( $item, 'get_total' ) ? (float) $item->get_total() : 0.0;
		$item_id = method_exists( $item, 'get_id' ) ? (int) $item->get_id() : 0;
		if ( $item_id > 0 && method_exists( $order, 'get_total_refunded_for_item' ) ) {
			$total += (float) $order->get_total_refunded_for_item( $item_id );
		}
		return max( 0.0, $total );
	}

	/**
	 * Persist incremented counters.
	 *
	 * @param array{orders: int, revenue: float, units: int, products: array<int, int>} $stats Stats.
	 * @return void
	 */
	private function increment_totals( array $stats ) {
		$lock = $this->acquire_lock();

		try {
			// Read past the cache. get_option() would return the value cached before the
			// lock, so the waiting request would overwrite the increment it waited for.
			$orders  = (int) $this->read_option_uncached( self::OPTION_ORDERS, 0 ) + (int) $stats['orders'];
			$units   = (int) $this->read_option_uncached( self::OPTION_UNITS, 0 ) + (int) $stats['units'];
			$revenue = (float) $this->read_option_uncached( self::OPTION_REVENUE, 0 ) + (float) $stats['revenue'];

			update_option( self::OPTION_ORDERS, $orders, false );
			update_option( self::OPTION_UNITS, $units, false );
			update_option( self::OPTION_REVENUE, (string) round( $revenue, 4 ), false );

			$top = $this->read_option_uncached( self::OPTION_TOP, array() );
			if ( ! is_array( $top ) ) {
				$top = array();
			}
			foreach ( $stats['products'] as $product_id => $qty ) {
				$key = (string) (int) $product_id;
				if ( ! isset( $top[ $key ] ) ) {
					$top[ $key ] = 0;
				}
				$top[ $key ] += (int) $qty;
			}
			arsort( $top );
			// Bound the option; only the leaders are ever read.
			if ( count( $top ) > self::MAX_TOP_BUNDLES ) {
				$top = array_slice( $top, 0, self::MAX_TOP_BUNDLES, true );
			}
			update_option( self::OPTION_TOP, $top, false );

			$this->bump_last_30( (int) $stats['orders'], (float) $stats['revenue'], (int) $stats['units'], 0 );
		} finally {
			$this->release_lock( $lock );
		}
	}

	/**
	 * Serialise counter updates across concurrent requests.
	 *
	 * These counters are read-modify-write over options, which is not atomic:
	 * two orders completing in the same instant both read the old value and one
	 * increment is lost. Revenue and order counts then drift permanently low.
	 * A MySQL advisory lock is the cheapest correct fix available to a plugin.
	 *
	 * @return string Lock name held, or '' when no lock could be taken.
	 */
	private function acquire_lock() {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
			return '';
		}

		$name = $wpdb->prefix . 'offerkit_analytics';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, 5 ) );

		return ( '1' === (string) $acquired ) ? $name : '';
	}

	/**
	 * Read an option bypassing the object cache.
	 *
	 * Only for read-modify-write counters already inside acquire_lock(); a
	 * cached read there would silently undo the serialisation. All of these
	 * options are stored with autoload disabled, so they live in the `options`
	 * cache group rather than `alloptions`.
	 *
	 * @param string $option  Option name.
	 * @param mixed  $fallback Default when unset.
	 * @return mixed
	 */
	private function read_option_uncached( $option, $fallback = false ) {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $option, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}

		return get_option( $option, $fallback );
	}

	/**
	 * @param string $name Lock name from acquire_lock().
	 * @return void
	 */
	private function release_lock( $name ) {
		global $wpdb;

		if ( '' === (string) $name || ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'query' ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}

	/**
	 * Maintain a simple day-keyed summary (kept up to ~1 year).
	 *
	 * @param int   $orders     Orders delta.
	 * @param float $revenue    Revenue delta.
	 * @param int   $units      Units delta.
	 * @param int   $add_to_cart Add-to-cart delta.
	 * @return void
	 */
	private function bump_last_30( $orders, $revenue, $units, $add_to_cart = 0 ) {
		$day  = self::local_date();
		$data = $this->read_option_uncached( self::OPTION_LAST_30, array() );
		if ( ! is_array( $data ) ) {
			$data = array();
		}

		if ( ! isset( $data[ $day ] ) || ! is_array( $data[ $day ] ) ) {
			$data[ $day ] = array(
				'orders'      => 0,
				'revenue'     => 0.0,
				'units'       => 0,
				'add_to_cart' => 0,
			);
		}

		$data[ $day ]['orders']     += (int) $orders;
		$data[ $day ]['revenue']    += (float) $revenue;
		$data[ $day ]['units']      += (int) $units;
		$data[ $day ]['add_to_cart'] = ( isset( $data[ $day ]['add_to_cart'] ) ? (int) $data[ $day ]['add_to_cart'] : 0 ) + (int) $add_to_cart;

		$cutoff = self::local_date( time() - ( 366 * DAY_IN_SECONDS ) );
		foreach ( array_keys( $data ) as $key ) {
			if ( is_string( $key ) && $key < $cutoff ) {
				unset( $data[ $key ] );
			}
		}

		update_option( self::OPTION_LAST_30, $data, false );
	}

	/**
	 * Daily series for the last N days (fills missing days with zeros).
	 *
	 * @param int $days Number of days.
	 * @return array<int, array{date: string, label: string, orders: int, revenue: float, addToCart: int}>
	 */
	public static function get_daily_series( $days = 14 ) {
		$days   = max( 1, min( 366, (int) $days ) );
		$stored = get_option( self::OPTION_LAST_30, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$series = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$key      = self::local_date( time() - ( $i * DAY_IN_SECONDS ) );
			$day      = isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : array();
			$series[] = array(
				'date'      => $key,
				'label'     => gmdate( 'M j', strtotime( $key . ' UTC' ) ),
				'orders'    => isset( $day['orders'] ) ? (int) $day['orders'] : 0,
				'revenue'   => isset( $day['revenue'] ) ? (float) $day['revenue'] : 0.0,
				'addToCart' => isset( $day['add_to_cart'] ) ? (int) $day['add_to_cart'] : 0,
			);
		}

		return $series;
	}

	/**
	 * Totals for display.
	 *
	 * @return array{orders: int, revenue: float, units: int, add_to_cart: int, last30_orders: int, last30_revenue: float, last30_add_to_cart: int, top: array<int, array{id: int, units: int, title: string}>}
	 */
	public static function get_totals() {
		$last30             = get_option( self::OPTION_LAST_30, array() );
		$last30_orders      = 0;
		$last30_revenue     = 0.0;
		$last30_add_to_cart = 0;
		if ( is_array( $last30 ) ) {
			foreach ( $last30 as $day ) {
				if ( ! is_array( $day ) ) {
					continue;
				}
				$last30_orders      += isset( $day['orders'] ) ? (int) $day['orders'] : 0;
				$last30_revenue     += isset( $day['revenue'] ) ? (float) $day['revenue'] : 0.0;
				$last30_add_to_cart += isset( $day['add_to_cart'] ) ? (int) $day['add_to_cart'] : 0;
			}
		}

		$top_raw = get_option( self::OPTION_TOP, array() );
		$top     = array();
		if ( is_array( $top_raw ) ) {
			$i = 0;
			foreach ( $top_raw as $id => $qty ) {
				if ( $i >= 5 ) {
					break;
				}
				$product_id = (int) $id;
				$title      = self::resolve_product_title( $product_id );
				$top[]      = array(
					'id'    => $product_id,
					'units' => (int) $qty,
					'title' => $title,
				);
				++$i;
			}
		}

		return array(
			'orders'             => (int) get_option( self::OPTION_ORDERS, 0 ),
			'revenue'            => (float) get_option( self::OPTION_REVENUE, 0 ),
			'units'              => (int) get_option( self::OPTION_UNITS, 0 ),
			'add_to_cart'        => (int) get_option( self::OPTION_ADD_TO_CART, 0 ),
			'last30_orders'      => $last30_orders,
			'last30_revenue'     => $last30_revenue,
			'last30_add_to_cart' => $last30_add_to_cart,
			'top'                => $top,
		);
	}

	/**
	 * Human-readable name for a recorded product ID.
	 *
	 * `wc_get_product()` returns false for trashed products and for kit products
	 * read before the OfferKit product class is registered, which is how top
	 * bundles ended up displaying as a bare "#1771".
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	private static function resolve_product_title( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id < 1 ) {
			return __( 'Unknown bundle', 'offerkit-bundle-offers-for-woocommerce' );
		}

		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
			if ( $product && '' !== (string) $product->get_name() ) {
				return (string) $product->get_name();
			}
		}

		if ( function_exists( 'get_the_title' ) ) {
			$title = (string) get_the_title( $product_id );
			if ( '' !== trim( $title ) ) {
				return $title;
			}
		}

		return sprintf(
			/* translators: %d: product ID of a bundle that no longer exists */
			__( 'Deleted bundle (#%d)', 'offerkit-bundle-offers-for-woocommerce' ),
			$product_id
		);
	}

	/**
	 * Lifetime order counts keyed by offer product ID.
	 *
	 * @return array<int, int>
	 */
	public static function get_offer_order_counts() {
		$stored = get_option( self::OPTION_TOP, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}

		$counts = array();
		foreach ( $stored as $product_id => $orders ) {
			$product_id = (int) $product_id;
			if ( $product_id > 0 ) {
				$counts[ $product_id ] = max( 0, (int) $orders );
			}
		}

		return $counts;
	}

	/**
	 * Format money for admin display.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	private function format_money( $amount ) {
		if ( function_exists( 'wc_price' ) ) {
			return wp_strip_all_tags( wc_price( $amount ) );
		}

		return (string) $amount;
	}

	/**
	 * Render dashboard widget.
	 *
	 * @return void
	 */
	public function render_widget() {
		$totals   = self::get_totals();
		$series   = self::get_daily_series( 7 );
		$is_empty = ( 0 === $totals['orders'] && 0 === $totals['add_to_cart'] );
		?>
		<div class="bp-dash-widget">
			<?php if ( $is_empty ) : ?>
				<div class="bp-dash-widget__empty">
					<span class="dashicons dashicons-chart-bar" aria-hidden="true"></span>
					<p class="bp-dash-widget__empty-title">
						<?php esc_html_e( 'No bundle sales yet', 'offerkit-bundle-offers-for-woocommerce' ); ?>
					</p>
					<p class="bp-dash-widget__empty-sub">
						<?php esc_html_e( 'Create your first offer to start tracking orders, revenue, and add-to-carts right here.', 'offerkit-bundle-offers-for-woocommerce' ); ?>
					</p>
					<a class="bp-dash-widget__cta-btn" href="<?php echo esc_url( Menu::app_url( 'offers' ) ); ?>">
						<?php esc_html_e( 'Create an offer', 'offerkit-bundle-offers-for-woocommerce' ); ?>
						<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
					</a>
				</div>
			<?php else : ?>
				<div class="bp-dash-widget__hero">
					<span class="bp-dash-widget__hero-label">
						<?php esc_html_e( 'Lifetime bundle revenue', 'offerkit-bundle-offers-for-woocommerce' ); ?>
					</span>
					<div class="bp-dash-widget__hero-value">
						<?php echo esc_html( $this->format_money( $totals['revenue'] ) ); ?>
					</div>
					<div class="bp-dash-widget__hero-sub">
						<?php
						printf(
							/* translators: %s: formatted revenue for the last 30 days */
							esc_html__( '%s in the last 30 days', 'offerkit-bundle-offers-for-woocommerce' ),
							esc_html( $this->format_money( $totals['last30_revenue'] ) )
						);
						?>
					</div>
				</div>

				<div class="bp-dash-widget__stats">
					<div class="bp-dash-widget__stat">
						<span class="bp-dash-widget__stat-icon bp-dash-widget__stat-icon--orders">
							<span class="dashicons dashicons-cart" aria-hidden="true"></span>
						</span>
						<span>
							<span class="bp-dash-widget__stat-value"><?php echo esc_html( number_format_i18n( $totals['orders'] ) ); ?></span>
							<span class="bp-dash-widget__stat-label"><?php esc_html_e( 'Bundle orders', 'offerkit-bundle-offers-for-woocommerce' ); ?></span>
						</span>
					</div>
					<div class="bp-dash-widget__stat">
						<span class="bp-dash-widget__stat-icon bp-dash-widget__stat-icon--atc">
							<span class="dashicons dashicons-plus-alt" aria-hidden="true"></span>
						</span>
						<span>
							<span class="bp-dash-widget__stat-value"><?php echo esc_html( number_format_i18n( $totals['add_to_cart'] ) ); ?></span>
							<span class="bp-dash-widget__stat-label"><?php esc_html_e( 'Add to carts', 'offerkit-bundle-offers-for-woocommerce' ); ?></span>
						</span>
					</div>
				</div>

				<div class="bp-dash-widget__trend">
					<div class="bp-dash-widget__trend-label">
						<span><?php esc_html_e( 'Revenue — last 7 days', 'offerkit-bundle-offers-for-woocommerce' ); ?></span>
						<?php
						$peak = 0.0;
						foreach ( $series as $row ) {
							$peak = max( $peak, (float) $row['revenue'] );
						}
						if ( $peak > 0 ) :
							?>
							<span class="bp-dash-widget__trend-peak">
								<?php
								printf(
									/* translators: %s: highest single-day revenue in the range */
									esc_html__( 'Peak %s', 'offerkit-bundle-offers-for-woocommerce' ),
									esc_html( $this->format_money( $peak ) )
								);
								?>
							</span>
						<?php endif; ?>
					</div>
					<?php echo wp_kses( $this->render_trend_svg( $series ), Escaping::svg_tags() ); ?>
				</div>

				<div class="bp-dash-widget__cta">
					<a class="bp-dash-widget__cta-btn" href="<?php echo esc_url( Menu::app_url( 'analytics' ) ); ?>">
						<?php esc_html_e( 'View full analytics', 'offerkit-bundle-offers-for-woocommerce' ); ?>
						<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
					</a>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Build an inline SVG bar chart for a daily revenue series.
	 *
	 * Bars rather than a sparkline: daily revenue is a discrete per-day amount
	 * and most days are zero, so a connected line implies continuity that does
	 * not exist and collapses to a flat run with one spike.
	 *
	 * @param array<int, array{label: string, revenue: float, orders: int}> $series Daily series (chronological).
	 * @return string SVG markup.
	 */
	private function render_trend_svg( array $series ) {
		$count = count( $series );
		if ( $count < 2 ) {
			return '';
		}

		$values = array_map(
			static function ( $row ) {
				return (float) $row['revenue'];
			},
			$series
		);
		$max    = max( $values );
		if ( $max <= 0 ) {
			$max = 1.0;
		}

		$width      = 280;
		$height     = 92;
		$label_band = 28; // Reserved for a date label under every daily bar.
		$baseline   = $height - $label_band;
		$plot       = $baseline - 4;
		$gap        = 5;
		$bar_width  = max( 2.0, ( $width - ( $gap * ( $count - 1 ) ) ) / $count );
		$radius     = min( 2.5, $bar_width / 2 );

		ob_start();
		?>
		<svg viewBox="0 0 <?php echo (int) $width; ?> <?php echo (int) $height; ?>" width="100%" role="img" aria-label="<?php esc_attr_e( 'Daily bundle revenue for the last 7 days', 'offerkit-bundle-offers-for-woocommerce' ); ?>">
			<defs>
				<linearGradient id="bpDashBarFill" x1="0" y1="0" x2="0" y2="1">
					<stop offset="0%" stop-color="#7c3aed" />
					<stop offset="100%" stop-color="#4f46e5" />
				</linearGradient>
			</defs>
			<?php
			foreach ( $values as $i => $value ) {
				$x          = $i * ( $bar_width + $gap );
				$bar_height = ( $value / $max ) * $plot;
				$is_empty   = ( $value <= 0 );
				$bar_height = $is_empty ? 2.0 : max( 3.0, $bar_height );
				$y          = $baseline - $bar_height;
				$row        = $series[ $i ];
				$bar_center = $x + ( $bar_width / 2 );
				$tooltip    = sprintf(
					/* translators: 1: date label, 2: formatted revenue, 3: order count */
					__( '%1$s — %2$s from %3$d orders', 'offerkit-bundle-offers-for-woocommerce' ),
					isset( $row['label'] ) ? $row['label'] : '',
					$this->format_money( $value ),
					isset( $row['orders'] ) ? (int) $row['orders'] : 0
				);
				?>
				<rect
					class="bp-dash-widget__bar"
					x="<?php echo esc_attr( (string) round( $x, 2 ) ); ?>"
					y="<?php echo esc_attr( (string) round( $y, 2 ) ); ?>"
					width="<?php echo esc_attr( (string) round( $bar_width, 2 ) ); ?>"
					height="<?php echo esc_attr( (string) round( $bar_height, 2 ) ); ?>"
					rx="<?php echo esc_attr( (string) round( $radius, 2 ) ); ?>"
					fill="<?php echo esc_attr( $is_empty ? '#e2e8f0' : 'url(#bpDashBarFill)' ); ?>"
					tabindex="0"
					role="img"
					aria-label="<?php echo esc_attr( $tooltip ); ?>"
				><title><?php echo esc_html( $tooltip ); ?></title></rect>
				<text
					class="bp-dash-widget__date-label"
					x="<?php echo esc_attr( (string) round( $bar_center, 2 ) ); ?>"
					y="<?php echo esc_attr( (string) ( $height - 8 ) ); ?>"
					font-size="8"
					fill="#64748b"
					text-anchor="middle"
				><?php echo esc_html( isset( $row['label'] ) ? $row['label'] : '' ); ?></text>
				<?php
			}
			?>
			<line x1="0" y1="<?php echo esc_attr( (string) $baseline ); ?>" x2="<?php echo (int) $width; ?>" y2="<?php echo esc_attr( (string) $baseline ); ?>" stroke="#e2e8f0" stroke-width="1" />
		</svg>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render Analytics submenu page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'offerkit-bundle-offers-for-woocommerce' ) );
		}

		$totals = self::get_totals();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'OfferKit Analytics', 'offerkit-bundle-offers-for-woocommerce' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Lightweight local counters for bundle orders. Advanced analytics are available in OfferKit Pro.', 'offerkit-bundle-offers-for-woocommerce' ); ?>
			</p>

			<table class="widefat striped" style="max-width:640px;margin:1rem 0;">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Total bundle orders', 'offerkit-bundle-offers-for-woocommerce' ); ?></th>
						<td><?php echo esc_html( (string) $totals['orders'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Total bundle revenue', 'offerkit-bundle-offers-for-woocommerce' ); ?></th>
						<td><?php echo esc_html( $this->format_money( $totals['revenue'] ) ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Units sold', 'offerkit-bundle-offers-for-woocommerce' ); ?></th>
						<td><?php echo esc_html( (string) $totals['units'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Add to carts', 'offerkit-bundle-offers-for-woocommerce' ); ?></th>
						<td><?php echo esc_html( (string) $totals['add_to_cart'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Last 30 days — orders', 'offerkit-bundle-offers-for-woocommerce' ); ?></th>
						<td><?php echo esc_html( (string) $totals['last30_orders'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Last 30 days — add to carts', 'offerkit-bundle-offers-for-woocommerce' ); ?></th>
						<td><?php echo esc_html( (string) $totals['last30_add_to_cart'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Last 30 days — revenue', 'offerkit-bundle-offers-for-woocommerce' ); ?></th>
						<td><?php echo esc_html( $this->format_money( $totals['last30_revenue'] ) ); ?></td>
					</tr>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Top five bundles', 'offerkit-bundle-offers-for-woocommerce' ); ?></h2>
			<?php if ( empty( $totals['top'] ) ) : ?>
				<p><?php esc_html_e( 'No bundle sales recorded yet.', 'offerkit-bundle-offers-for-woocommerce' ); ?></p>
			<?php else : ?>
				<ol>
					<?php foreach ( $totals['top'] as $row ) : ?>
						<li>
							<?php
							printf(
								/* translators: 1: product title, 2: units */
								esc_html__( '%1$s (%2$d units)', 'offerkit-bundle-offers-for-woocommerce' ),
								esc_html( $row['title'] ),
								(int) $row['units']
							);
							?>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		</div>
		<?php
	}
}
