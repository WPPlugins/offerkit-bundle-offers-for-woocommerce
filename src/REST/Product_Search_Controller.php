<?php
/**
 * REST controller for admin product search.
 *
 * @package OfferKit
 */

namespace OfferKit\REST;

use OfferKit\Core\Capabilities;
use WP_Error;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Search WooCommerce products by title, SKU, or ID for the item builder.
 */
final class Product_Search_Controller {

	/**
	 * REST namespace.
	 */
	const NAMESPACE = 'offerkit/v1';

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
			'/products/search',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'search_products' ),
					'permission_callback' => array( $this, 'can_search' ),
					'args'                => array(
						'search'   => array(
							'description'       => __( 'Search by title, SKU, or product ID.', 'offerkit-bundle-offers-for-woocommerce' ),
							'type'              => 'string',
							'required'          => false,
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'per_page' => array(
							'description'       => __( 'Max results.', 'offerkit-bundle-offers-for-woocommerce' ),
							'type'              => 'integer',
							'required'          => false,
							'default'           => 20,
							'sanitize_callback' => 'absint',
						),
						'page'     => array(
							'description'       => __( 'Page of results (1-based).', 'offerkit-bundle-offers-for-woocommerce' ),
							'type'              => 'integer',
							'required'          => false,
							'default'           => 1,
							'sanitize_callback' => 'absint',
						),
						'omit_ids' => array(
							'description'       => __( 'Comma-separated product IDs to omit from results (e.g. the offer being edited).', 'offerkit-bundle-offers-for-woocommerce' ),
							'type'              => 'string',
							'required'          => false,
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);
	}

	/**
	 * Permission: edit_products.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_search( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		if ( ! Capabilities::current_user_can_edit_products() ) {
			return new WP_Error(
				'offerkit_rest_forbidden',
				__( 'Sorry, you are not allowed to search products.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Search products.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|array
	 */
	public function search_products( $request ) {
		$search   = (string) $request->get_param( 'search' );
		$per_page = (int) $request->get_param( 'per_page' );
		$page     = (int) $request->get_param( 'page' );
		$exclude  = $this->parse_exclude_ids( (string) $request->get_param( 'omit_ids' ) );
		if ( $per_page < 1 ) {
			$per_page = 20;
		}
		if ( $per_page > 100 ) {
			$per_page = 100;
		}
		if ( $page < 1 ) {
			$page = 1;
		}

		$results = $this->query_products( $search, $per_page, $page, $exclude );

		if ( function_exists( 'rest_ensure_response' ) ) {
			return rest_ensure_response(
				array(
					'products' => $results,
					'page'     => $page,
					'perPage'  => $per_page,
				)
			);
		}

		return new WP_REST_Response(
			array(
				'products' => $results,
				'page'     => $page,
				'perPage'  => $per_page,
			),
			200
		);
	}

	/**
	 * @param string $raw Comma-separated IDs.
	 * @return int[]
	 */
	private function parse_exclude_ids( $raw ) {
		$ids = array();
		foreach ( preg_split( '/[\s,]+/', (string) $raw ) as $part ) {
			$id = absint( $part );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Query products via WooCommerce APIs when available.
	 *
	 * Returns an empty list when WooCommerce is missing (tests / misconfigured).
	 *
	 * @param string $search     Search term.
	 * @param int    $per_page   Max results.
	 * @param int    $page       1-based page.
	 * @param int[]  $exclude_ids Product IDs to skip.
	 * @return array<int, array>
	 */
	public function query_products( $search, $per_page = 20, $page = 1, array $exclude_ids = array() ) {
		if ( ! function_exists( 'wc_get_products' ) && ! class_exists( 'WC_Product_Query', false ) ) {
			return array();
		}

		$search      = trim( (string) $search );
		$per_page    = max( 1, min( 100, (int) $per_page ) );
		$page        = max( 1, (int) $page );
		$exclude_ids = array_values( array_filter( array_map( 'intval', $exclude_ids ) ) );
		$ids         = array();

		if ( 1 === $page && '' !== $search && ctype_digit( $search ) ) {
			$id = (int) $search;
			if ( $id > 0 && ! in_array( $id, $exclude_ids, true ) && function_exists( 'wc_get_product' ) ) {
				$product = wc_get_product( $id );
				if ( $product && $this->is_searchable_product( $product ) ) {
					$ids[] = $id;
				}
			}
		}

		if ( 1 === $page && '' !== $search && function_exists( 'wc_get_product_id_by_sku' ) ) {
			$sku_id = (int) wc_get_product_id_by_sku( $search );
			if ( $sku_id > 0 && ! in_array( $sku_id, $exclude_ids, true ) && ! in_array( $sku_id, $ids, true ) ) {
				$product = function_exists( 'wc_get_product' ) ? wc_get_product( $sku_id ) : null;
				if ( $product && $this->is_searchable_product( $product ) ) {
					$ids[] = $sku_id;
				}
			}
		}

		// Omit in PHP rather than post__not_in (VIP guidance); over-fetch to fill the page.
		$query_args = array(
			'status'  => array( 'publish', 'private', 'draft' ),
			'limit'   => min( 100, $per_page + count( $exclude_ids ) ),
			'page'    => $page,
			'orderby' => '' !== $search ? 'title' : 'date',
			'order'   => '' !== $search ? 'ASC' : 'DESC',
			'return'  => 'ids',
			'type'    => array( 'simple', 'variable', 'subscription', 'variable-subscription' ),
		);

		if ( '' !== $search ) {
			$query_args['s'] = $search;
		}

		$found = $this->run_product_query( $query_args );
		foreach ( $found as $found_id ) {
			$found_id = (int) $found_id;
			if ( $found_id < 1 || in_array( $found_id, $exclude_ids, true ) || in_array( $found_id, $ids, true ) ) {
				continue;
			}
			$ids[] = $found_id;
			if ( count( $ids ) >= $per_page ) {
				break;
			}
		}

		$ids = array_slice( $ids, 0, $per_page );
		$out = array();

		foreach ( $ids as $product_id ) {
			$row = $this->format_product( $product_id );
			if ( null !== $row ) {
				$out[] = $row;
			}
		}

		return $out;
	}

	/**
	 * Run a WC product query, preferring wc_get_products.
	 *
	 * @param array $args Query args.
	 * @return int[]
	 */
	private function run_product_query( array $args ) {
		if ( function_exists( 'wc_get_products' ) ) {
			$ids = wc_get_products( $args );
			return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
		}

		if ( class_exists( 'WC_Product_Query', false ) ) {
			$query = new \WC_Product_Query( $args );
			$ids   = $query->get_products();
			return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
		}

		return array();
	}

	/**
	 * Whether a product type is usable as a bundle component.
	 *
	 * @param object $product WC product.
	 * @return bool
	 */
	private function is_searchable_product( $product ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_type' ) || ! method_exists( $product, 'get_id' ) ) {
			return false;
		}

		$product_id = (int) $product->get_id();
		$type       = (string) $product->get_type();

		// Never allow OfferKit kits / offers as components of another offer.
		if ( 'offerkit_bundle' === $type ) {
			return false;
		}
		if ( function_exists( 'has_term' ) && has_term( 'offerkit_bundle', 'product_type', $product_id ) ) {
			return false;
		}
		if ( method_exists( $product, 'get_meta' ) ) {
			$schema = $product->get_meta( \OfferKit\Bundles\Schema\Schema_V1::META_SCHEMA_VERSION, true );
			if ( '' !== $schema && false !== $schema && null !== $schema ) {
				return false;
			}
			$items_meta = $product->get_meta( \OfferKit\Bundles\Schema\Schema_V1::META_ITEMS, true );
			if ( ! empty( $items_meta ) ) {
				return false;
			}
		}

		$allowed = array( 'simple', 'variable', 'subscription', 'variable-subscription' );
		return in_array( $type, $allowed, true );
	}

	/**
	 * Format a product for the admin search response.
	 *
	 * @param int $product_id Product ID.
	 * @return array|null
	 */
	private function format_product( $product_id ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || ! $this->is_searchable_product( $product ) ) {
			return null;
		}

		$image_id  = (int) $product->get_image_id();
		$image_url = '';
		if ( $image_id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
			$url       = wp_get_attachment_image_url( $image_id, 'thumbnail' );
			$image_url = $url ? (string) $url : '';
		}

		$row = array(
			'id'           => (int) $product->get_id(),
			'name'         => $product->get_name(),
			'sku'          => (string) $product->get_sku(),
			'price'        => $product->get_price(),
			'priceHtml'    => function_exists( 'wc_price' )
				? html_entity_decode( wp_strip_all_tags( wc_price( $product->get_price() ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' )
				: (string) $product->get_price(),
			'type'         => $product->get_type(),
			'stock_status' => $product->get_stock_status(),
			'image'        => $image_url,
			'variations'   => array(),
		);

		if ( method_exists( $product, 'is_type' ) && $product->is_type( 'variable' ) && method_exists( $product, 'get_available_variations' ) ) {
			$variations = $product->get_available_variations();
			if ( is_array( $variations ) ) {
				foreach ( $variations as $variation ) {
					if ( ! is_array( $variation ) || empty( $variation['variation_id'] ) ) {
						continue;
					}
					$row['variations'][] = array(
						'id'           => (int) $variation['variation_id'],
						'attributes'   => isset( $variation['attributes'] ) && is_array( $variation['attributes'] )
							? $variation['attributes']
							: array(),
						'price'        => isset( $variation['display_price'] ) ? $variation['display_price'] : null,
						'sku'          => isset( $variation['sku'] ) ? (string) $variation['sku'] : '',
						'selectable'   => ( $variation['variation_is_active'] ?? true ) && ( $variation['is_purchasable'] ?? true ),
						'stock_status' => isset( $variation['is_in_stock'] ) && $variation['is_in_stock']
							? 'instock'
							: 'outofstock',
					);
				}
			}
		}

		return $row;
	}
}
