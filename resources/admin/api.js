/**
 * REST + admin-ajax helpers for the OfferKit admin builder.
 *
 * Free REST is read-only (GET). Item persistence uses admin-ajax
 * (`offerkit_save_items`) so free builds stay Freemius-compliant.
 */

import apiFetch from '@wordpress/api-fetch';

/**
 * @return {{ restUrl: string, nonce: string, ajaxUrl: string, ajaxNonce: string, productId: number, strings: Object.<string, string> }}
 */
export function getAdminConfig() {
	const cfg = typeof window !== 'undefined' ? window.offerkitAdmin : null;
	return {
		restUrl: cfg?.restUrl || '',
		nonce: cfg?.nonce || '',
		ajaxUrl: cfg?.ajaxUrl || '',
		ajaxNonce: cfg?.ajaxNonce || '',
		productId: Number( cfg?.productId || 0 ),
		strings: cfg?.strings || {},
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
	const { nonce } = getAdminConfig();
	if ( nonce && apiFetch.createNonceMiddleware ) {
		apiFetch.use( apiFetch.createNonceMiddleware( nonce ) );
	}
	middlewareReady = true;
}

/**
 * @param {string} path Path under offerkit/v1 (leading slash).
 * @return {string}
 */
function namespacePath( path ) {
	const suffix = path.startsWith( '/' ) ? path : `/${ path }`;
	return `/offerkit/v1${ suffix }`;
}

/**
 * @param {number} productId Product ID.
 * @return {Promise<{ productId: number, enabled: boolean, config: Object }>}
 */
export async function fetchBundle( productId ) {
	ensureApiMiddleware();
	return apiFetch( {
		path: namespacePath( `/bundles/${ productId }` ),
		method: 'GET',
	} );
}

/**
 * Persist bundle items via admin-ajax (free write path).
 *
 * @param {number} productId Product ID.
 * @param {Array}  items     Persistable items.
 * @return {Promise<{ productId: number, enabled: boolean, config: Object }>}
 */
export async function saveBundleItems( productId, items ) {
	const { ajaxUrl, ajaxNonce, strings } = getAdminConfig();
	if ( ! ajaxUrl || ! ajaxNonce ) {
		throw new Error( strings.saveError || 'Could not save bundle items.' );
	}

	const body = new FormData();
	body.append( 'action', 'offerkit_save_items' );
	body.append( 'nonce', ajaxNonce );
	body.append( 'product_id', String( productId ) );
	body.append( 'items', JSON.stringify( items || [] ) );

	const response = await fetch( ajaxUrl, {
		method: 'POST',
		body,
		credentials: 'same-origin',
	} );

	let json;
	try {
		json = await response.json();
	} catch ( err ) {
		throw new Error( strings.saveError || 'Could not save bundle items.' );
	}

	if ( ! response.ok || ! json?.success ) {
		const data = json?.data || {};
		const message =
			data.message || strings.saveError || 'Could not save bundle items.';
		const error = new Error( message );
		error.data = data;
		throw error;
	}

	return json.data;
}

/**
 * @deprecated Use saveBundleItems — free REST no longer accepts PUT/POST.
 * @param {number} productId Product ID.
 * @param {Object} body      Request body with items.
 * @return {Promise<Object>}
 */
export async function saveBundle( productId, body ) {
	const items = Array.isArray( body?.items ) ? body.items : [];
	return saveBundleItems( productId, items );
}

/**
 * @param {string} search Search term.
 * @return {Promise<{ products: Array }>}
 */
export async function searchProducts( search ) {
	ensureApiMiddleware();
	const q = encodeURIComponent( search || '' );
	return apiFetch( {
		path: namespacePath( `/products/search?search=${ q }` ),
		method: 'GET',
	} );
}
