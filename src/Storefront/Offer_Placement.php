<?php
/**
 * Links kit products to the storefront product pages where they should appear.
 *
 * Kits remain `offerkit_bundle` products for cart/config. Shoppers see the
 * offer on each product included in the kit.
 * A product may be linked to multiple kits.
 *
 * @package OfferKit
 */

namespace OfferKit\Storefront;

use OfferKit\Bundles\Product_Type\Bundle_Product_Type;
use OfferKit\Bundles\Schema\Schema_V1;

defined( 'ABSPATH' ) || exit;

/**
 * Placement helpers for kit → product page linking.
 */
final class Offer_Placement {

	/**
	 * Legacy meta on a regular product: single kit ID (still read for back-compat).
	 */
	const META_LINKED_KIT = '_offerkit_linked_kit_id';

	/**
	 * Meta on a regular product: list of kit IDs that should render there.
	 */
	const META_LINKED_KITS = '_offerkit_linked_kit_ids';

	/**
	 * Meta on the kit: product IDs currently linked for display.
	 */
	const META_LINKED_TARGETS = '_offerkit_linked_targets';

	/**
	 * Resolve which kit (if any) should render on a product page.
	 *
	 * Prefer the first live linked kit.
	 *
	 * @param int $product_id Current product page ID.
	 * @return int Kit product ID or 0.
	 */
	public static function resolve_kit_for_product_page( $product_id ) {
		$kits = self::resolve_kits_for_product_page( $product_id );
		return ! empty( $kits ) ? (int) $kits[0] : 0;
	}

	/**
	 * Resolve all live kits that should render on a product page.
	 *
	 * @param int $product_id Current product page ID.
	 * @return int[]
	 */
	public static function resolve_kits_for_product_page( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id < 1 ) {
			return array();
		}

		$linked = self::get_linked_kit_ids( $product_id );
		$live   = array();
		foreach ( $linked as $kit_id ) {
			if ( self::kit_is_live( $kit_id ) ) {
				$live[] = $kit_id;
			}
		}

		if ( ! empty( $live ) ) {
			return self::sort_kits_for_display( $live );
		}

		if ( self::is_kit_product( $product_id ) && self::kit_is_live( $product_id ) ) {
			$display = get_post_meta( $product_id, Schema_V1::META_DISPLAY, true );
			$host    = is_array( $display ) && isset( $display['hostProductId'] )
				? (int) $display['hostProductId']
				: 0;
			if ( $host > 0 ) {
				return array();
			}
			return array( $product_id );
		}

		return array();
	}

	/**
	 * Sync linked product-page meta after a kit is saved.
	 *
	 * @param int                  $kit_id Kit product ID.
	 * @param array<string, mixed> $config Sanitized kit config.
	 * @return void
	 */
	public static function sync_links( $kit_id, array $config ) {
		$kit_id = (int) $kit_id;
		if ( $kit_id < 1 ) {
			return;
		}

		$previous = get_post_meta( $kit_id, self::META_LINKED_TARGETS, true );
		$previous = is_array( $previous ) ? array_map( 'intval', $previous ) : array();

		$targets = self::targets_for_config( $config );

		foreach ( $previous as $old_id ) {
			if ( $old_id > 0 && ! in_array( $old_id, $targets, true ) ) {
				self::unlink_kit_from_product( $old_id, $kit_id );
			}
		}

		foreach ( $targets as $target_id ) {
			self::link_kit_to_product( $target_id, $kit_id );
		}

		update_post_meta( $kit_id, self::META_LINKED_TARGETS, $targets );
	}

	/**
	 * Clear placement links for a kit.
	 *
	 * @param int $kit_id Kit product ID.
	 * @return void
	 */
	public static function clear_links( $kit_id ) {
		$kit_id = (int) $kit_id;
		if ( $kit_id < 1 ) {
			return;
		}

		$previous = get_post_meta( $kit_id, self::META_LINKED_TARGETS, true );
		$previous = is_array( $previous ) ? array_map( 'intval', $previous ) : array();
		foreach ( $previous as $old_id ) {
			if ( $old_id > 0 ) {
				self::unlink_kit_from_product( $old_id, $kit_id );
			}
		}
		delete_post_meta( $kit_id, self::META_LINKED_TARGETS );
	}

	/**
	 * Product page IDs where this kit should appear.
	 *
	 * @param array<string, mixed> $config Kit config.
	 * @return int[]
	 */
	public static function targets_for_config( array $config ) {
		$type  = isset( $config['type'] ) ? (string) $config['type'] : 'fixed';
		$items = isset( $config['items'] ) && is_array( $config['items'] ) ? $config['items'] : array();

		$is_kit_items = 'fixed' === $type
			|| ( '' === $type && ! empty( $items ) );

		if ( $is_kit_items ) {
			$ids = array();
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$pid = 0;
				if ( isset( $item['productId'] ) ) {
					$pid = (int) $item['productId'];
				} elseif ( isset( $item['product_id'] ) ) {
					$pid = (int) $item['product_id'];
				}
				$pid = self::storefront_product_id( $pid );
				if ( $pid > 0 ) {
					$ids[] = $pid;
				}
			}
			return (array) apply_filters( 'offerkit_offer_placement_targets', array_values( array_unique( $ids ) ), $config );
		}

		$display = isset( $config['display'] ) && is_array( $config['display'] ) ? $config['display'] : array();
		$host    = isset( $display['hostProductId'] ) ? (int) $display['hostProductId'] : 0;
		$host    = self::storefront_product_id( $host );
		return (array) apply_filters( 'offerkit_offer_placement_targets', $host > 0 ? array( $host ) : array(), $config );
	}

	/**
	 * Re-sync placement links for every OfferKit kit product.
	 *
	 * Used after placement rule changes so existing offers appear on component pages.
	 *
	 * @param int $limit  Kits to process (-1 for all). Batch this on large stores.
	 * @param int $offset Offset into the ID-ordered kit list.
	 * @return int Number of kits processed.
	 */
	public static function resync_all_kits( $limit = -1, $offset = 0 ) {
		if ( ! function_exists( 'get_posts' ) ) {
			return 0;
		}

		$kit_ids = get_posts(
			array(
				'post_type'              => 'product',
				'post_status'            => array( 'publish', 'draft', 'private', 'pending' ),
				'posts_per_page'         => (int) $limit,
				'offset'                 => max( 0, (int) $offset ),
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => 'product_type',
						'field'    => 'slug',
						'terms'    => Bundle_Product_Type::TYPE,
					),
				),
			)
		);

		if ( ! is_array( $kit_ids ) || empty( $kit_ids ) ) {
			return 0;
		}

		$count = 0;
		foreach ( $kit_ids as $kit_id ) {
			$kit_id = (int) $kit_id;
			if ( $kit_id < 1 ) {
				continue;
			}

			$type = (string) get_post_meta( $kit_id, Schema_V1::META_BUNDLE_TYPE, true );
			if ( '' === $type ) {
				$type = 'fixed';
			}

			$items = get_post_meta( $kit_id, Schema_V1::META_ITEMS, true );
			if ( ! is_array( $items ) ) {
				$items = array();
			}

			$display = get_post_meta( $kit_id, Schema_V1::META_DISPLAY, true );
			if ( ! is_array( $display ) ) {
				$display = array();
			}

			self::sync_links(
				$kit_id,
				array(
					'type'    => $type,
					'items'   => $items,
					'display' => $display,
				)
			);
			++$count;
		}

		return $count;
	}

	/**
	 * Kit IDs linked to a product page (legacy single + multi meta).
	 *
	 * @param int $product_id Product ID.
	 * @return int[]
	 */
	public static function get_linked_kit_ids( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id < 1 ) {
			return array();
		}

		$ids = get_post_meta( $product_id, self::META_LINKED_KITS, true );
		if ( ! is_array( $ids ) ) {
			$ids = array();
		}
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );

		$legacy = (int) get_post_meta( $product_id, self::META_LINKED_KIT, true );
		if ( $legacy > 0 && ! in_array( $legacy, $ids, true ) ) {
			$ids[] = $legacy;
		}

		return $ids;
	}

	/**
	 * Attach a kit to a product page without removing other kits.
	 *
	 * @param int $product_id Product page ID.
	 * @param int $kit_id     Kit ID.
	 * @return void
	 */
	private static function link_kit_to_product( $product_id, $kit_id ) {
		$product_id = (int) $product_id;
		$kit_id     = (int) $kit_id;
		if ( $product_id < 1 || $kit_id < 1 ) {
			return;
		}

		$ids = self::get_linked_kit_ids( $product_id );
		if ( ! in_array( $kit_id, $ids, true ) ) {
			$ids[] = $kit_id;
		}
		self::persist_linked_kits( $product_id, $ids );
	}

	/**
	 * Detach a kit from a product page.
	 *
	 * @param int $product_id Product page ID.
	 * @param int $kit_id     Kit ID.
	 * @return void
	 */
	private static function unlink_kit_from_product( $product_id, $kit_id ) {
		$product_id = (int) $product_id;
		$kit_id     = (int) $kit_id;
		if ( $product_id < 1 || $kit_id < 1 ) {
			return;
		}

		$ids = array_values(
			array_filter(
				self::get_linked_kit_ids( $product_id ),
				static function ( $id ) use ( $kit_id ) {
					return (int) $id !== $kit_id;
				}
			)
		);
		self::persist_linked_kits( $product_id, $ids );
	}

	/**
	 * Persist multi + legacy linked-kit meta for a product.
	 *
	 * @param int   $product_id Product ID.
	 * @param int[] $kit_ids    Kit IDs.
	 * @return void
	 */
	private static function persist_linked_kits( $product_id, array $kit_ids ) {
		$product_id = (int) $product_id;
		$kit_ids    = array_values( array_unique( array_filter( array_map( 'intval', $kit_ids ) ) ) );

		if ( empty( $kit_ids ) ) {
			delete_post_meta( $product_id, self::META_LINKED_KITS );
			delete_post_meta( $product_id, self::META_LINKED_KIT );
			return;
		}

		update_post_meta( $product_id, self::META_LINKED_KITS, $kit_ids );
		update_post_meta( $product_id, self::META_LINKED_KIT, (int) $kit_ids[0] );
	}

	/**
	 * Sort linked kits for storefront display.
	 *
	 * @param int[] $kit_ids Kit IDs.
	 * @return int[]
	 */
	private static function sort_kits_for_display( array $kit_ids ) {
		$ranked = array();
		foreach ( $kit_ids as $kit_id ) {
			$type = (string) get_post_meta( (int) $kit_id, Schema_V1::META_BUNDLE_TYPE, true );
			$rank = 'fixed' === $type ? 10 : 50;
			$rank = (int) apply_filters( 'offerkit_offer_display_rank', $rank, $type, (int) $kit_id );
			$ranked[] = array(
				'id'   => (int) $kit_id,
				'rank' => $rank,
			);
		}

		usort(
			$ranked,
			static function ( $a, $b ) {
				if ( $a['rank'] === $b['rank'] ) {
					return $a['id'] <=> $b['id'];
				}
				return $a['rank'] <=> $b['rank'];
			}
		);

		return array_values(
			array_map(
				static function ( $row ) {
					return (int) $row['id'];
				},
				$ranked
			)
		);
	}

	/**
	 * Resolve a product ID to the ID used for the storefront product page.
	 *
	 * Variations are mapped to their parent so links land on the shoppable page.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return int
	 */
	private static function storefront_product_id( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id < 1 || ! function_exists( 'wc_get_product' ) ) {
			return $product_id;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return $product_id;
		}

		if ( method_exists( $product, 'is_type' ) && $product->is_type( 'variation' ) ) {
			$parent = (int) $product->get_parent_id();
			return $parent > 0 ? $parent : $product_id;
		}

		return $product_id;
	}

	/**
	 * Best storefront URL for viewing an offer (host / first item, not the kit).
	 *
	 * @param int                  $kit_id Kit product ID.
	 * @param array<string, mixed> $config Kit config.
	 * @param string               $post_status Kit post status.
	 * @return string
	 */
	public static function view_url( $kit_id, array $config, $post_status = 'publish' ) {
		$targets    = self::targets_for_config( $config );
		$candidates = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', array_merge( $targets, array( $kit_id ) ) )
				)
			)
		);

		if ( 'publish' === $post_status && function_exists( 'get_permalink' ) ) {
			foreach ( $candidates as $view_id ) {
				$url = (string) get_permalink( $view_id );
				if ( '' !== $url ) {
					return $url;
				}
			}
		}

		if ( function_exists( 'get_preview_post_link' ) ) {
			foreach ( $candidates as $view_id ) {
				$url = (string) get_preview_post_link( $view_id );
				if ( '' !== $url ) {
					return $url;
				}
			}
		}

		return '';
	}

	/**
	 * Hide the kit product from the shop catalog (still used for cart).
	 *
	 * @param int $kit_id Kit product ID.
	 * @return void
	 */
	public static function hide_kit_from_catalog( $kit_id ) {
		$kit_id = (int) $kit_id;
		if ( $kit_id < 1 || ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		$product = wc_get_product( $kit_id );
		if ( ! $product || ! method_exists( $product, 'set_catalog_visibility' ) ) {
			return;
		}

		$product->set_catalog_visibility( 'hidden' );
		if ( method_exists( $product, 'set_featured' ) ) {
			$product->set_featured( false );
		}
		$product->save();
	}

	/**
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	private static function is_kit_product( $product_id ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}
		$product = wc_get_product( (int) $product_id );
		return $product && Bundle_Product_Type::TYPE === $product->get_type();
	}

	/**
	 * Whether a kit is published, enabled, and allowed to show (filters may hide by schedule).
	 *
	 * @param int $kit_id Kit product ID.
	 * @return bool
	 */
	public static function is_live( $kit_id ) {
		$kit_id = (int) $kit_id;
		if ( $kit_id < 1 ) {
			return false;
		}
		$status = get_post_status( $kit_id );
		if ( 'publish' !== $status ) {
			return false;
		}
		$enabled = get_post_meta( $kit_id, Schema_V1::META_ENABLED, true );
		$ok      = '' === $enabled || 'yes' === $enabled || true === $enabled || 1 === $enabled || '1' === $enabled;
		if ( ! $ok ) {
			return false;
		}

		$type = (string) get_post_meta( $kit_id, Schema_V1::META_BUNDLE_TYPE, true );
		$type_is_registered = '' === $type || 'fixed' === $type;
		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filter whether an offer type implementation is currently registered.
			 *
			 * Extensions should return true only after registering the implementation
			 * that owns the supplied type ID.
			 *
			 * @param bool   $type_is_registered Whether the implementation is available.
			 * @param string $type               Stored offer type ID.
			 */
			$type_is_registered = (bool) apply_filters(
				'offerkit_offer_type_is_registered',
				$type_is_registered,
				$type
			);
		}
		if ( ! $type_is_registered ) {
			return false;
		}

		/**
		 * Filter whether a live kit may appear on the storefront (e.g. Pro schedule).
		 *
		 * @param bool $ok     Whether the kit may show.
		 * @param int  $kit_id Kit product ID.
		 */
		return (bool) apply_filters( 'offerkit_kit_is_live', true, $kit_id );
	}

	/**
	 * @param int $kit_id Kit product ID.
	 * @return bool
	 */
	private static function kit_is_live( $kit_id ) {
		return self::is_live( $kit_id );
	}
}
