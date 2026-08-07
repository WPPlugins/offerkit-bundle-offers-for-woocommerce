/**
 * OfferKit unified admin app.
 */

import { createRoot, render } from '@wordpress/element';
import App from './App';
import './index.scss';

/**
 * Mount on #offerkit-admin-app.
 */
function mount() {
	const el = document.getElementById( 'offerkit-admin-app' );
	if ( ! el ) {
		return;
	}

	const tab = el.dataset.tab || 'home';
	const view = el.dataset.view || 'list';
	const offerId = Number( el.dataset.offerId || 0 );

	if ( typeof createRoot === 'function' ) {
		createRoot( el ).render(
			<App tab={ tab } view={ view } offerId={ offerId } />
		);
		return;
	}

	render( <App tab={ tab } view={ view } offerId={ offerId } />, el );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', mount );
} else {
	mount();
}
