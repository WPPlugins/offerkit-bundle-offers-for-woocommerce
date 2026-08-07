<?php
/**
 * Domain service for parent–child cart line construction and validation.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Cart;

use OfferKit\Bundles\Domain\Bundle_Context;
use OfferKit\Bundles\Domain\Price_Result;
use OfferKit\Bundles\Domain\Validation_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and validates OfferKit cart line descriptors.
 *
 * Pricing / stock model (documented choice):
 * - Children carry allocated line totals in meta after server-side discounting.
 * - hide_children (default): parent carries the visible bundle price; children
 *   are $0 in WC totals so the cart does not double-charge.
 * - show_children: parent is a $0 shell; children carry WC prices.
 * - WooCommerce stock reductions occur on child product lines.
 * - Cart display defaults to hide_children (parent visible); overridable via
 *   configuration display.hideChildrenInCart / display_mode meta.
 *
 * Never trusts browser totals. No Freemius.
 */
final class Cart_Service {

	/**
	 * Build parent + child cart line descriptors from a priced context.
	 *
	 * Each descriptor:
	 * - role: parent|child
	 * - product_id, variation_id, quantity
	 * - priced: authoritative line total (decimal string)
	 * - unit_price: priced / quantity (for WC set_price)
	 * - meta: Cart_Item_Meta key map
	 * - component_id: string (children)
	 * - instance_id: shared id
	 *
	 * @param Bundle_Context $context Bundle context.
	 * @param Price_Result   $price   Server price result.
	 * @param string|null    $instance_id Optional instance id (generated when null).
	 * @return array<int, array>
	 */
	public function build_cart_lines( Bundle_Context $context, Price_Result $price, $instance_id = null ) {
		$instance_id = is_string( $instance_id ) && '' !== $instance_id
			? $instance_id
			: $this->generate_instance_id();

		$display_mode = $this->resolve_display_mode( $context );
		$parent_id    = (int) $context->get_product_id();
		$bundle_qty   = $this->resolve_bundle_quantity( $context );
		$components   = $this->resolve_components( $context );
		// Hash the normalized selection, not the raw payload, so cart checks stay in sync.
		$hash          = Configuration_Hash::compute(
			new Bundle_Context(
				$parent_id,
				$context->get_configuration(),
				$this->selected_from_components( $components ),
				array( 'bundle' => $bundle_qty )
			)
		);
		$line_amounts  = $price->get_line_amounts();
		$discount_map  = $this->allocate_discount_per_line( $price, $components );
		$bundle_total  = $this->non_negative_decimal( $price->get_total() );
		$hide_kids     = Cart_Item_Meta::DISPLAY_MODE_HIDE_CHILDREN === $display_mode;
		$parent_priced = $hide_kids ? $bundle_total : '0.00';
		$parent_unit   = $hide_kids
			? $this->unit_price_from_line( $bundle_total, $bundle_qty )
			: '0.00';

		$lines   = array();
		$lines[] = array(
			'role'         => 'parent',
			'product_id'   => $parent_id,
			'variation_id' => 0,
			'quantity'     => $bundle_qty,
			'priced'       => $parent_priced,
			'unit_price'   => $parent_unit,
			'component_id' => '',
			'instance_id'  => $instance_id,
			'meta'         => array(
				Cart_Item_Meta::ROLE               => 'parent',
				Cart_Item_Meta::INSTANCE_ID        => $instance_id,
				Cart_Item_Meta::PARENT_KEY         => '',
				Cart_Item_Meta::PARENT_PRODUCT_ID  => $parent_id,
				Cart_Item_Meta::COMPONENT_ID       => '',
				Cart_Item_Meta::CONFIGURATION_HASH => $hash,
				Cart_Item_Meta::ORIGINAL_PRICE     => $bundle_total,
				Cart_Item_Meta::DISCOUNT_AMOUNT    => $this->non_negative_decimal( $price->get_discount_total() ),
				Cart_Item_Meta::DISPLAY_MODE       => $display_mode,
				Cart_Item_Meta::BUNDLE_CONTENTS    => $this->snapshot_contents( $components, $bundle_qty ),
			),
		);

		foreach ( $components as $component ) {
			$component_id = $component['id'];
			$line_total   = $this->resolve_line_total( $line_amounts, $component_id );
			$line_total   = $this->non_negative_decimal( $line_total );
			$qty          = max( 1, (int) $component['quantity'] ) * $bundle_qty;
			$unit_price   = $this->unit_price_from_line( $line_total, $qty );
			$discount     = isset( $discount_map[ $component_id ] )
				? $this->non_negative_decimal( $discount_map[ $component_id ] )
				: '0.00';

			$lines[] = array(
				'role'         => 'child',
				'product_id'   => (int) $component['product_id'],
				'variation_id' => (int) $component['variation_id'],
				'quantity'     => $qty,
				'priced'       => $line_total,
				'unit_price'   => $unit_price,
				'component_id' => $component_id,
				'instance_id'  => $instance_id,
				'meta'         => array(
					Cart_Item_Meta::ROLE               => 'child',
					Cart_Item_Meta::INSTANCE_ID        => $instance_id,
					Cart_Item_Meta::PARENT_KEY         => '', // Filled after the parent cart key exists.
					Cart_Item_Meta::PARENT_PRODUCT_ID  => $parent_id,
					Cart_Item_Meta::COMPONENT_ID       => $component_id,
					Cart_Item_Meta::CONFIGURATION_HASH => $hash,
					Cart_Item_Meta::ORIGINAL_PRICE     => $line_total,
					Cart_Item_Meta::DISCOUNT_AMOUNT    => $discount,
					Cart_Item_Meta::DISPLAY_MODE       => $display_mode,
				),
			);
		}

		/**
		 * Filters parent/child cart line descriptors before they are added to the cart.
		 *
		 * @param array          $lines   Line descriptors.
		 * @param Bundle_Context $context Bundle context.
		 * @param Price_Result   $price   Server price result.
		 */
		if ( function_exists( 'apply_filters' ) ) {
			return apply_filters( 'offerkit_cart_lines', $lines, $context, $price );
		}

		return $lines;
	}

	/**
	 * Validate cart state for OfferKit instances.
	 *
	 * Checks: orphaned children, missing required children, hash mismatch,
	 * quantity over configured maximums.
	 *
	 * @param array $cart_items     Cart-like items (key, product_id, quantity, meta…).
	 * @param array $configurations Optional map parent_product_id => configuration.
	 * @return Validation_Result
	 */
	public function validate_cart_state( array $cart_items, array $configurations = array() ) {
		$errors  = array();
		$indexed = $this->index_cart_items( $cart_items );
		$groups  = $this->group_by_instance( $indexed );

		foreach ( $groups as $instance_id => $group ) {
			$parent   = $group['parent'];
			$children = $group['children'];

			if ( null === $parent ) {
				foreach ( $children as $child_key => $child ) {
					$errors[ 'orphan.' . $instance_id . '.' . $child_key ] = sprintf(
						'Bundle child "%s" is missing its parent instance.',
						(string) Cart_Item_Meta::get( $child, Cart_Item_Meta::COMPONENT_ID, $child_key )
					);
				}
				continue;
			}

			$parent_hash = (string) Cart_Item_Meta::get( $parent, Cart_Item_Meta::CONFIGURATION_HASH, '' );
			$parent_pid  = (int) Cart_Item_Meta::get(
				$parent,
				Cart_Item_Meta::PARENT_PRODUCT_ID,
				isset( $parent['product_id'] ) ? $parent['product_id'] : 0
			);

			$config = isset( $configurations[ $parent_pid ] ) && is_array( $configurations[ $parent_pid ] )
				? $configurations[ $parent_pid ]
				: null;

			if ( null !== $config ) {
				$bundle_qty = isset( $parent['quantity'] ) ? max( 1, (int) $parent['quantity'] ) : 1;
				$selected   = $this->selected_from_children_for_hash( $children, $config, $bundle_qty );
				$context    = new Bundle_Context(
					$parent_pid,
					$config,
					$selected,
					array( 'bundle' => $bundle_qty )
				);
				$expected   = Configuration_Hash::compute( $context );
				if ( '' === $parent_hash || ! hash_equals( $expected, $parent_hash ) ) {
					$errors[ 'hash.' . $instance_id ] = __(
						'This bundle in your cart is out of date. Please remove it and add it again.',
						'offerkit-bundle-offers-for-woocommerce'
					);
				}
			}

			$child_by_component = array();
			foreach ( $children as $child_key => $child ) {
				$child_hash = (string) Cart_Item_Meta::get( $child, Cart_Item_Meta::CONFIGURATION_HASH, '' );
				if ( '' !== $parent_hash && '' !== $child_hash && ! hash_equals( $parent_hash, $child_hash ) ) {
					$errors[ 'hash.child.' . $instance_id . '.' . $child_key ] = 'Child configuration hash does not match parent.';
				}

				$component_id = (string) Cart_Item_Meta::get( $child, Cart_Item_Meta::COMPONENT_ID, '' );
				if ( '' !== $component_id ) {
					$child_by_component[ $component_id ] = $child;
				}

				$parent_key_meta = (string) Cart_Item_Meta::get( $child, Cart_Item_Meta::PARENT_KEY, '' );
				$parent_key      = isset( $parent['key'] ) ? (string) $parent['key'] : '';
				if ( '' !== $parent_key_meta && '' !== $parent_key && $parent_key_meta !== $parent_key ) {
					$errors[ 'parent_key.' . $instance_id . '.' . $child_key ] = 'Child parent key does not match parent cart key.';
				}
			}

			if ( null === $config ) {
				continue;
			}

			$config_items = ( isset( $config['items'] ) && is_array( $config['items'] ) ) ? $config['items'] : array();
			$config_type  = isset( $config['type'] ) ? (string) $config['type'] : '';
			if ( '' === $config_type && $parent_pid > 0 && function_exists( 'get_post_meta' ) ) {
				$config_type = (string) get_post_meta( $parent_pid, \OfferKit\Bundles\Schema\Schema_V1::META_BUNDLE_TYPE, true );
			}
			foreach ( $config_items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}

				$item_id = isset( $item['id'] ) ? (string) $item['id'] : '';
				if ( '' === $item_id ) {
					continue;
				}

				$required  = ! empty( $item['required'] );
				$has_child = isset( $child_by_component[ $item_id ] );

				if ( $required && ! $has_child ) {
					$errors[ 'missing.' . $instance_id . '.' . $item_id ] = sprintf(
						'Required bundle component "%s" is missing from the cart.',
						$item_id
					);
					continue;
				}

				if ( ! $has_child ) {
					continue;
				}

				$child      = $child_by_component[ $item_id ];
				$child_qty  = isset( $child['quantity'] ) ? (int) $child['quantity'] : 0;
				$max        = isset( $item['maximumQuantity'] ) ? (int) $item['maximumQuantity'] : 0;
				$bundle_qty = isset( $parent['quantity'] ) ? max( 1, (int) $parent['quantity'] ) : 1;

				$enforce_max = true;
				if ( function_exists( 'apply_filters' ) ) {
					$enforce_max = (bool) apply_filters(
						'offerkit_enforce_component_max_quantity',
						true,
						$config_type,
						$config,
						$item
					);
				}
				if ( $enforce_max && $max > 0 ) {
					$allowed = $max * $bundle_qty;
					if ( $child_qty > $allowed ) {
						$errors[ 'qty.' . $instance_id . '.' . $item_id ] = sprintf(
							'Component "%s" quantity %d exceeds maximum %d.',
							$item_id,
							$child_qty,
							$allowed
						);
					}
				}

				$priced = Cart_Item_Meta::get( $child, Cart_Item_Meta::ORIGINAL_PRICE, null );
				if ( null !== $priced && is_numeric( $priced ) && (float) $priced < 0 ) {
					$errors[ 'price.' . $instance_id . '.' . $item_id ] = sprintf(
						'Component "%s" has a negative allocated price.',
						$item_id
					);
				}
			}
		}

		if ( ! empty( $errors ) ) {
			return Validation_Result::failure( $errors );
		}

		return Validation_Result::success();
	}

	/**
	 * Generate a unique instance id.
	 *
	 * @return string
	 */
	public function generate_instance_id() {
		try {
			return bin2hex( random_bytes( 16 ) );
		} catch ( \Exception $e ) {
			return uniqid( 'bp_', true );
		}
	}

	/**
	 * Apply parent cart key onto child line metas (after WC add).
	 *
	 * @param array  $lines      Line descriptors from build_cart_lines.
	 * @param string $parent_key Parent cart key.
	 * @return array
	 */
	public function with_parent_key( array $lines, $parent_key ) {
		$parent_key = (string) $parent_key;
		foreach ( $lines as $i => $line ) {
			if ( ! isset( $line['role'] ) || 'child' !== $line['role'] ) {
				continue;
			}
			if ( ! isset( $lines[ $i ]['meta'] ) || ! is_array( $lines[ $i ]['meta'] ) ) {
				$lines[ $i ]['meta'] = array();
			}
			$lines[ $i ]['meta'][ Cart_Item_Meta::PARENT_KEY ] = $parent_key;
		}

		return $lines;
	}

	/**
	 * Resolve display mode from configuration.
	 *
	 * Default: hide_children (documented UX choice).
	 *
	 * @param Bundle_Context $context Context.
	 * @return string
	 */
	private function resolve_display_mode( Bundle_Context $context ) {
		$config  = $context->get_configuration();
		$display = ( isset( $config['display'] ) && is_array( $config['display'] ) ) ? $config['display'] : array();

		if ( isset( $display['cartDisplayMode'] ) ) {
			$mode = (string) $display['cartDisplayMode'];
			if ( Cart_Item_Meta::DISPLAY_MODE_SHOW_CHILDREN === $mode ) {
				return Cart_Item_Meta::DISPLAY_MODE_SHOW_CHILDREN;
			}
			return Cart_Item_Meta::DISPLAY_MODE_HIDE_CHILDREN;
		}

		if ( array_key_exists( 'hideChildrenInCart', $display ) ) {
			return empty( $display['hideChildrenInCart'] )
				? Cart_Item_Meta::DISPLAY_MODE_SHOW_CHILDREN
				: Cart_Item_Meta::DISPLAY_MODE_HIDE_CHILDREN;
		}

		return Cart_Item_Meta::DISPLAY_MODE_HIDE_CHILDREN;
	}

	/**
	 * @param Bundle_Context $context Context.
	 * @return int
	 */
	private function resolve_bundle_quantity( Bundle_Context $context ) {
		$quantities = $context->get_quantities();
		if ( isset( $quantities['bundle'] ) && is_numeric( $quantities['bundle'] ) ) {
			return max( 1, (int) $quantities['bundle'] );
		}

		return 1;
	}

	/**
	 * Resolve component rows for cart lines.
	 *
	 * @param Bundle_Context $context Context.
	 * @return array<int, array{id:string,product_id:int,variation_id:int,quantity:int,required:bool,max:int}>
	 */
	/**
	 * Capture name, SKU and quantity of every component as a JSON snapshot.
	 *
	 * This is what makes an order self-contained for fulfilment: the packer
	 * reads the bundle line and knows exactly what to pick, without opening the
	 * offer, and the record stays accurate even if the offer is later edited or
	 * a component product is renamed or deleted.
	 *
	 * @param array<int, array<string, mixed>> $components Resolved components.
	 * @param int                              $bundle_qty Bundle quantity.
	 * @return string JSON array, or '' when there is nothing to record.
	 */
	private function snapshot_contents( array $components, $bundle_qty ) {
		$bundle_qty = max( 1, (int) $bundle_qty );
		$rows       = array();

		foreach ( $components as $component ) {
			if ( ! is_array( $component ) ) {
				continue;
			}

			$product_id   = isset( $component['product_id'] ) ? (int) $component['product_id'] : 0;
			$variation_id = isset( $component['variation_id'] ) ? (int) $component['variation_id'] : 0;
			$per_bundle   = isset( $component['quantity'] ) ? max( 1, (int) $component['quantity'] ) : 1;

			$name = '';
			$sku  = '';
			if ( function_exists( 'wc_get_product' ) ) {
				$lookup  = $variation_id > 0 ? $variation_id : $product_id;
				$product = $lookup > 0 ? wc_get_product( $lookup ) : null;
				if ( $product && is_object( $product ) ) {
					if ( method_exists( $product, 'get_name' ) ) {
						$name = (string) $product->get_name();
					}
					if ( method_exists( $product, 'get_sku' ) ) {
						$sku = (string) $product->get_sku();
					}
				}
			}

			$rows[] = array(
				'product_id'   => $product_id,
				'variation_id' => $variation_id,
				'name'         => $name,
				'sku'          => $sku,
				'quantity'     => $per_bundle * $bundle_qty,
				'per_bundle'   => $per_bundle,
			);
		}

		if ( empty( $rows ) ) {
			return '';
		}

		$encoded = wp_json_encode( $rows );

		return is_string( $encoded ) ? $encoded : '';
	}

	private function resolve_components( Bundle_Context $context ) {
		$config       = $context->get_configuration();
		$config_items = ( isset( $config['items'] ) && is_array( $config['items'] ) ) ? $config['items'] : array();
		$config_by_id = array();
		foreach ( $config_items as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['id'] ) ) {
				continue;
			}
			$config_by_id[ (string) $row['id'] ] = $row;
		}

		$sources = ! empty( $context->get_selected_items() )
			? $context->get_selected_items()
			: $config_items;

		$quantities = $context->get_quantities();
		$out        = array();
		$index      = 0;

		foreach ( $sources as $key => $item ) {
			if ( ! is_array( $item ) ) {
				++$index;
				continue;
			}

			$id   = isset( $item['id'] ) ? (string) $item['id'] : ( is_string( $key ) ? $key : (string) $index );
			$meta = isset( $config_by_id[ $id ] ) ? $config_by_id[ $id ] : $item;

			$product_id   = (int) ( isset( $item['productId'] ) ? $item['productId'] : ( isset( $item['product_id'] ) ? $item['product_id'] : ( isset( $meta['productId'] ) ? $meta['productId'] : 0 ) ) );
			$variation_id = (int) ( isset( $item['variationId'] ) ? $item['variationId'] : ( isset( $item['variation_id'] ) ? $item['variation_id'] : ( isset( $meta['variationId'] ) ? $meta['variationId'] : 0 ) ) );

			$qty = 1;
			if ( isset( $quantities[ $id ] ) && is_numeric( $quantities[ $id ] ) ) {
				$qty = max( 1, (int) $quantities[ $id ] );
			} elseif ( isset( $item['quantity'] ) && is_numeric( $item['quantity'] ) ) {
				$qty = max( 1, (int) $item['quantity'] );
			} elseif ( isset( $meta['defaultQuantity'] ) && is_numeric( $meta['defaultQuantity'] ) ) {
				$qty = max( 1, (int) $meta['defaultQuantity'] );
			} elseif ( isset( $meta['quantity'] ) && is_numeric( $meta['quantity'] ) ) {
				$qty = max( 1, (int) $meta['quantity'] );
			}

			$out[] = array(
				'id'           => $id,
				'product_id'   => $product_id,
				'variation_id' => $variation_id,
				'quantity'     => $qty,
				'required'     => ! empty( $meta['required'] ),
				'max'          => isset( $meta['maximumQuantity'] ) ? (int) $meta['maximumQuantity'] : 0,
			);
			++$index;
		}

		return $out;
	}

	/**
	 * @param array  $line_amounts Line amounts from Price_Result.
	 * @param string $component_id Component id.
	 * @return string
	 */
	private function resolve_line_total( array $line_amounts, $component_id ) {
		if ( isset( $line_amounts[ $component_id ] ) ) {
			return (string) $line_amounts[ $component_id ];
		}

		return '0.00';
	}

	/**
	 * Proportionally allocate discount_total across lines for meta display.
	 *
	 * @param Price_Result $price      Price result.
	 * @param array        $components Components.
	 * @return array<string, string>
	 */
	private function allocate_discount_per_line( Price_Result $price, array $components ) {
		$discount_total = (float) $price->get_discount_total();
		$line_amounts   = $price->get_line_amounts();
		$map            = array();

		if ( $discount_total <= 0 || empty( $components ) ) {
			foreach ( $components as $component ) {
				$map[ $component['id'] ] = '0.00';
			}
			return $map;
		}

		$bases = array();
		$sum   = 0.0;
		foreach ( $components as $component ) {
			$id           = $component['id'];
			$base         = isset( $line_amounts[ $id ] ) ? (float) $line_amounts[ $id ] : 0.0;
			$bases[ $id ] = max( 0.0, $base );
			$sum         += $bases[ $id ];
		}

		$allocated = 0.0;
		$ids       = array_keys( $bases );
		$last      = end( $ids );
		foreach ( $bases as $id => $base ) {
			if ( $id === $last ) {
				$share = max( 0.0, $discount_total - $allocated );
			} elseif ( $sum > 0 ) {
				$share      = round( $discount_total * ( $base / $sum ), $this->price_decimals() );
				$allocated += $share;
			} else {
				$share = 0.0;
			}
			$map[ $id ] = $this->non_negative_decimal( $share );
		}

		return $map;
	}

	/**
	 * @param string $line_total Line total.
	 * @param int    $qty        Quantity.
	 * @return string
	 */
	private function unit_price_from_line( $line_total, $qty ) {
		$qty = max( 1, (int) $qty );
		$raw = (float) $line_total / $qty;
		return $this->non_negative_decimal( $raw );
	}

	/**
	 * Store currency decimal places.
	 *
	 * Resolved per call rather than cached: the container can build this service
	 * before WooCommerce has declared its helpers, and multi-currency switchers
	 * can change the scale mid-request.
	 *
	 * @return int
	 */
	private function price_decimals() {
		if ( function_exists( 'wc_get_price_decimals' ) ) {
			return max( 0, (int) wc_get_price_decimals() );
		}

		return 2;
	}

	/**
	 * Clamp to non-negative and format at the store's currency scale.
	 *
	 * This used to hardcode two decimals, which silently truncated the pricing
	 * engine's correctly-scaled result for three-decimal currencies (BHD, KWD,
	 * OMR, TND, JOD) — the charged total then drifted from the displayed total
	 * on every bundle.
	 *
	 * @param mixed $amount Amount.
	 * @return string
	 */
	private function non_negative_decimal( $amount ) {
		$value = is_numeric( $amount ) ? (float) $amount : 0.0;
		if ( $value < 0 ) {
			$value = 0.0;
		}

		return number_format( $value, $this->price_decimals(), '.', '' );
	}

	/**
	 * @param array $cart_items Cart items.
	 * @return array<string, array>
	 */
	private function index_cart_items( array $cart_items ) {
		$indexed = array();
		foreach ( $cart_items as $key => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$cart_key             = isset( $item['key'] ) ? (string) $item['key'] : (string) $key;
			$item['key']          = $cart_key;
			$indexed[ $cart_key ] = $item;
		}

		return $indexed;
	}

	/**
	 * @param array<string, array> $indexed Indexed cart items.
	 * @return array<string, array{parent:?array,children:array<string,array>}>
	 */
	private function group_by_instance( array $indexed ) {
		$groups = array();

		foreach ( $indexed as $key => $item ) {
			if ( ! Cart_Item_Meta::is_bundle_line( $item ) ) {
				continue;
			}

			$instance_id = (string) Cart_Item_Meta::get( $item, Cart_Item_Meta::INSTANCE_ID, '' );
			if ( '' === $instance_id ) {
				continue;
			}

			if ( ! isset( $groups[ $instance_id ] ) ) {
				$groups[ $instance_id ] = array(
					'parent'   => null,
					'children' => array(),
				);
			}

			if ( Cart_Item_Meta::is_parent( $item ) ) {
				$groups[ $instance_id ]['parent'] = $item;
			} elseif ( Cart_Item_Meta::is_child( $item ) ) {
				$groups[ $instance_id ]['children'][ $key ] = $item;
			}
		}

		return $groups;
	}

	/**
	 * Rebuild per-bundle selected items for hash comparison.
	 *
	 * Cart child quantities are per-bundle qty × bundle parent qty; hash uses
	 * per-bundle quantities matching {@see build_cart_lines()} / Configuration_Hash.
	 *
	 * @param array<string, array> $children   Children.
	 * @param array                $config     Configuration.
	 * @param int                  $bundle_qty Parent/bundle quantity.
	 * @return array<int, array>
	 */
	public function selected_from_children_for_hash( array $children, array $config, $bundle_qty ) {
		$bundle_qty         = max( 1, (int) $bundle_qty );
		$child_by_component = array();
		foreach ( $children as $child ) {
			$id = (string) Cart_Item_Meta::get( $child, Cart_Item_Meta::COMPONENT_ID, '' );
			if ( '' !== $id ) {
				$child_by_component[ $id ] = $child;
			}
		}

		$config_items = ( isset( $config['items'] ) && is_array( $config['items'] ) ) ? $config['items'] : array();
		$selected     = array();

		foreach ( $config_items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$id = isset( $item['id'] ) ? (string) $item['id'] : '';
			if ( '' === $id || ! isset( $child_by_component[ $id ] ) ) {
				continue;
			}

			$child      = $child_by_component[ $id ];
			$cart_qty   = isset( $child['quantity'] ) ? max( 1, (int) $child['quantity'] ) : 1;
			$per_bundle = (int) max( 1, (int) floor( $cart_qty / $bundle_qty ) );

			$selected[] = array(
				'id'          => $id,
				'productId'   => isset( $child['product_id'] )
					? (int) $child['product_id']
					: (int) ( isset( $item['productId'] ) ? $item['productId'] : 0 ),
				'variationId' => isset( $child['variation_id'] )
					? (int) $child['variation_id']
					: (int) ( isset( $item['variationId'] ) ? $item['variationId'] : 0 ),
				'quantity'    => $per_bundle,
			);
		}

		if ( empty( $selected ) ) {
			foreach ( $children as $child ) {
				$cart_qty   = isset( $child['quantity'] ) ? max( 1, (int) $child['quantity'] ) : 1;
				$selected[] = array(
					'id'          => (string) Cart_Item_Meta::get( $child, Cart_Item_Meta::COMPONENT_ID, '' ),
					'productId'   => isset( $child['product_id'] ) ? (int) $child['product_id'] : 0,
					'variationId' => isset( $child['variation_id'] ) ? (int) $child['variation_id'] : 0,
					'quantity'    => (int) max( 1, (int) floor( $cart_qty / $bundle_qty ) ),
				);
			}
		}

		return $selected;
	}

	/**
	 * Normalize resolved components into the selected-items shape used for hashing.
	 *
	 * @param array<int, array{id:string,product_id:int,variation_id:int,quantity:int}> $components Components.
	 * @return array<int, array<string, mixed>>
	 */
	private function selected_from_components( array $components ) {
		$selected = array();
		foreach ( $components as $component ) {
			if ( ! is_array( $component ) ) {
				continue;
			}
			$id = isset( $component['id'] ) ? (string) $component['id'] : '';
			if ( '' === $id ) {
				continue;
			}
			$selected[] = array(
				'id'          => $id,
				'productId'   => isset( $component['product_id'] ) ? (int) $component['product_id'] : 0,
				'variationId' => isset( $component['variation_id'] ) ? (int) $component['variation_id'] : 0,
				'quantity'    => isset( $component['quantity'] ) ? max( 1, (int) $component['quantity'] ) : 1,
			);
		}

		return $selected;
	}
}
