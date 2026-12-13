/**
 * REST + admin-ajax helpers for the OfferKit Offers admin.
 *
 * Free fixed-bundle writes use admin-ajax (`offerkit_offer_wizard_save`).
 */

import apiFetch from '@wordpress/api-fetch';

/**
 * Full localized config from `window.offerkitOffersAdmin`.
 *
 * @return {Object}
 */
export function getOffersAdminConfig() {
	const cfg =
		typeof window !== 'undefined' ? window.offerkitOffersAdmin : null;
	return {
		restUrl: cfg?.restUrl || '',
		nonce: cfg?.nonce || '',
		ajaxUrl: cfg?.ajaxUrl || '',
		ajaxNonce: cfg?.ajaxNonce || '',
		settingsNonce: cfg?.settingsNonce || '',
		listUrl: cfg?.listUrl || '',
		appUrl: cfg?.appUrl || '',
		upgradeUrl: cfg?.upgradeUrl || '',
		checkoutUrl: cfg?.checkoutUrl || '',
		trialUrl: cfg?.trialUrl || '',
		strings: cfg?.strings || {},
		types: Array.isArray( cfg?.types ) ? cfg.types : [],
		settings:
			cfg?.settings && typeof cfg.settings === 'object'
				? cfg.settings
				: {},
		analytics:
			cfg?.analytics && typeof cfg.analytics === 'object'
				? cfg.analytics
				: {},
		diagnostics: cfg?.diagnostics || {},
		upgradeRows: Array.isArray( cfg?.upgradeRows ) ? cfg.upgradeRows : [],
		tools: cfg?.tools && typeof cfg.tools === 'object' ? cfg.tools : {},
		deleteData: cfg?.deleteData || 'no',
	};
}

let middlewareReady = false;

/**
 * Configure apiFetch nonce middleware once.
 */
export function ensureApiMiddleware() {
	if ( middlewareReady ) {
		return;
	}
	const { nonce } = getOffersAdminConfig();
	if ( nonce && apiFetch.createNonceMiddleware ) {
		apiFetch.use( apiFetch.createNonceMiddleware( nonce ) );
	}
	middlewareReady = true;
}

/**
 * @param {string} path
 * @param {Object} [options]
 * @return {Promise<*>}
 */
async function restFetch( path, options = {} ) {
	ensureApiMiddleware();
	const { restUrl } = getOffersAdminConfig();
	const base = restUrl.replace( /\/$/, '' );
	const url = path.startsWith( 'http' )
		? path
		: `${ base }${ path.startsWith( '/' ) ? '' : '/' }${ path }`;
	return apiFetch( { url, ...options } );
}

/**
 * Fetch the union list of kits and page offers.
 *
 * @return {Promise<{ offers: Array }>}
 */
export async function fetchOffers() {
	return restFetch( '/offers' );
}

/**
 * Search products for the configure step.
 *
 * @param {string}   search
 * @param {number}   [perPage=20]
 * @param {number}   [page=1]
 * @param {number[]} [excludeIds]
 * @return {Promise<{ products: Array, page?: number, perPage?: number }>}
 */
export async function searchProducts(
	search = '',
	perPage = 20,
	page = 1,
	excludeIds = []
) {
	const params = new URLSearchParams();
	if ( search ) {
		params.set( 'search', search );
	}
	params.set( 'per_page', String( perPage ) );
	params.set( 'page', String( Math.max( 1, page ) ) );
	const exclude = ( Array.isArray( excludeIds ) ? excludeIds : [] )
		.map( ( id ) => Number( id ) || 0 )
		.filter( ( id ) => id > 0 );
	if ( exclude.length ) {
		params.set( 'omit_ids', exclude.join( ',' ) );
	}
	const qs = params.toString();
	return restFetch( `/products/search${ qs ? `?${ qs }` : '' }` );
}

/**
 * Fetch every searchable catalog product (paginated).
 *
 * @param {number}   [perPage=100]
 * @param {number}   [maxPages=50]
 * @param {number[]} [excludeIds]
 * @return {Promise<Array>}
 */
export async function fetchAllCatalogProducts(
	perPage = 100,
	maxPages = 50,
	excludeIds = []
) {
	const all = [];
	for ( let page = 1; page <= maxPages; page++ ) {
		const data = await searchProducts( '', perPage, page, excludeIds );
		const batch = Array.isArray( data?.products ) ? data.products : [];
		all.push( ...batch );
		if ( batch.length < perPage ) {
			break;
		}
	}
	return all;
}

/**
 * Toggle offer enabled state (kit or page offer).
 *
 * @param {number}  offerId
 * @param {boolean} enabled
 * @return {Promise<{ enabled: boolean }>}
 */
export async function toggleOfferEnabled( offerId, enabled ) {
	const { ajaxUrl, ajaxNonce, strings } = getOffersAdminConfig();
	if ( ! ajaxUrl || ! ajaxNonce ) {
		throw new Error( strings.saveError || 'Could not update the offer.' );
	}
	const body = new FormData();
	body.append( 'action', 'offerkit_toggle_offer' );
	body.append( 'nonce', ajaxNonce );
	body.append( 'offerId', String( offerId ) );
	body.append( 'kind', 'kit' );
	body.append( 'enabled', enabled ? 'yes' : 'no' );

	const response = await fetch( ajaxUrl, {
		method: 'POST',
		body,
		credentials: 'same-origin',
	} );
	const json = await response.json();
	if ( ! response.ok || ! json?.success ) {
		throw new Error(
			json?.data?.message ||
				strings.saveError ||
				'Could not update the offer.'
		);
	}
	return json.data;
}

/**
 * Delete a fixed-bundle offer.
 *
 * @param {number} offerId
 * @return {Promise<{ offerId: number, kind: string }>}
 */
export async function deleteOffer( offerId ) {
	const { ajaxUrl, ajaxNonce, strings } = getOffersAdminConfig();
	if ( ! ajaxUrl || ! ajaxNonce ) {
		throw new Error( strings.deleteError || 'Could not delete the offer.' );
	}
	const body = new FormData();
	body.append( 'action', 'offerkit_delete_offer' );
	body.append( 'nonce', ajaxNonce );
	body.append( 'offerId', String( offerId ) );
	body.append( 'kind', 'kit' );

	const response = await fetch( ajaxUrl, {
		method: 'POST',
		body,
		credentials: 'same-origin',
	} );
	const json = await response.json();
	if ( ! response.ok || ! json?.success ) {
		throw new Error(
			json?.data?.message ||
				strings.deleteError ||
				'Could not delete the offer.'
		);
	}
	return json.data;
}

/**
 * Load a fixed-bundle wizard draft for editing.
 *
 * @param {number} offerId
 * @return {Promise<Object>}
 */
export async function fetchOffer( offerId ) {
	const { ajaxUrl, ajaxNonce, strings } = getOffersAdminConfig();
	if ( ! ajaxUrl || ! ajaxNonce ) {
		throw new Error( strings.offerNotFound || 'Offer not found.' );
	}

	const body = new FormData();
	body.append( 'action', 'offerkit_offer_wizard_get' );
	body.append( 'nonce', ajaxNonce );
	body.append( 'productId', String( offerId ) );

	const response = await fetch( ajaxUrl, {
		method: 'POST',
		body,
		credentials: 'same-origin',
	} );
	const json = await response.json();
	if ( ! response.ok || ! json?.success ) {
		const message =
			json?.data?.message || strings.offerNotFound || 'Offer not found.';
		const error = new Error( message );
		error.data = json?.data || {};
		throw error;
	}
	return json.data;
}

/**
 * @param {FormData} body
 * @param {Object}   strings
 * @return {Promise<*>}
 */
async function postAjaxSave( body, strings ) {
	const { ajaxUrl } = getOffersAdminConfig();
	const response = await fetch( ajaxUrl, {
		method: 'POST',
		body,
		credentials: 'same-origin',
	} );
	const json = await response.json();
	if ( ! response.ok || ! json?.success ) {
		const message =
			json?.data?.message ||
			strings.saveError ||
			'Could not save the offer.';
		const error = new Error( message );
		error.data = json?.data || {};
		throw error;
	}
	return json.data;
}

/**
 * Persist an offer draft/publish via admin-ajax.
 *
 * @param {Object}            draft Wizard draft document.
 * @param {'draft'|'publish'} mode  Save mode.
 * @return {Promise<{ productId: number, status: string, config: Object }>}
 */
export async function saveOffer( draft, mode ) {
	const { ajaxUrl, ajaxNonce, strings } = getOffersAdminConfig();
	if ( ! ajaxUrl || ! ajaxNonce ) {
		throw new Error( strings.saveError || 'Could not save the offer.' );
	}

	const saveMode = mode === 'publish' ? 'publish' : 'draft';
	const items = Array.isArray( draft?.items )
		? draft.items.map( ( item ) => {
				const copy = { ...item };
				delete copy._meta;
				return copy;
		  } )
		: [];
	const configPayload = JSON.stringify( {
		items,
		pricing: draft?.pricing || {},
		rules: draft?.rules || {},
		display: draft?.display || {},
		style: draft?.style || {},
		inventory: draft?.inventory || {},
	} );

	const body = new FormData();
	body.append( 'action', 'offerkit_offer_wizard_save' );
	body.append( 'nonce', ajaxNonce );
	body.append( 'mode', saveMode );
	body.append( 'kind', 'kit' );
	body.append( 'typeId', 'fixed' );
	body.append( 'name', draft?.name || '' );
	body.append( 'label', draft?.label || '' );
	body.append( 'productId', String( draft?.productId || 0 ) );
	body.append( 'config', configPayload );

	return postAjaxSave( body, strings );
}

/**
 * Replace the browser URL with the edit deep-link for a kit product.
 *
 * @param {number} productId Kit product ID.
 */
export function replaceWizardEditUrl( productId ) {
	if ( typeof window === 'undefined' || ! productId ) {
		return;
	}
	const url = new URL( window.location.href );
	url.searchParams.set( 'page', 'offerkit' );
	url.searchParams.set( 'tab', 'home' );
	url.searchParams.set( 'action', 'edit' );
	url.searchParams.set( 'id', String( productId ) );
	window.history.replaceState( {}, '', url.toString() );
}
