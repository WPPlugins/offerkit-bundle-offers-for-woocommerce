/**
 * OfferKit admin (free) — product item builder.
 */

import { createRoot, render } from '@wordpress/element';
import './index.scss';
import App from './components/App';

/**
 * Mount the builder on #offerkit-admin-app.
 */
function mount() {
	const rootEl = document.getElementById( 'offerkit-admin-app' );
	if ( ! rootEl ) {
		return;
	}

	if ( typeof createRoot === 'function' ) {
		createRoot( rootEl ).render( <App /> );
		return;
	}

	// WP 6.1 and earlier.
	render( <App />, rootEl );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', mount );
} else {
	mount();
}
