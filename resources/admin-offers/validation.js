import { bundleProblem } from './catalog';
/**
 * Free fixed-bundle wizard validation.
 */

import { getOffersAdminConfig } from './api';

/**
 * @param {Object} draft
 * @return {{ name?: string, typeId?: string }}
 */
export function getChooseOfferErrors( draft ) {
	const errors = {};
	const name = draft?.name ? String( draft.name ).trim() : '';
	if ( ! name ) {
		errors.name = 'Enter an offer name.';
	}

	const typeId = draft?.typeId ? String( draft.typeId ) : '';
	const { types } = getOffersAdminConfig();
	const match = ( types || [] ).find( ( type ) => type?.id === typeId );
	if ( typeId !== 'fixed' || ! match || match.locked ) {
		errors.typeId = 'Choose Bundle to continue.';
	}

	return errors;
}

/**
 * @param {Object} draft
 * @return {{ items?: string }}
 */
export function getConfigureErrors( draft ) {
	const items = Array.isArray( draft?.items ) ? draft.items : [];
	if ( items.length === 0 ) {
		return { items: 'Add at least two products to this bundle.' };
	}
	if ( items.length === 1 ) {
		return { items: 'Add one more product — a bundle needs at least two.' };
	}
	const problem = bundleProblem( items );
	return problem ? { items: problem } : {};
}

/**
 * @param {Object} draft
 * @param {number} step
 * @return {Record<string, string>}
 */
export function getStepErrors( draft, step ) {
	if ( step === 1 ) {
		return getChooseOfferErrors( draft );
	}
	if ( step === 2 ) {
		return getConfigureErrors( draft );
	}
	return {};
}

/**
 * @param {Object} draft
 * @param {number} step
 * @return {boolean}
 */
export function canContinueFromStep( draft, step ) {
	return Object.keys( getStepErrors( draft, step ) ).length === 0;
}

/**
 * @param {Object} draft
 * @param {number} step
 * @return {string|null}
 */
export function getContinueMessage( draft, step ) {
	const errors = getStepErrors( draft, step );
	const first = Object.keys( errors )[ 0 ];
	return first ? errors[ first ] : null;
}

/**
 * @param {Object} draft
 * @return {string[]}
 */
export function getPreviewHints( draft ) {
	const hints = [];
	const items = Array.isArray( draft?.items ) ? draft.items : [];
	if ( items.length === 0 ) {
		hints.push( 'Add at least two products to build this bundle.' );
	} else if ( items.length === 1 ) {
		hints.push(
			'Add one more product — a bundle needs at least two products.'
		);
	}
	if ( ! String( draft?.name || '' ).trim() ) {
		hints.push( 'Give this offer a name before publishing.' );
	}
	return hints;
}

/**
 * @param {Object} draft
 * @return {{ step: number, message: string, field?: string }|null}
 */
export function getPublishBlocker( draft ) {
	const choose = getChooseOfferErrors( draft );
	if ( choose.name ) {
		return { step: 1, message: choose.name, field: 'name' };
	}
	if ( choose.typeId ) {
		return { step: 1, message: choose.typeId, field: 'typeId' };
	}
	const configure = getConfigureErrors( draft );
	if ( configure.items ) {
		return { step: 2, message: configure.items, field: 'items' };
	}
	return null;
}

/**
 * Fixed bundles may be saved as incomplete drafts.
 *
 * @return {null}
 */
export function getDraftSaveBlocker() {
	return null;
}
