/**
 * Default storefront labels and helpers per offer type.
 */

export const DEFAULT_LABELS = {
	fixed: 'BUNDLE & SAVE',
};

/**
 * @param {string} typeId
 * @return {string}
 */
export function defaultLabelForType( typeId ) {
	return DEFAULT_LABELS[ typeId ] || DEFAULT_LABELS.fixed;
}

/**
 * Whether a label looks like a stock default from another type.
 *
 * @param {string} label
 * @return {boolean}
 */
export function isDefaultLabel( label ) {
	const normalized = String( label || '' )
		.trim()
		.toUpperCase();
	if ( ! normalized ) {
		return true;
	}
	return Object.values( DEFAULT_LABELS ).some(
		( value ) => value.toUpperCase() === normalized
	);
}
