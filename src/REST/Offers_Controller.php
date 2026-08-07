<?php
/**
 * REST controller for the offers list index.
 *
 * @package OfferKit
 */

namespace OfferKit\REST;

use OfferKit\Admin\Analytics\Free_Analytics;
use OfferKit\Bundles\Product_Type\Bundle_Product_Type;
use OfferKit\Bundles\Repository\Bundle_Repository;
use OfferKit\Bundles\Schema\Schema_V1;
use OfferKit\Bundles\Types\Type_Registry;
use OfferKit\Bundles\Validation\Configuration_Validator;
use OfferKit\Core\Capabilities;
use OfferKit\Storefront\Offer_Placement;
use WP_Error;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under offerkit/v1 for listing kit offers.
 */
final class Offers_Controller {

	/**
	 * REST namespace.
	 */
	const NAMESPACE = 'offerkit/v1';

	/**
	 * Upper bound per underlying query. A safety valve, not a page size.
	 */
	const MAX_ROWS = 2000;

	/**
	 * Bundle repository.
	 *
	 * @var Bundle_Repository
	 */
	private $repository;

	/**
	 * Installed bundle type implementations.
	 *
	 * @var Type_Registry|null
	 */
	private $types;

	/**
	 * Publish-level configuration validator.
	 *
	 * @var Configuration_Validator
	 */
	private $validator;

	/**
	 * Constructor.
	 *
	 * @param Bundle_Repository            $repository Repository.
	 * @param Type_Registry|null           $types      Installed types, when available.
	 * @param Configuration_Validator|null $validator  Publish validator.
	 */
	public function __construct(
		Bundle_Repository $repository,
		?Type_Registry $types = null,
		?Configuration_Validator $validator = null
	) {
		$this->repository = $repository;
		$this->types      = $types;
		$this->validator  = null !== $validator ? $validator : new Configuration_Validator();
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
			'/offers',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'list_offers' ),
					'permission_callback' => array( $this, 'can_list' ),
				),
			)
		);
	}

	/**
	 * Permission: editors only.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_list( $request ) {
		unset( $request );

		if ( ! Capabilities::current_user_can_edit_products() ) {
			return new WP_Error(
				'offerkit_rest_forbidden',
				__( 'Sorry, you are not allowed to list offers.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * GET kit products plus rows contributed by installed offer providers.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function list_offers( $request ) {
		unset( $request );

		$items = $this->query_kits();
		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Let separately installed offer providers append their list rows.
			 *
			 * @param array<int, array<string, mixed>> $items    Existing rows.
			 * @param int                              $max_rows Per-provider safety limit.
			 */
			$items = apply_filters( 'offerkit_offers_list_items', $items, self::MAX_ROWS );
		}
		$items        = is_array( $items ) ? $items : array();
		$total        = count( $items );
		$order_counts = Free_Analytics::get_offer_order_counts();
		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filter lifetime order counts keyed by offer product ID.
			 *
			 * Pro replaces the free counters with its analytics repository.
			 *
			 * @param array<int, int> $order_counts Order counts.
			 */
			$order_counts = apply_filters( 'offerkit_offer_order_counts', $order_counts );
		}
		$order_counts = is_array( $order_counts ) ? $order_counts : array();
		foreach ( $items as &$item ) {
			$offer_id           = isset( $item['id'] ) ? (int) $item['id'] : 0;
			$item['orderCount'] = isset( $order_counts[ $offer_id ] )
				? max( 0, (int) $order_counts[ $offer_id ] )
				: 0;
		}
		unset( $item );

		usort(
			$items,
			static function ( $a, $b ) {
				return strcmp( (string) $b['modified'], (string) $a['modified'] );
			}
		);

		// A safety valve rather than a page size; `total` lets the UI report if it is hit.
		return new WP_REST_Response(
			array(
				'offers'  => $items,
				'total'   => $total,
				'capped'  => $total >= ( self::MAX_ROWS * 2 ),
				'maxRows' => self::MAX_ROWS,
			),
			200
		);
	}

	/**
	 * Query kit bundle products.
	 *
	 * The OfferKit type meta is the canonical saved configuration marker.
	 * WooCommerce product-type terms can briefly be reset to `simple` when a
	 * newly created product is saved through CRUD, so relying on the taxonomy
	 * alone can hide a successfully published offer from this list.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function query_kits() {
		if ( ! function_exists( 'get_posts' ) ) {
			return array();
		}

		$posts = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => self::MAX_ROWS,
				'fields'         => 'all',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- canonical marker for OfferKit kit offers.
				'meta_query'     => array(
					array(
						'key'     => Schema_V1::META_BUNDLE_TYPE,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$needs_heal    = array();
		$needs_publish = array();
		$rows          = array();
		foreach ( $posts as $post ) {
			// Repair on shutdown — a GET must not write.
			if (
				function_exists( 'has_term' )
				&& ! has_term( Bundle_Product_Type::TYPE, 'product_type', (int) $post->ID )
			) {
				$needs_heal[] = (int) $post->ID;
			}

			$config = $this->repository->get( (int) $post->ID );
			$raw    = null !== $config ? $config->to_array() : array();
			$type   = isset( $raw['type'] ) ? (string) $raw['type'] : 'fixed';
			if ( null !== $this->types && ! $this->types->has( $type ) ) {
				continue;
			}

			$post_status = (string) $post->post_status;
			if (
				'draft' === $post_status
				&& ! empty( $raw['items'] )
				&& $this->repository->is_enabled( (int) $post->ID )
			) {
				// Older saves could be reset to Draft by a cached WooCommerce product
				// object after being published. Return the intended live state now and
				// repair the canonical post status after sending the response.
				$post_status    = 'publish';
				$needs_publish[] = (int) $post->ID;
			}

			$rows[] = $this->map_kit_row(
				array(
					'ID'            => (int) $post->ID,
					'post_title'    => $post->post_title,
					'post_status'   => $post_status,
					'post_modified' => $post->post_modified,
				),
				$raw
			);
		}

		$this->schedule_type_heal( $needs_heal );
		$this->schedule_status_heal( $needs_publish );

		return $rows;
	}

	/**
	 * Repair active kit products that WooCommerce reset to Draft after saving.
	 *
	 * @param int[] $product_ids Product IDs intended to be published.
	 * @return void
	 */
	private function schedule_status_heal( array $product_ids ) {
		$product_ids = array_values( array_unique( array_filter( array_map( 'intval', $product_ids ) ) ) );
		if ( empty( $product_ids ) || ! function_exists( 'add_action' ) || ! function_exists( 'wp_update_post' ) ) {
			return;
		}

		add_action(
			'shutdown',
			static function () use ( $product_ids ) {
				foreach ( $product_ids as $product_id ) {
					wp_update_post(
						array(
							'ID'          => $product_id,
							'post_status' => 'publish',
						)
					);
				}
			}
		);
	}

	/**
	 * Repair missing product_type terms after the response has been sent.
	 *
	 * @param int[] $product_ids Product IDs missing the bundle type term.
	 * @return void
	 */
	private function schedule_type_heal( array $product_ids ) {
		$product_ids = array_values( array_unique( array_filter( array_map( 'intval', $product_ids ) ) ) );
		if ( empty( $product_ids ) || ! function_exists( 'add_action' ) || ! function_exists( 'wp_set_object_terms' ) ) {
			return;
		}

		add_action(
			'shutdown',
			static function () use ( $product_ids ) {
				foreach ( $product_ids as $product_id ) {
					wp_set_object_terms( $product_id, Bundle_Product_Type::TYPE, 'product_type' );
				}
			}
		);
	}

	/**
	 * Map a kit product post to a list row.
	 *
	 * @param array<string, mixed> $post   Post fields.
	 * @param array<string, mixed> $config Bundle config array.
	 * @return array<string, mixed>
	 */
	public function map_kit_row( array $post, array $config ) {
		$items      = isset( $config['items'] ) && is_array( $config['items'] ) ? $config['items'] : array();
		$enabled    = $this->repository->is_enabled( (int) $post['ID'] );
		$live       = $enabled && 'publish' === $post['post_status'];
		$can_enable = $this->validator->validate( $config )->is_ok();
		$view_url = Offer_Placement::view_url(
			(int) $post['ID'],
			$config,
			(string) $post['post_status']
		);
		$host_id  = isset( $config['display']['hostProductId'] )
			? (int) $config['display']['hostProductId']
			: 0;

		$type_id = isset( $config['type'] ) ? (string) $config['type'] : 'fixed';

		return array(
			'id'            => (int) $post['ID'],
			'kind'          => 'kit',
			'typeId'        => $type_id,
			'name'          => (string) $post['post_title'],
			'status'        => $live ? 'published' : 'draft',
			'enabled'       => $enabled,
			'canEnable'     => $can_enable,
			'productCount'  => count( $items ),
			'modified'      => (string) $post['post_modified'],
			'permalink'     => $view_url,
			'postStatus'    => (string) $post['post_status'],
			'hostProductId' => $host_id,
		);
	}
}
