/**
 * Pure helpers for the admin item builder.
 */

/**
 * Create a unique item id.
 *
 * @return {string}
 */
export function createItemId() {
	if ( typeof crypto !== 'undefined' && crypto.randomUUID ) {
		return crypto.randomUUID();
	}
	return `item_${ Date.now() }_${ Math.random()
		.toString( 36 )
		.slice( 2, 9 ) }`;
}

/**
 * Build a default bundle item from a searched product.
 *
 * @param {Object} product         Search result product.
 * @param {number} sortOrder       Sort order.
 * @param {number} [variationId=0] Variation id.
 * @return {Object}
 */
export function createItemFromProduct( product, sortOrder, variationId = 0 ) {
	const variations = Array.isArray( product.variations )
		? product.variations
		: [];
	const isVariable =
		product.type === 'variable' ||
		product.type === 'variable-subscription' ||
		variations.length > 0;

	return {
		id: createItemId(),
		productId: Number( product.id ),
		variationId: Number( variationId ) || 0,
		required: true,
		defaultQuantity: 1,
		minimumQuantity: 1,
		maximumQuantity: 1,
		customerAdjustable: false,
		shopperChoosesVariation: isVariable && ! Number( variationId ),
		discountType: 'none',
		discountValue: 0,
		sortOrder: Number( sortOrder ) || 0,
		// UI-only enrichment (stripped before save).
		_meta: {
			name: product.name || '',
			sku: product.sku || '',
			price: product.price ?? '',
			priceHtml: product.priceHtml || '',
			type: product.type || '',
			stock_status: product.stock_status || '',
			image: product.image || '',
			variations,
		},
	};
}

/**
 * Canonical items for persistence (no UI meta).
 *
 * @param {Array} items Items with optional _meta.
 * @return {Array}
 */
export function toPersistableItems( items ) {
	return ( items || [] ).map( ( item, index ) => ( {
		id: item.id || createItemId(),
		productId: Number( item.productId ) || 0,
		variationId: Number( item.variationId ) || 0,
		required: Boolean( item.required ),
		defaultQuantity: Number( item.defaultQuantity ) || 0,
		minimumQuantity: Number( item.minimumQuantity ) || 0,
		maximumQuantity: Number( item.maximumQuantity ) || 0,
		customerAdjustable: Boolean( item.customerAdjustable ),
		shopperChoosesVariation: Boolean( item.shopperChoosesVariation ),
		discountType: item.discountType || 'none',
		discountValue: Number( item.discountValue ) || 0,
		sortOrder: index,
	} ) );
}

/**
 * Whether adding a product would duplicate under allowDuplicates=false.
 *
 * @param {Array}   items           Current items.
 * @param {number}  productId       Product id.
 * @param {number}  variationId     Variation id.
 * @param {boolean} allowDuplicates Rule flag.
 * @return {boolean}
 */
export function isDuplicateItem(
	items,
	productId,
	variationId,
	allowDuplicates
) {
	if ( allowDuplicates ) {
		return false;
	}
	const key = `${ Number( productId ) }:${ Number( variationId ) || 0 }`;
	return ( items || [] ).some(
		( item ) =>
			`${ Number( item.productId ) }:${
				Number( item.variationId ) || 0
			}` === key
	);
}

/**
 * Move an item up or down.
 *
 * @param {Array}       items     Items.
 * @param {number}      index     Index.
 * @param {'up'|'down'} direction Direction.
 * @return {Array}
 */
export function reorderItems( items, index, direction ) {
	const next = [ ...items ];
	const target = direction === 'up' ? index - 1 : index + 1;
	if ( target < 0 || target >= next.length ) {
		return items;
	}
	const tmp = next[ index ];
	next[ index ] = next[ target ];
	next[ target ] = tmp;
	return next.map( ( item, i ) => ( { ...item, sortOrder: i } ) );
}

/**
 * Format variation attribute label.
 *
 * @param {Object} attributes Attribute map.
 * @return {string}
 */
export function formatVariationLabel( attributes ) {
	if ( ! attributes || typeof attributes !== 'object' ) {
		return '';
	}
	return Object.values( attributes ).filter( Boolean ).join( ' / ' );
}

/**
 * Write items JSON into the classic product form hidden input.
 *
 * @param {Array} items Items.
 */
export function syncHiddenItemsInput( items ) {
	const input = document.getElementById( 'offerkit_items_json' );
	if ( ! input ) {
		return;
	}
	input.value = JSON.stringify( toPersistableItems( items ) );
}

/**
 * Read allowDuplicates from the product panel checkbox when present.
 *
 * @param {boolean} fallback Fallback from loaded config.
 * @return {boolean}
 */
export function readAllowDuplicatesFromForm( fallback ) {
	const el = document.getElementById( 'offerkit_rules_allow_duplicates' );
	if ( ! el ) {
		return Boolean( fallback );
	}
	return Boolean( el.checked );
}
