<?php
/**
 * Schema v1 configuration sanitisation and validation.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Validation;

use OfferKit\Bundles\Domain\Validation_Result;
use OfferKit\Bundles\Product_Type\Bundle_Product_Type;
use OfferKit\Bundles\Schema\Schema_V1;
use OfferKit\Core\Css;

defined( 'ABSPATH' ) || exit;

/**
 * Sanitises and validates bundle configuration arrays (pure; WC checks optional).
 */
final class Configuration_Validator {

	/**
	 * Sanitize a raw configuration array into schema v1 shape.
	 *
	 * @param array $raw Raw input.
	 * @return array
	 */
	public function sanitize( array $raw ) {
		$pricing_in   = ( isset( $raw['pricing'] ) && is_array( $raw['pricing'] ) ) ? $raw['pricing'] : array();
		$rules_in     = ( isset( $raw['rules'] ) && is_array( $raw['rules'] ) ) ? $raw['rules'] : array();
		$display_in   = ( isset( $raw['display'] ) && is_array( $raw['display'] ) ) ? $raw['display'] : array();
		$inv_in       = ( isset( $raw['inventory'] ) && is_array( $raw['inventory'] ) ) ? $raw['inventory'] : array();
		$items_in     = ( isset( $raw['items'] ) && is_array( $raw['items'] ) ) ? $raw['items'] : array();
		$inv_defaults = Schema_V1::default_inventory();

		$pricing = array(
			'method'        => $this->sanitize_string(
				isset( $pricing_in['method'] ) ? $pricing_in['method'] : 'component_sum'
			),
			'discountType'  => $this->sanitize_string(
				isset( $pricing_in['discountType'] ) ? $pricing_in['discountType'] : 'none'
			),
			'discountValue' => $this->sanitize_number(
				isset( $pricing_in['discountValue'] ) ? $pricing_in['discountValue'] : 0
			),
			'taxDisplay'    => $this->sanitize_string(
				isset( $pricing_in['taxDisplay'] ) ? $pricing_in['taxDisplay'] : 'inherit'
			),
			'fixedPrice'    => array_key_exists( 'fixedPrice', $pricing_in ) && null !== $pricing_in['fixedPrice'] && '' !== $pricing_in['fixedPrice']
				? $this->sanitize_number( $pricing_in['fixedPrice'] )
				: null,
		);
		if ( function_exists( 'apply_filters' ) ) {
			$pricing = apply_filters( 'offerkit_sanitize_pricing_extensions', $pricing, $pricing_in );
		}

		$rules = array(
			'minimumItems'    => $this->sanitize_nullable_int( isset( $rules_in['minimumItems'] ) ? $rules_in['minimumItems'] : null ),
			'maximumItems'    => $this->sanitize_nullable_int( isset( $rules_in['maximumItems'] ) ? $rules_in['maximumItems'] : null ),
			'minimumSubtotal' => $this->sanitize_nullable_number( isset( $rules_in['minimumSubtotal'] ) ? $rules_in['minimumSubtotal'] : null ),
			'maximumSubtotal' => $this->sanitize_nullable_number( isset( $rules_in['maximumSubtotal'] ) ? $rules_in['maximumSubtotal'] : null ),
			'allowDuplicates' => $this->sanitize_bool( isset( $rules_in['allowDuplicates'] ) ? $rules_in['allowDuplicates'] : false ),
		);

		$position          = $this->sanitize_string(
			isset( $display_in['position'] ) ? $display_in['position'] : 'after_add_to_cart'
		);
		$allowed_positions = array(
			'before_add_to_cart',
			'after_add_to_cart',
			'after_product_summary',
			'before_product_summary',
			'shortcode_only',
		);
		if ( ! in_array( $position, $allowed_positions, true ) ) {
			$position = 'after_add_to_cart';
		}

		$layout_in   = isset( $display_in['layout'] ) ? (string) $display_in['layout'] : 'cards';
		$collapsible = array_key_exists( 'collapsible', $display_in )
			? $this->sanitize_bool( $display_in['collapsible'] )
			: ( 'collapsible' === $layout_in );

		$display = array(
			'layout'           => $this->sanitize_string(
				'collapsible' === $layout_in ? 'stacked' : $layout_in
			),
			'collapsible'      => $collapsible,
			'position'         => $position,
			'autoPlacement'    => $this->sanitize_bool(
				array_key_exists( 'autoPlacement', $display_in ) ? $display_in['autoPlacement'] : true
			),
			'showImages'       => $this->sanitize_bool( isset( $display_in['showImages'] ) ? $display_in['showImages'] : true ),
			'showPrices'       => $this->sanitize_bool( isset( $display_in['showPrices'] ) ? $display_in['showPrices'] : true ),
			'showDescriptions' => $this->sanitize_bool( isset( $display_in['showDescriptions'] ) ? $display_in['showDescriptions'] : false ),
			'showSavings'      => $this->sanitize_bool( isset( $display_in['showSavings'] ) ? $display_in['showSavings'] : true ),
			'hostProductId'    => isset( $display_in['hostProductId'] ) ? (int) $display_in['hostProductId'] : 0,
			'scheduleStart'    => $this->sanitize_schedule_value(
				isset( $display_in['scheduleStart'] ) ? $display_in['scheduleStart'] : ''
			),
			'scheduleEnd'      => $this->sanitize_schedule_value(
				isset( $display_in['scheduleEnd'] ) ? $display_in['scheduleEnd'] : ''
			),
		);

		if ( array_key_exists( 'label', $display_in ) ) {
			$display['label'] = $this->sanitize_string( $display_in['label'] );
		}

		if ( isset( $display_in['style'] ) && is_array( $display_in['style'] ) ) {
			$display['style'] = $this->sanitize_style( $display_in['style'] );
		}

		$items = array();
		foreach ( array_values( $items_in ) as $index => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$items[] = $this->sanitize_item( $item, $index );
		}

		$manage_bundle = ! empty( $inv_in['manageBundleStock'] ) || ! empty( $inv_in['manageStock'] );
		$stock_qty     = null;
		if ( array_key_exists( 'stockQuantity', $inv_in ) && null !== $inv_in['stockQuantity'] && '' !== $inv_in['stockQuantity'] ) {
			$stock_qty = (int) $inv_in['stockQuantity'];
		}

		$inventory = array(
			'trackComponents'   => array_key_exists( 'trackComponents', $inv_in )
				? $this->sanitize_bool( $inv_in['trackComponents'] )
				: (bool) $inv_defaults['trackComponents'],
			'manageBundleStock' => $manage_bundle,
			'stockQuantity'     => $stock_qty,
		);

		return array(
			'schemaVersion' => isset( $raw['schemaVersion'] ) ? (int) $raw['schemaVersion'] : Schema_V1::VERSION,
			'type'          => $this->sanitize_string( isset( $raw['type'] ) ? $raw['type'] : '' ),
			'pricing'       => $pricing,
			'items'         => $items,
			'rules'         => $rules,
			'display'       => $display,
			'inventory'     => $inventory,
			'groups'        => $this->sanitize_groups(
				isset( $raw['groups'] ) && is_array( $raw['groups'] ) ? $raw['groups'] : array()
			),
		);
	}

	/**
	 * Validate a configuration (sanitises first).
	 *
	 * @param array $raw Raw or partially sanitised configuration.
	 * @return Validation_Result
	 */
	public function validate( array $raw ) {
		$config = $this->sanitize( $raw );
		$errors = array();

		if ( Schema_V1::VERSION !== (int) $config['schemaVersion'] ) {
			$errors['schemaVersion'] = sprintf(
				'Unsupported schemaVersion "%s"; expected %d.',
				(string) $config['schemaVersion'],
				Schema_V1::VERSION
			);
		}

		if ( '' === $config['type'] ) {
			$errors['type'] = 'Bundle type is required.';
		}

		if ( '' === $config['pricing']['method'] ) {
			$errors['pricing.method'] = 'Pricing method is required.';
		}

		if ( $config['pricing']['discountValue'] < 0 ) {
			$errors['pricing.discountValue'] = 'Discount value must be zero or greater.';
		}

		if ( null !== $config['pricing']['fixedPrice'] && $config['pricing']['fixedPrice'] < 0 ) {
			$errors['pricing.fixedPrice'] = 'Fixed price must be zero or greater.';
		}

		$min_items = $config['rules']['minimumItems'];
		$max_items = $config['rules']['maximumItems'];
		if ( null !== $min_items && null !== $max_items && $min_items > $max_items ) {
			$errors['rules.minimumItems'] = 'minimumItems cannot be greater than maximumItems.';
		}

		$min_subtotal = $config['rules']['minimumSubtotal'];
		$max_subtotal = $config['rules']['maximumSubtotal'];
		if ( null !== $min_subtotal && null !== $max_subtotal && $min_subtotal > $max_subtotal ) {
			$errors['rules.minimumSubtotal'] = 'minimumSubtotal cannot be greater than maximumSubtotal.';
		}

		$item_count = count( $config['items'] );
		if ( null !== $min_items && $item_count < $min_items ) {
			$errors['rules.minimumItems'] = sprintf(
				'This bundle has %1$d item(s), fewer than the configured minimum of %2$d.',
				$item_count,
				$min_items
			);
		}
		if ( null !== $max_items && $item_count > $max_items ) {
			$errors['rules.maximumItems'] = sprintf(
				'This bundle has %1$d item(s), more than the configured maximum of %2$d.',
				$item_count,
				$max_items
			);
		}

		if ( ( null !== $min_subtotal || null !== $max_subtotal ) && ! empty( $config['items'] ) ) {
			$subtotal = $this->estimate_items_subtotal( $config['items'] );
			if ( null !== $min_subtotal && $subtotal < $min_subtotal ) {
				$errors['rules.minimumSubtotal'] = sprintf(
					"This bundle's items total %1\$s, below the configured minimum subtotal of %2\$s.",
					number_format( $subtotal, 2 ),
					number_format( $min_subtotal, 2 )
				);
			}
			if ( null !== $max_subtotal && $subtotal > $max_subtotal ) {
				$errors['rules.maximumSubtotal'] = sprintf(
					"This bundle's items total %1\$s, above the configured maximum subtotal of %2\$s.",
					number_format( $subtotal, 2 ),
					number_format( $max_subtotal, 2 )
				);
			}
		}

		if ( empty( $config['items'] ) ) {
			$errors['items'] = 'At least one bundle item is required.';
		} elseif ( 'fixed' === $config['type'] && count( $config['items'] ) < 2 ) {
			$errors['items'] = 'Product bundles require at least two products.';
		}

		$seen_keys = array();
		foreach ( $config['items'] as $index => $item ) {
			$prefix = 'items.' . $index;

			if ( $item['productId'] < 1 ) {
				$errors[ $prefix . '.productId' ] = 'Product ID must be a positive integer.';
			}

			if ( $item['variationId'] < 0 ) {
				$errors[ $prefix . '.variationId' ] = 'Variation ID must be zero or a positive integer.';
			}

			$min = $item['minimumQuantity'];
			$max = $item['maximumQuantity'];
			$def = $item['defaultQuantity'];

			if ( $min < 0 || $max < 0 || $def < 0 ) {
				$errors[ $prefix . '.quantity' ] = 'Quantities must be zero or greater.';
			} elseif ( $min > $max ) {
				$errors[ $prefix . '.quantity' ] = 'minimumQuantity cannot be greater than maximumQuantity.';
			} elseif ( $def < $min || $def > $max ) {
				$errors[ $prefix . '.defaultQuantity' ] = 'defaultQuantity must be between minimumQuantity and maximumQuantity.';
			}

			if ( $item['discountValue'] < 0 ) {
				$errors[ $prefix . '.discountValue' ] = 'Item discount value must be zero or greater.';
			}

			$dup_key = $item['productId'] . ':' . $item['variationId'];
			if ( ! $config['rules']['allowDuplicates'] ) {
				if ( isset( $seen_keys[ $dup_key ] ) ) {
					$errors[ $prefix . '.productId' ] = 'Duplicate products are not allowed when allowDuplicates is false.';
				}
				$seen_keys[ $dup_key ] = true;
			}

			if ( $item['productId'] >= 1 ) {
				$product_error = $this->validate_product_exists( $item['productId'] );
				if ( null !== $product_error ) {
					$errors[ $prefix . '.productId' ] = $product_error;
				}
			}
		}

		if ( ! empty( $errors ) ) {
			return Validation_Result::failure( $errors );
		}

		return Validation_Result::success();
	}

	/**
	 * Sanitize wizard style overrides nested under display.
	 *
	 * @param array $style Raw style.
	 * @return array
	 */
	private function sanitize_style( array $style ) {
		$out = array();

		if ( isset( $style['preset'] ) ) {
			$out['preset'] = $this->sanitize_string( $style['preset'] );
		}
		if ( isset( $style['buttonText'] ) ) {
			$out['buttonText'] = $this->sanitize_string( $style['buttonText'] );
		}
		if ( isset( $style['borderRadius'] ) ) {
			$out['borderRadius'] = (int) $style['borderRadius'];
		}
		if ( isset( $style['colors'] ) && is_array( $style['colors'] ) ) {
			// Colours reach an inline style attribute, so keep only real colours.
			$colors = array();
			foreach ( $style['colors'] as $key => $value ) {
				$key = $this->sanitize_string( $key );
				if ( '' === $key ) {
					continue;
				}
				$color = Css::color( $value );
				if ( '' === $color ) {
					continue;
				}
				$colors[ $key ] = $color;
			}
			$out['colors'] = $colors;
		}

		return $out;
	}

	/**
	 * Sanitize a single item row.
	 *
	 * @param array $item  Raw item.
	 * @param int   $index Fallback sort order.
	 * @return array
	 */
	private function sanitize_item( array $item, $index ) {
		$id = isset( $item['id'] ) ? $this->sanitize_string( $item['id'] ) : '';
		if ( '' === $id ) {
			$id = 'item_' . (int) $index;
		}

		return array(
			'id'                      => $id,
			'productId'               => (int) ( isset( $item['productId'] ) ? $item['productId'] : 0 ),
			'variationId'             => (int) ( isset( $item['variationId'] ) ? $item['variationId'] : 0 ),
			'required'                => $this->sanitize_bool( isset( $item['required'] ) ? $item['required'] : true ),
			'defaultQuantity'         => (int) ( isset( $item['defaultQuantity'] ) ? $item['defaultQuantity'] : 1 ),
			'minimumQuantity'         => (int) ( isset( $item['minimumQuantity'] ) ? $item['minimumQuantity'] : 1 ),
			'maximumQuantity'         => (int) ( isset( $item['maximumQuantity'] ) ? $item['maximumQuantity'] : 1 ),
			'customerAdjustable'      => $this->sanitize_bool( isset( $item['customerAdjustable'] ) ? $item['customerAdjustable'] : false ),
			'shopperChoosesVariation' => $this->sanitize_bool( isset( $item['shopperChoosesVariation'] ) ? $item['shopperChoosesVariation'] : false ),
			'discountType'            => $this->sanitize_string( isset( $item['discountType'] ) ? $item['discountType'] : 'none' ),
			'discountValue'           => $this->sanitize_number( isset( $item['discountValue'] ) ? $item['discountValue'] : 0 ),
			'sortOrder'               => (int) ( isset( $item['sortOrder'] ) ? $item['sortOrder'] : $index ),
		);
	}

	/**
	 * Approximate the bundle's component-sum subtotal from current live
	 * product prices, for validating rules.minimumSubtotal/maximumSubtotal
	 * against the admin's saved item list.
	 *
	 * @param array $items Sanitized items.
	 * @return float
	 */
	private function estimate_items_subtotal( array $items ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return 0.0;
		}

		$subtotal = 0.0;
		foreach ( $items as $item ) {
			$product_id = isset( $item['productId'] ) ? (int) $item['productId'] : 0;
			if ( $product_id < 1 ) {
				continue;
			}
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}
			$qty       = isset( $item['defaultQuantity'] ) ? max( 1, (int) $item['defaultQuantity'] ) : 1;
			$subtotal += (float) $product->get_price() * $qty;
		}

		return $subtotal;
	}

	/**
	 * Optional WooCommerce product existence check.
	 *
	 * @param int $product_id Product ID.
	 * @return string|null Error message or null when OK / skipped.
	 */
	private function validate_product_exists( $product_id ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return sprintf( 'Product %d does not exist.', (int) $product_id );
		}

		/*
		 * A bundle must never contain another bundle (or itself). Adding one to
		 * the cart re-enters the bundle add-to-cart path while the outer bundle
		 * is mid-build, which corrupts cart state or recurses without end. The
		 * admin product picker already hides kits, but configs also arrive via
		 * the Pro REST controller, CSV import, JSON import, and direct meta
		 * writes — none of which went through that picker.
		 */
		if ( method_exists( $product, 'get_type' ) && Bundle_Product_Type::TYPE === $product->get_type() ) {
			return sprintf( 'Product %d is itself a bundle and cannot be used as a bundle component.', (int) $product_id );
		}

		return null;
	}

	/**
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private function sanitize_string( $value ) {
		if ( function_exists( 'sanitize_text_field' ) ) {
			return sanitize_text_field( (string) $value );
		}

		if ( function_exists( 'wp_strip_all_tags' ) ) {
			return trim( wp_strip_all_tags( (string) $value ) );
		}

		return trim( (string) $value );
	}

	/**
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	private function sanitize_bool( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return in_array( strtolower( $value ), array( '1', 'true', 'yes', 'on' ), true );
		}

		return (bool) $value;
	}

	/**
	 * @param mixed $value Raw value.
	 * @return float
	 */
	private function sanitize_number( $value ) {
		return is_numeric( $value ) ? (float) $value : 0.0;
	}

	/**
	 * @param mixed $value Raw value.
	 * @return int|null
	 */
	private function sanitize_nullable_int( $value ) {
		if ( null === $value || '' === $value ) {
			return null;
		}

		return (int) $value;
	}

	/**
	 * @param mixed $value Raw value.
	 * @return float|null
	 */
	private function sanitize_nullable_number( $value ) {
		if ( null === $value || '' === $value ) {
			return null;
		}

		return is_numeric( $value ) ? (float) $value : null;
	}

	/**
	 * Sanitize Mix & Match / Composite group pools.
	 *
	 * @param array $groups Raw groups.
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_groups( array $groups ) {
		$out = array();
		foreach ( array_values( $groups ) as $index => $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			$id = isset( $group['id'] ) ? $this->sanitize_string( $group['id'] ) : '';
			if ( '' === $id ) {
				$id = 'group_' . ( (int) $index + 1 );
			}
			$product_ids = array();
			if ( isset( $group['productIds'] ) && is_array( $group['productIds'] ) ) {
				foreach ( $group['productIds'] as $pid ) {
					$pid = (int) $pid;
					if ( $pid > 0 ) {
						$product_ids[] = $pid;
					}
				}
			}
			$out[] = array(
				'id'         => $id,
				'label'      => isset( $group['label'] ) ? $this->sanitize_string( $group['label'] ) : '',
				'min'        => isset( $group['min'] ) ? max( 0, (int) $group['min'] ) : 0,
				'max'        => isset( $group['max'] ) ? max( 0, (int) $group['max'] ) : 0,
				'source'     => isset( $group['source'] ) ? $this->sanitize_string( $group['source'] ) : 'products',
				'productIds' => array_values( array_unique( $product_ids ) ),
				'required'   => $this->sanitize_bool( isset( $group['required'] ) ? $group['required'] : true ),
			);
		}
		return $out;
	}

	/**
	 * Sanitize a schedule datetime (unix timestamp or parseable string).
	 *
	 * @param mixed $value Raw schedule value.
	 * @return string Empty string or normalised datetime string.
	 */
	private function sanitize_schedule_value( $value ) {
		if ( null === $value || '' === $value || false === $value ) {
			return '';
		}
		if ( is_numeric( $value ) ) {
			$ts = (int) $value;
			return $ts > 0 ? gmdate( 'Y-m-d H:i:s', $ts ) : '';
		}
		if ( ! is_string( $value ) ) {
			return '';
		}
		$trimmed = trim( $value );
		if ( '' === $trimmed ) {
			return '';
		}
		$normalized = str_replace( 'T', ' ', $trimmed );
		$ts         = strtotime( $normalized );
		if ( false === $ts ) {
			return '';
		}
		return gmdate( 'Y-m-d H:i:s', $ts );
	}
}
