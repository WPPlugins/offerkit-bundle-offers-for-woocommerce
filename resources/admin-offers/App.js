/**
 * OfferKit unified admin app root.
 */

import { useCallback, useState } from '@wordpress/element';
import AdminShell from './components/AdminShell';

/**
 * Sync tab/view/id into the browser URL (no full reload).
 *
 * @param {{ tab: string, view: string, offerId: number }} state
 */
function syncUrl( state ) {
	if ( typeof window === 'undefined' ) {
		return;
	}
	const url = new URL( window.location.href );
	url.searchParams.set( 'page', 'offerkit' );
	url.searchParams.set( 'tab', state.tab || 'home' );

	if (
		( state.tab === 'home' || state.tab === 'offers' ) &&
		state.view === 'create'
	) {
		url.searchParams.set( 'tab', 'home' );
		url.searchParams.set( 'action', 'create' );
		url.searchParams.delete( 'id' );
	} else if (
		( state.tab === 'home' || state.tab === 'offers' ) &&
		state.view === 'edit' &&
		state.offerId
	) {
		url.searchParams.set( 'tab', 'home' );
		url.searchParams.set( 'action', 'edit' );
		url.searchParams.set( 'id', String( state.offerId ) );
	} else {
		url.searchParams.delete( 'action' );
		url.searchParams.delete( 'id' );
	}

	window.history.replaceState( {}, '', url.toString() );
}

/**
 * @param {Object} props
 * @param {string} props.tab
 * @param {string} props.view
 * @param {number} props.offerId
 */
export default function App( {
	tab: initialTab,
	view: initialView,
	offerId: initialOfferId,
} ) {
	const [ nav, setNav ] = useState( () => ( {
		tab: initialTab || 'home',
		view: initialView || 'list',
		offerId: Number( initialOfferId ) || 0,
	} ) );

	const onNavigate = useCallback( ( patch ) => {
		setNav( ( prev ) => {
			const next = {
				tab: patch.tab ?? prev.tab,
				view: patch.view ?? prev.view,
				offerId:
					typeof patch.offerId === 'number'
						? patch.offerId
						: prev.offerId,
			};
			syncUrl( next );
			return next;
		} );
	}, [] );

	return (
		<AdminShell
			tab={ nav.tab }
			view={ nav.view }
			offerId={ nav.offerId }
			onNavigate={ onNavigate }
		/>
	);
}
