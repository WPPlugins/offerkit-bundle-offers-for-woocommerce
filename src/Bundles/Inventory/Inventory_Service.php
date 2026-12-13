<?php
/**
 * Bundle inventory validation and availability.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Inventory;

use OfferKit\Bundles\Domain\Bundle_Context;
use OfferKit\Bundles\Domain\Validation_Result;
use OfferKit\Bundles\Schema\Schema_V1;

defined( 'ABSPATH' ) || exit;

/**
 * Validates purchaseability from component (and optional bundle-level) stock.
 */
final class Inventory_Service {

	/**
	 * Stock lookup.
	 *
	 * @var Stock_Lookup_Interface
	 */
	private $stock;

	/**
	 * Constructor.
	 *
	 * @param Stock_Lookup_Interface $stock Stock lookup.
	 */
	public function __construct( Stock_Lookup_Interface $stock ) {
		$this->stock = $stock;
	}

	/**
	 * Validate whether the requested bundle quantity can be purchased.
	 *
	 * @param Bundle_Context $context    Bundle context.
	 * @param int            $bundle_qty Requested bundle quantity (default 1).
	 * @return Validation_Result
	 */
	public function validate( Bundle_Context $context, $bundle_qty = 1 ) {
		$bundle_qty = max( 1, (int) $bundle_qty );
		$errors     = array();
		$components = $this->resolve_relevant_components( $context );
		$inventory  = $this->resolve_inventory_config( $context );

		foreach ( $components as $component ) {
			$product_id   = $component['product_id'];
			$variation_id = $component['variation_id'];
			$item_id      = $component['id'];
			$needed       = $component['quantity'] * $bundle_qty;
			$prefix       = 'inventory.' . $item_id;

			if ( $product_id < 1 || ! $this->stock->product_exists( $product_id, $variation_id ) ) {
				$errors[ $prefix . '.product' ] = sprintf(
					'Bundle component "%s" product is missing or deleted.',
					$item_id
				);
				continue;
			}

			if ( ! $inventory['trackComponents'] ) {
				continue;
			}

			$status             = $this->stock->get_stock_status( $product_id, $variation_id );
			$backorders_allowed = $this->stock->backorders_allowed( $product_id, $variation_id );
			if ( ! $backorders_allowed
				&& ( in_array( $status, array( 'outofstock', 'onbackorder' ), true )
					|| ! $this->stock->is_in_stock( $product_id, $variation_id )
				)
			) {
				$product = function_exists( 'wc_get_product' ) ? wc_get_product( $variation_id ? $variation_id : $product_id ) : null;
				$name    = $product && method_exists( $product, 'get_name' ) ? wp_strip_all_tags( $product->get_name() ) : 'A product in this bundle';
				$errors[ $prefix . '.stock' ] = sprintf(
					'onbackorder' === $status
						? '%s is on backorder.'
						: '%s is out of stock.',
					$name
				);
				continue;
			}

			if ( $backorders_allowed ) {
				continue;
			}

			$stock_qty = $this->stock->get_stock_quantity( $product_id, $variation_id );
			if ( null !== $stock_qty && $needed > $stock_qty ) {
				$errors[ $prefix . '.stock' ] = sprintf(
					'Insufficient stock for component "%s" (need %d, have %d).',
					$item_id,
					$needed,
					$stock_qty
				);
			}
		}

		if ( $inventory['manageBundleStock'] ) {
			$bundle_stock = $this->resolve_bundle_stock_quantity( $context, $inventory );
			if ( null !== $bundle_stock && $bundle_qty > $bundle_stock ) {
				$errors['inventory.bundle'] = sprintf(
					'Insufficient bundle-level stock (need %d, have %d).',
					$bundle_qty,
					$bundle_stock
				);
			}
		}

		if ( ! empty( $errors ) ) {
			return Validation_Result::failure( $errors );
		}

		return Validation_Result::success();
	}

	/**
	 * Maximum purchasable bundle quantity from limiting stock constraints.
	 *
	 * @param Bundle_Context $context Bundle context.
	 * @return int|null Null when unlimited.
	 */
	public function get_max_purchasable_quantity( Bundle_Context $context ) {
		return $this->get_availability( $context )->get_max_quantity();
	}

	/**
	 * Structured availability for the current selection/configuration.
	 *
	 * @param Bundle_Context $context Bundle context.
	 * @return Availability_Result
	 */
	public function get_availability( Bundle_Context $context ) {
		$components_out = array();
		$max            = null;
		$limiting_id    = null;
		$inventory      = $this->resolve_inventory_config( $context );
		$components     = $this->resolve_relevant_components( $context );

		foreach ( $components as $component ) {
			$product_id   = $component['product_id'];
			$variation_id = $component['variation_id'];
			$item_id      = $component['id'];
			$per_bundle   = max( 1, $component['quantity'] );
			$row_max      = null;
			$unlimited    = true;

			if ( $product_id < 1 || ! $this->stock->product_exists( $product_id, $variation_id ) ) {
				$row_max   = 0;
				$unlimited = false;
			} elseif ( $inventory['trackComponents'] ) {
				$status             = $this->stock->get_stock_status( $product_id, $variation_id );
				$backorders_allowed = $this->stock->backorders_allowed( $product_id, $variation_id );
				if ( $backorders_allowed ) {
					$row_max   = null;
					$unlimited = true;
				} elseif ( in_array( $status, array( 'outofstock', 'onbackorder' ), true )
					|| ! $this->stock->is_in_stock( $product_id, $variation_id )
				) {
					$row_max   = 0;
					$unlimited = false;
				} else {
					$stock_qty = $this->stock->get_stock_quantity( $product_id, $variation_id );
					if ( null === $stock_qty ) {
						$row_max   = null;
						$unlimited = true;
					} else {
						$row_max   = (int) floor( $stock_qty / $per_bundle );
						$unlimited = false;
					}
				}
			}

			$components_out[] = array(
				'id'           => $item_id,
				'product_id'   => $product_id,
				'variation_id' => $variation_id,
				'quantity'     => $per_bundle,
				'required'     => $component['required'],
				'max_bundles'  => $row_max,
			);

			if ( ! $unlimited ) {
				if ( null === $max || $row_max < $max ) {
					$max         = $row_max;
					$limiting_id = $item_id;
				}
			}
		}

		if ( $inventory['manageBundleStock'] ) {
			$bundle_stock = $this->resolve_bundle_stock_quantity( $context, $inventory );
			if ( null !== $bundle_stock ) {
				if ( null === $max || $bundle_stock < $max ) {
					$max         = max( 0, (int) $bundle_stock );
					$limiting_id = 'bundle';
				}
			}
		}

		return new Availability_Result( $max, $limiting_id, $components_out );
	}

	/**
	 * Components that affect availability for this purchase.
	 *
	 * Required items always apply. Optional items apply only when selected.
	 *
	 * @param Bundle_Context $context Context.
	 * @return array<int, array{id:string,product_id:int,variation_id:int,quantity:int,required:bool}>
	 */
	private function resolve_relevant_components( Bundle_Context $context ) {
		$config       = $context->get_configuration();
		$config_items = ( isset( $config['items'] ) && is_array( $config['items'] ) ) ? $config['items'] : array();
		$selected     = $context->get_selected_items();
		$quantities   = $context->get_quantities();

		$selected_by_id = array();
		foreach ( $selected as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = isset( $row['id'] ) ? (string) $row['id'] : '';
			if ( '' !== $id ) {
				$selected_by_id[ $id ] = $row;
			}
		}

		$has_selection = ! empty( $selected_by_id );
		$out           = array();
		$index         = 0;

		foreach ( $config_items as $item ) {
			if ( ! is_array( $item ) ) {
				++$index;
				continue;
			}

			$id       = isset( $item['id'] ) ? (string) $item['id'] : ( 'item_' . $index );
			$required = ! array_key_exists( 'required', $item ) || (bool) $item['required'];

			if ( ! $required && ! $has_selection ) {
				++$index;
				continue;
			}

			if ( ! $required && ! isset( $selected_by_id[ $id ] ) ) {
				++$index;
				continue;
			}

			$selected_row = isset( $selected_by_id[ $id ] ) ? $selected_by_id[ $id ] : array();
			$product_id   = (int) ( isset( $selected_row['productId'] ) ? $selected_row['productId'] : ( isset( $item['productId'] ) ? $item['productId'] : 0 ) );
			$variation_id = (int) ( isset( $selected_row['variationId'] ) ? $selected_row['variationId'] : ( isset( $item['variationId'] ) ? $item['variationId'] : 0 ) );
			$qty          = $this->resolve_component_quantity( $item, $selected_row, $id, $product_id, $quantities );

			$out[] = array(
				'id'           => $id,
				'product_id'   => $product_id,
				'variation_id' => $variation_id,
				'quantity'     => max( 1, $qty ),
				'required'     => $required,
			);

			++$index;
		}

		return $out;
	}

	/**
	 * Resolve per-bundle component quantity.
	 *
	 * @param array                  $item         Config item.
	 * @param array                  $selected_row Selected row.
	 * @param string                 $item_id      Item id.
	 * @param int                    $product_id   Product id.
	 * @param array<int|string, int> $quantities   Context quantities map.
	 * @return int
	 */
	private function resolve_component_quantity( array $item, array $selected_row, $item_id, $product_id, array $quantities ) {
		if ( isset( $selected_row['quantity'] ) && is_numeric( $selected_row['quantity'] ) ) {
			return max( 1, (int) $selected_row['quantity'] );
		}

		if ( isset( $quantities[ $item_id ] ) && is_numeric( $quantities[ $item_id ] ) ) {
			return max( 1, (int) $quantities[ $item_id ] );
		}

		if ( isset( $quantities[ $product_id ] ) && is_numeric( $quantities[ $product_id ] ) ) {
			return max( 1, (int) $quantities[ $product_id ] );
		}

		if ( isset( $item['quantity'] ) && is_numeric( $item['quantity'] ) ) {
			return max( 1, (int) $item['quantity'] );
		}

		if ( isset( $item['defaultQuantity'] ) && is_numeric( $item['defaultQuantity'] ) ) {
			return max( 1, (int) $item['defaultQuantity'] );
		}

		return 1;
	}

	/**
	 * Normalise inventory config keys (schema + aliases).
	 *
	 * @param Bundle_Context $context Context.
	 * @return array{trackComponents:bool,manageBundleStock:bool,stockQuantity:int|null}
	 */
	private function resolve_inventory_config( Bundle_Context $context ) {
		$config = $context->get_configuration();
		$raw    = ( isset( $config['inventory'] ) && is_array( $config['inventory'] ) )
			? $config['inventory']
			: Schema_V1::default_inventory();

		$defaults = Schema_V1::default_inventory();

		$track = array_key_exists( 'trackComponents', $raw )
			? (bool) $raw['trackComponents']
			: (bool) $defaults['trackComponents'];

		$manage = ! empty( $raw['manageBundleStock'] ) || ! empty( $raw['manageStock'] );

		$stock_qty = null;
		if ( array_key_exists( 'stockQuantity', $raw ) && null !== $raw['stockQuantity'] && '' !== $raw['stockQuantity'] ) {
			$stock_qty = (int) $raw['stockQuantity'];
		}

		return array(
			'trackComponents'   => $track,
			'manageBundleStock' => $manage,
			'stockQuantity'     => $stock_qty,
		);
	}

	/**
	 * Bundle-level stock from config stockQuantity or parent product stock.
	 *
	 * @param Bundle_Context                                                            $context   Context.
	 * @param array{trackComponents:bool,manageBundleStock:bool,stockQuantity:int|null} $inventory Inventory.
	 * @return int|null
	 */
	private function resolve_bundle_stock_quantity( Bundle_Context $context, array $inventory ) {
		if ( null !== $inventory['stockQuantity'] ) {
			return max( 0, (int) $inventory['stockQuantity'] );
		}

		$bundle_id = $context->get_product_id();
		if ( $bundle_id < 1 ) {
			return null;
		}

		return $this->stock->get_stock_quantity( $bundle_id, 0 );
	}
}
