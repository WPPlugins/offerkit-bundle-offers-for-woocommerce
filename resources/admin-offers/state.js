/**
 * Offer wizard draft document helpers.
 */

import { styleFromSettings } from './presets';
import { defaultLabelForType } from './offerLabels';

/**
 * Empty draft for create flow.
 *
 * Seeds style from localized plugin settings when available.
 *
 * @param {Object} [settings] Optional settings (defaults to window localize).
 * @return {Object}
 */
export function createEmptyDraft( settings ) {
	const resolved =
		settings ||
		( typeof window !== 'undefined'
			? window.offerkitOffersAdmin?.settings
			: null ) ||
		{};

	const stamp = new Date();
	const defaultName = `Offer ${ stamp.getFullYear() }-${ String(
		stamp.getMonth() + 1
	).padStart( 2, '0' ) }-${ String( stamp.getDate() ).padStart( 2, '0' ) }`;

	const defaultPosition =
		typeof resolved.default_position === 'string' &&
		resolved.default_position
			? resolved.default_position
			: 'after_add_to_cart';

	return {
		kind: 'kit',
		typeId: 'fixed',
		name: defaultName,
		label: defaultLabelForType( 'fixed' ),
		items: [],
		rules: {},
		pricing: {
			method: 'percentage',
			discountType: 'percentage',
			discountValue: 10,
			tiers: [],
		},
		display: {
			position: defaultPosition,
			autoPlacement: defaultPosition !== 'shortcode_only',
			layout: 'stacked',
			collapsible: false,
		},
		style: styleFromSettings( resolved ),
		status: 'draft',
		productId: 0,
	};
}
