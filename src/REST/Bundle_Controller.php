<?php
/**
 * REST controller for bundle configuration (read-only on free).
 *
 * Free exposes GET only. Premium write routes live under the pro REST namespace.
 *
 * @package OfferKit
 */

namespace OfferKit\REST;

use OfferKit\Bundles\Product_Type\Bundle_Product_Type;
use OfferKit\Bundles\Repository\Bundle_Repository;
use OfferKit\Bundles\Schema\Schema_V1;
use OfferKit\Core\Capabilities;
use WP_Error;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under offerkit/v1 for product bundle configuration (GET).
 */
final class Bundle_Controller {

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
	 * Constructor.
	 *
	 * @param Bundle_Repository $repository Repository.
	 */
	public function __construct( Bundle_Repository $repository ) {
		$this->repository = $repository;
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

		register_rest_route(
			self::NAMESPACE,
			'/bundles/(?P<product_id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_bundle' ),
					'permission_callback' => array( $this, 'can_read_bundle' ),
					'args'                => $this->product_id_args(),
				),
			)
		);
	}

	/**
	 * Permission for GET: editors, or public read of published bundle config.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_read_bundle( $request ) {
		$edit = $this->can_edit_product( $request );
		if ( true === $edit ) {
			return true;
		}

		$product_id = (int) $request['product_id'];
		if ( $product_id < 1 ) {
			return new WP_Error(
				'offerkit_rest_invalid_product',
				__( 'A valid product ID is required.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		if ( $this->is_published_bundle_product( $product_id ) ) {
			return true;
		}

		if ( $edit instanceof WP_Error ) {
			return $edit;
		}

		return new WP_Error(
			'offerkit_rest_forbidden',
			__( 'Sorry, you are not allowed to view this bundle.', 'offerkit-bundle-offers-for-woocommerce' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Whether a product is a published OfferKit bundle (public read).
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	public function is_published_bundle_product( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id < 1 ) {
			return false;
		}

		$post = function_exists( 'get_post' ) ? get_post( $product_id ) : null;
		if ( ! $post || 'product' !== $post->post_type || 'publish' !== $post->post_status ) {
			return false;
		}

		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( $product_id );
		return $product && Bundle_Product_Type::TYPE === $product->get_type();
	}

	/**
	 * Permission: edit_products and edit that product when it exists.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_edit_product( $request ) {
		if ( ! Capabilities::current_user_can_edit_products() ) {
			return new WP_Error(
				'offerkit_rest_forbidden',
				__( 'Sorry, you are not allowed to edit products.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}

		$product_id = (int) $request['product_id'];
		if ( $product_id < 1 ) {
			return new WP_Error(
				'offerkit_rest_invalid_product',
				__( 'A valid product ID is required.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $product_id ) ) {
			// Allow when the post does not exist yet (new product) or cap is unavailable.
			$post = function_exists( 'get_post' ) ? get_post( $product_id ) : null;
			if ( $post ) {
				return new WP_Error(
					'offerkit_rest_forbidden',
					__( 'Sorry, you are not allowed to edit this product.', 'offerkit-bundle-offers-for-woocommerce' ),
					array( 'status' => 403 )
				);
			}
		}

		return true;
	}

	/**
	 * GET bundle configuration for a product.
	 *
	 * Editors receive the full config shell. Public (published) readers receive
	 * a non-sensitive storefront subset suitable for block/editor preview.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_bundle( $request ) {
		$product_id = (int) $request['product_id'];
		$config     = $this->repository->get( $product_id );

		$data = null !== $config
			? $config->to_array()
			: array(
				'schemaVersion' => Schema_V1::VERSION,
				'type'          => 'fixed',
				'pricing'       => Schema_V1::default_pricing(),
				'items'         => array(),
				'rules'         => Schema_V1::default_rules(),
				'display'       => Schema_V1::default_display(),
				'inventory'     => Schema_V1::default_inventory(),
			);

		$can_edit = true === $this->can_edit_product( $request );
		if ( ! $can_edit ) {
			$data = $this->public_config_subset( $data );
		}

		$response = array(
			'productId' => $product_id,
			'enabled'   => $this->repository->is_enabled( $product_id ),
			'config'    => $data,
			'public'    => ! $can_edit,
		);

		return $this->rest_response( $response );
	}

	/**
	 * Strip to storefront-safe config fields for public GET.
	 *
	 * @param array $config Full config array.
	 * @return array
	 */
	public function public_config_subset( array $config ) {
		return array(
			'schemaVersion' => isset( $config['schemaVersion'] ) ? (int) $config['schemaVersion'] : Schema_V1::VERSION,
			'type'          => isset( $config['type'] ) ? (string) $config['type'] : 'fixed',
			'pricing'       => isset( $config['pricing'] ) && is_array( $config['pricing'] )
				? $config['pricing']
				: Schema_V1::default_pricing(),
			'items'         => isset( $config['items'] ) && is_array( $config['items'] ) ? $config['items'] : array(),
			'rules'         => isset( $config['rules'] ) && is_array( $config['rules'] )
				? $config['rules']
				: Schema_V1::default_rules(),
			'display'       => isset( $config['display'] ) && is_array( $config['display'] )
				? $config['display']
				: Schema_V1::default_display(),
			'inventory'     => isset( $config['inventory'] ) && is_array( $config['inventory'] )
				? array(
					'mode' => isset( $config['inventory']['mode'] ) ? (string) $config['inventory']['mode'] : 'components',
				)
				: array( 'mode' => 'components' ),
		);
	}

	/**
	 * Product ID route args.
	 *
	 * @return array
	 */
	private function product_id_args() {
		return array(
			'product_id' => array(
				'description'       => __( 'Product ID.', 'offerkit-bundle-offers-for-woocommerce' ),
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);
	}

	/**
	 * Wrap data in a REST response when helpers exist.
	 *
	 * @param array $data Response data.
	 * @return WP_REST_Response|array
	 */
	private function rest_response( array $data ) {
		if ( function_exists( 'rest_ensure_response' ) ) {
			return rest_ensure_response( $data );
		}

		return new WP_REST_Response( $data, 200 );
	}
}
