<?php
/**
 * Bundle configuration schema version 1.
 *
 * Documents the canonical structure from BUILD_PROMPT §10.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Schema v1 constants and shape documentation.
 *
 * Expected configuration shape:
 *
 * ```
 * [
 *   'schemaVersion' => 1,
 *   'type'          => string,
 *   'pricing'       => [
 *     'method'        => string, // e.g. component_sum, fixed
 *     'discountType'  => string, // e.g. none, percentage, fixed
 *     'discountValue' => float|int,
 *     'taxDisplay'    => string, // e.g. inherit
 *     'fixedPrice'    => float|int|null, // optional; when method is fixed
 *   ],
 *   'items' => [
 *     [
 *       'id'                 => string,
 *       'productId'          => int, // positive
 *       'variationId'        => int, // 0 or positive
 *       'required'           => bool,
 *       'defaultQuantity'    => int,
 *       'minimumQuantity'    => int,
 *       'maximumQuantity'    => int,
 *       'customerAdjustable' => bool,
 *       'discountType'       => string,
 *       'discountValue'      => float|int,
 *       'sortOrder'          => int,
 *     ],
 *     // ...
 *   ],
 *   'rules' => [
 *     'minimumItems'     => int|null,
 *     'maximumItems'     => int|null,
 *     'minimumSubtotal'  => float|null,
 *     'maximumSubtotal'  => float|null,
 *     'allowDuplicates'  => bool,
 *   ],
 *   'display' => [
 *     'layout'           => string,
 *     'collapsible'      => bool,
 *     'position'         => string,
 *     'showImages'       => bool,
 *     'showPrices'       => bool,
 *     'showDescriptions' => bool,
 *     'showSavings'      => bool,
 *     'hostProductId'    => int, // product page where fixed kits appear
 *   ],
 *   'inventory' => [
 *     'trackComponents'   => bool, // default true — validate child stock
 *     'manageBundleStock' => bool, // alias: manageStock
 *     'stockQuantity'     => int|null, // optional virtual bundle stock when managed
 *   ],
 * ]
 * ```
 */
final class Schema_V1 {

	/**
	 * Current schema version number.
	 */
	const VERSION = 1;

	/**
	 * Free pricing.method values (Pro methods are registered separately).
	 *
	 * Schema also composes component_sum + pricing.discountType + item discountType.
	 */
	const PRICING_METHODS = array(
		'fixed',
		'component_sum',
		'percentage',
		'fixed_discount',
		'per_item',
	);

	/**
	 * Bundle-level pricing.discountType values.
	 */
	const DISCOUNT_TYPES = array(
		'none',
		'percentage',
		'fixed',
	);

	/**
	 * Meta key: whether OfferKit is enabled on the product.
	 */
	const META_ENABLED = '_offerkit_enabled';

	/**
	 * Meta key: schema version.
	 */
	const META_SCHEMA_VERSION = '_offerkit_schema_version';

	/**
	 * Meta key: bundle type id.
	 */
	const META_BUNDLE_TYPE = '_offerkit_bundle_type';

	/**
	 * Meta key: pricing method.
	 */
	const META_PRICING_METHOD = '_offerkit_pricing_method';

	/**
	 * Meta key: fixed bundle price.
	 */
	const META_FIXED_PRICE = '_offerkit_fixed_price';

	/**
	 * Meta key: bundle-level discount type.
	 */
	const META_DISCOUNT_TYPE = '_offerkit_discount_type';

	/**
	 * Meta key: bundle-level discount value.
	 */
	const META_DISCOUNT_VALUE = '_offerkit_discount_value';

	/**
	 * Meta key: tax display mode (pricing field extension of BUILD_PROMPT §10).
	 */
	const META_TAX_DISPLAY = '_offerkit_tax_display';

	/**
	 * Meta key: items array.
	 */
	const META_ITEMS = '_offerkit_items';

	/**
	 * Meta key: rules array.
	 */
	const META_RULES = '_offerkit_rules';

	/**
	 * Meta key: display array.
	 */
	const META_DISPLAY = '_offerkit_display';

	/**
	 * Meta key: inventory array.
	 */
	const META_INVENTORY = '_offerkit_inventory';

	/**
	 * Meta key: Mix & Match / Composite groups.
	 */
	const META_GROUPS = '_offerkit_groups';

	/**
	 * Default pricing block.
	 *
	 * @return array
	 */
	public static function default_pricing() {
		return array(
			'method'        => 'component_sum',
			'discountType'  => 'none',
			'discountValue' => 0,
			'taxDisplay'    => 'inherit',
			'fixedPrice'    => null,
		);
	}

	/**
	 * Default rules block.
	 *
	 * @return array
	 */
	public static function default_rules() {
		return array(
			'minimumItems'    => null,
			'maximumItems'    => null,
			'minimumSubtotal' => null,
			'maximumSubtotal' => null,
			'allowDuplicates' => false,
		);
	}

	/**
	 * Default display block.
	 *
	 * @return array
	 */
	public static function default_display() {
		return array(
			'layout'           => 'stacked',
			'collapsible'      => false,
			'position'         => 'after_add_to_cart',
			'autoPlacement'    => true,
			'showImages'       => true,
			'showPrices'       => true,
			'showDescriptions' => false,
			'showSavings'      => true,
			'hostProductId'    => 0,
			'scheduleStart'    => '',
			'scheduleEnd'      => '',
		);
	}

	/**
	 * Default inventory block.
	 *
	 * @return array
	 */
	public static function default_inventory() {
		return array(
			'trackComponents'   => true,
			'manageBundleStock' => false,
			'stockQuantity'     => null,
		);
	}
}
