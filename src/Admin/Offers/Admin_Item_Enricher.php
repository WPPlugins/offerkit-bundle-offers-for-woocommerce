<?php
/**
 * Admin product details for offer item editors.
 *
 * @package OfferKit
 */

namespace OfferKit\Admin\Offers;

defined( 'ABSPATH' ) || exit;

/**
 * Adds live WooCommerce product details to persisted offer items.
 */
final class Admin_Item_Enricher {

	/**
	 * Attach live product name, image, price, stock and variation data.
	 *
	 * @param array<int, mixed> $items Persisted items.
	 * @return array<int, array<string, mixed>>
	 */
	public static function enrich( array $items ) {
		$out = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$product_id   = isset( $item['productId'] ) ? (int) $item['productId'] : 0;
			$variation_id = isset( $item['variationId'] ) ? (int) $item['variationId'] : 0;
			$lookup_id    = $variation_id > 0 ? $variation_id : $product_id;
			$meta         = array(
				'name'         => $product_id > 0 ? sprintf( 'Product #%d', $product_id ) : '',
				'sku'          => '',
				'price'        => '',
				'priceHtml'    => '',
				'type'         => '',
				'stock_status' => '',
				'image'        => '',
				'variations'   => array(),
			);

			if ( $lookup_id > 0 && function_exists( 'wc_get_product' ) ) {
				$product = wc_get_product( $lookup_id );
				if ( $product ) {
					$parent_for_vars = null;
					if ( method_exists( $product, 'is_type' ) && $product->is_type( 'variation' ) ) {
						$parent_id = (int) $product->get_parent_id();
						if ( $parent_id > 0 ) {
							$parent_for_vars = wc_get_product( $parent_id );
						}
					} elseif ( method_exists( $product, 'is_type' ) && $product->is_type( 'variable' ) ) {
						$parent_for_vars = $product;
					} elseif ( $product_id > 0 && $product_id !== $lookup_id ) {
						$parent_for_vars = wc_get_product( $product_id );
					} else {
						$maybe_parent = wc_get_product( $product_id );
						if ( $maybe_parent && method_exists( $maybe_parent, 'is_type' ) && $maybe_parent->is_type( 'variable' ) ) {
							$parent_for_vars = $maybe_parent;
						}
					}

					$display_product = $product;
					if ( $parent_for_vars && empty( $item['shopperChoosesVariation'] ) && $variation_id < 1 ) {
						$display_product = $parent_for_vars;
					} elseif ( $parent_for_vars && ! empty( $item['shopperChoosesVariation'] ) ) {
						$display_product = $parent_for_vars;
					}

					$image_id  = (int) $display_product->get_image_id();
					$image_url = '';
					if ( $image_id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
						$url       = wp_get_attachment_image_url( $image_id, 'thumbnail' );
						$image_url = $url ? (string) $url : '';
					}
					$price = $display_product->get_price();
					$meta  = array(
						'name'         => $display_product->get_name(),
						'sku'          => (string) $display_product->get_sku(),
						'price'        => $price,
						'priceHtml'    => function_exists( 'wc_price' )
							? html_entity_decode( wp_strip_all_tags( wc_price( $price ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' )
							: (string) $price,
						'type'         => $parent_for_vars ? $parent_for_vars->get_type() : $display_product->get_type(),
						'stock_status' => $display_product->get_stock_status(),
						'image'        => $image_url,
						'variations'   => self::format_variations( $parent_for_vars ? $parent_for_vars : $display_product ),
					);
				}
			}

			$item['_meta'] = $meta;
			$out[]         = $item;
		}

		return $out;
	}

	/**
	 * Build variation rows for an admin item editor.
	 *
	 * @param \WC_Product|null|false $product Product.
	 * @return array<int, array<string, mixed>>
	 */
	private static function format_variations( $product ) {
		if ( ! $product || ! method_exists( $product, 'is_type' ) || ! $product->is_type( 'variable' ) ) {
			return array();
		}
		if ( ! method_exists( $product, 'get_available_variations' ) ) {
			return array();
		}

		$rows       = array();
		$variations = $product->get_available_variations();
		if ( ! is_array( $variations ) ) {
			return array();
		}

		foreach ( $variations as $variation ) {
			if ( ! is_array( $variation ) || empty( $variation['variation_id'] ) ) {
				continue;
			}
			$rows[] = array(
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

		return $rows;
	}
}
