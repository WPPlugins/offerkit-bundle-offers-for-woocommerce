<?php
/**
 * Public REST price preview for storefront bundle selection.
 *
 * @package OfferKit
 */

namespace OfferKit\REST;

use OfferKit\Bundles\Domain\Bundle_Context;
use OfferKit\Bundles\Inventory\Inventory_Service;
use OfferKit\Bundles\Pricing\Pricing_Engine;
use OfferKit\Bundles\Product_Type\Bundle_Product_Type;
use OfferKit\Bundles\Repository\Bundle_Repository;
use OfferKit\Bundles\Types\Type_Registry;
use OfferKit\Bundles\Validation\Selection_Normalizer;
use WP_Error;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Lightweight server-authoritative price preview for published bundles.
 */
final class Price_Preview_Controller {

	/**
	 * REST namespace.
	 */
	const NAMESPACE = 'offerkit/v1';

	/**
	 * Bundle repository.
	 *
	 * @var Bundle_Repository
	 */
	private $repository;

	/**
	 * Pricing engine.
	 *
	 * @var Pricing_Engine
	 */
	private $pricing;

	/**
	 * Inventory service.
	 *
	 * @var Inventory_Service
	 */
	private $inventory;

	/**
	 * Type registry.
	 *
	 * @var Type_Registry
	 */
	private $types;

	/**
	 * Server-authoritative selection normalizer.
	 *
	 * @var Selection_Normalizer
	 */
	private $selection_normalizer;

	/**
	 * Constructor.
	 *
	 * @param Bundle_Repository         $repository Repository.
	 * @param Pricing_Engine            $pricing    Pricing.
	 * @param Inventory_Service         $inventory  Inventory.
	 * @param Type_Registry             $types                Types.
	 * @param Selection_Normalizer|null $selection_normalizer Selection normalizer.
	 */
	public function __construct(
		Bundle_Repository $repository,
		Pricing_Engine $pricing,
		Inventory_Service $inventory,
		Type_Registry $types,
		?Selection_Normalizer $selection_normalizer = null
	) {
		$this->repository           = $repository;
		$this->pricing              = $pricing;
		$this->inventory            = $inventory;
		$this->types                = $types;
		$this->selection_normalizer = null !== $selection_normalizer ? $selection_normalizer : new Selection_Normalizer();
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}

		$args = array(
			'product_id' => array(
				'description'       => __( 'Bundle product ID.', 'offerkit-bundle-offers-for-woocommerce' ),
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
			'selected'   => array(
				'description' => __( 'Selected items (JSON array or list).', 'offerkit-bundle-offers-for-woocommerce' ),
				'required'    => false,
			),
			'quantity'   => array(
				'description'       => __( 'Bundle quantity.', 'offerkit-bundle-offers-for-woocommerce' ),
				'type'              => 'integer',
				'required'          => false,
				'default'           => 1,
				'sanitize_callback' => 'absint',
			),
		);

		register_rest_route(
			self::NAMESPACE,
			'/bundles/(?P<product_id>\d+)/price-preview',
			array(
				array(
					'methods'             => array( 'GET', 'POST' ),
					'callback'            => array( $this, 'preview' ),
					'permission_callback' => array( $this, 'can_preview' ),
					'args'                => $args,
				),
			)
		);
	}

	/**
	 * Public for published bundle products only.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_preview( $request ) {
		$product_id = (int) $request['product_id'];
		if ( $product_id < 1 ) {
			return new WP_Error(
				'offerkit_rest_invalid_product',
				__( 'A valid product ID is required.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		if ( ! function_exists( 'wc_get_product' ) ) {
			return new WP_Error(
				'offerkit_rest_unavailable',
				__( 'WooCommerce is not available.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 503 )
			);
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || Bundle_Product_Type::TYPE !== $product->get_type() ) {
			return new WP_Error(
				'offerkit_rest_not_bundle',
				__( 'Product is not an OfferKit bundle.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 404 )
			);
		}

		$status = method_exists( $product, 'get_status' ) ? $product->get_status() : 'publish';
		if ( 'publish' !== $status && ! ( function_exists( 'current_user_can' ) && current_user_can( 'edit_post', $product_id ) ) ) {
			return new WP_Error(
				'offerkit_rest_forbidden',
				__( 'This bundle is not publicly available.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}

		if ( ! $this->within_rate_limit() ) {
			return new WP_Error(
				'offerkit_rest_rate_limited',
				__( 'Too many price requests. Please slow down and try again shortly.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 429 )
			);
		}

		return true;
	}

	/**
	 * Requests allowed per client per window.
	 */
	const RATE_LIMIT = 120;

	/**
	 * Rate limit window in seconds.
	 */
	const RATE_WINDOW = 60;

	/**
	 * Cheap per-client throttle for this unauthenticated endpoint.
	 *
	 * Every call runs a full pricing calculation plus a product lookup per
	 * component, so an unthrottled endpoint is a convenient amplification target.
	 * Logged-in shoppers configuring a bundle stay far below the ceiling.
	 *
	 * @return bool
	 */
	private function within_rate_limit() {
		if ( ! function_exists( 'get_transient' ) || ! function_exists( 'set_transient' ) ) {
			return true;
		}

		/**
		 * Filters the price-preview rate limit (requests per window, 0 disables).
		 *
		 * @param int $limit Requests allowed per window.
		 */
		$limit = (int) apply_filters( 'offerkit_price_preview_rate_limit', self::RATE_LIMIT );
		if ( $limit < 1 ) {
			return true;
		}

		$client = '';
		if ( function_exists( 'get_current_user_id' ) && get_current_user_id() > 0 ) {
			$client = 'u' . get_current_user_id();
		} elseif ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$client = 'i' . md5( (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		if ( '' === $client ) {
			return true;
		}

		$key   = 'offerkit_pp_' . $client;
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}

		set_transient( $key, $count + 1, self::RATE_WINDOW );

		return true;
	}

	/**
	 * Calculate a price preview for the posted selection.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function preview( $request ) {
		$product_id = (int) $request['product_id'];
		$config_obj = $this->repository->get( $product_id );
		if ( null === $config_obj ) {
			return new WP_Error(
				'offerkit_rest_missing_config',
				__( 'This bundle is not configured.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 404 )
			);
		}

		$config   = $config_obj->to_array();
		$selected = $this->normalize_selected( $this->parse_selected( $request ) );
		if ( empty( $selected ) ) {
			$selected = isset( $config['items'] ) && is_array( $config['items'] ) ? $config['items'] : array();
		} else {
			$normalized = $this->selection_normalizer->normalize( $config, $selected );
			if ( ! empty( $normalized['errors'] ) ) {
				$message = reset( $normalized['errors'] );
				return new WP_Error(
					'offerkit_rest_invalid_selection',
					is_string( $message )
						? $message
						: __( 'This bundle selection is invalid.', 'offerkit-bundle-offers-for-woocommerce' ),
					array( 'status' => 400 )
				);
			}
			$selected = $normalized['items'];
		}

		// Clamp: nothing legitimate previews thousands of bundles at once.
		$bundle_qty = min( 999, max( 1, (int) $request['quantity'] ) );
		$context    = new Bundle_Context(
			$product_id,
			$config,
			$selected,
			array( 'bundle' => $bundle_qty )
		);

		$type_id = isset( $config['type'] ) ? (string) $config['type'] : 'fixed';
		$type    = $this->types->get( $type_id );
		$price   = null !== $type
			? $type->calculate_price( $context )
			: $this->pricing->calculate( $context );

		$availability = $this->inventory->get_availability( $context );
		$count        = 0;
		foreach ( $selected as $row ) {
			if ( is_array( $row ) && isset( $row['quantity'] ) && (int) $row['quantity'] > 0 ) {
				++$count;
			} elseif ( is_array( $row ) && ( ! isset( $row['quantity'] ) || (int) $row['quantity'] > 0 ) ) {
				++$count;
			}
		}

		$mode     = $config['pricing']['taxDisplay'] ?? 'inherit';
		$product  = 'inherit' !== $mode && function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		$format   = static function ( $amount ) use ( $product, $mode ) {
			return function_exists( 'wc_price' ) ? wc_price( \OfferKit\Storefront\Price_Display::for_display( (float) $amount, $product, $mode ) ) : (string) $amount;
		};
		$lines    = $price->get_line_amounts();
		$units    = array();
		$quantity = 0;
		foreach ( $selected as $row ) {
			$id  = $row['id'] ?? '';
			$qty = (int) ( $row['quantity'] ?? 1 );
			if ( $qty > 0 && isset( $lines[ $id ] ) ) {
				$quantity    += $qty;
				$units[ $id ] = $format( (float) $lines[ $id ] / $qty );
			}
		}

		$data = array(
			/* translators: %d: number of items in the bundle. */
			'count_label'     => sprintf( _n( '%d item included', '%d items included', $quantity, 'offerkit-bundle-offers-for-woocommerce' ), $quantity ),
			/* translators: %d: maximum purchasable bundle quantity. */
			'stock_label'     => null === $availability->get_max_quantity() ? '' : sprintf( __( 'Maximum available: %d', 'offerkit-bundle-offers-for-woocommerce' ), $availability->get_max_quantity() ),
			'unit_html'       => $units,
			'product_id'      => $product_id,
			'subtotal'        => $price->get_subtotal(),
			'discount_total'  => $price->get_discount_total(),
			'total'           => $price->get_total(),
			'line_amounts'    => $price->get_line_amounts(),
			'subtotal_html'   => $format( $price->get_subtotal() ),
			'discount_html'   => $format( $price->get_discount_total() ),
			'total_html'      => $format( $price->get_total() ),
			'savings_html'    => $format( $price->get_discount_total() ),
			'selected_count'  => $count,
			'max_purchasable' => $availability->get_max_quantity(),
			'is_available'    => $availability->is_available(),
			'errors'          => $availability->is_available()
				? array()
				: array( __( 'This selection is not available.', 'offerkit-bundle-offers-for-woocommerce' ) ),
		);

		$response = new WP_REST_Response( $data, 200 );
		$response->header( 'Cache-Control', 'no-store, max-age=0' );

		return $response;
	}

	/**
	 * Parse selected items from GET query or POST body.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	private function parse_selected( $request ) {
		$raw = $request->get_param( 'selected' );
		if ( null === $raw || '' === $raw ) {
			$json_body = $request->get_json_params();
			if ( is_array( $json_body ) && isset( $json_body['selected'] ) ) {
				$raw = $json_body['selected'];
			}
		}

		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			return is_array( $decoded ) ? $decoded : array();
		}

		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Drop unchecked / zero-qty rows so cart-style max(1, qty) cannot resurrect them.
	 *
	 * @param array $selected Raw selection.
	 * @return array
	 */
	private function normalize_selected( array $selected ) {
		$out = array();
		foreach ( $selected as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$qty = isset( $row['quantity'] ) ? (int) $row['quantity'] : 0;
			if ( $qty < 1 ) {
				continue;
			}
			if ( isset( $row['selected'] ) && empty( $row['selected'] ) ) {
				continue;
			}
			$out[] = $row;
		}
		return $out;
	}
}
