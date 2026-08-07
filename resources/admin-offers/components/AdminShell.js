/**
 * Unified OfferKit admin shell — in-page navigation.
 */

import { Suspense, useCallback, useEffect } from '@wordpress/element';
import offerkitIcon from '../offerkit-icon.png';
import Wizard from './Wizard';
import HomePanel from './panels/HomePanel';
import ToolsPanel from './panels/ToolsPanel';
import SettingsPanel from './panels/SettingsPanel';
import UpgradePanel from './panels/UpgradePanel';

const BASE_TABS = [
	{ id: 'home', label: 'Overview' },
	{ id: 'tools', label: 'Tools' },
	{ id: 'settings', label: 'Settings' },
	{ id: 'upgrade', label: 'Plans' },
];

/**
 * OfferKit brand icon.
 */
function BrandMark() {
	return (
		<img
			className="bp-admin__mark"
			src={ offerkitIcon }
			alt=""
			aria-hidden="true"
		/>
	);
}

/**
 * Accessible fallback shown while a route-specific chunk loads.
 */
function RouteLoading() {
	return (
		<p className="bp-admin__loading" role="status">
			Loading…
		</p>
	);
}

/**
 * Resolve legacy and plan-gated tab names without changing the URL.
 *
 * @param {string} tab
 * @return {string} Tab to render.
 */
function resolveEffectiveTab( tab ) {
	if ( tab === 'csv' ) {
		return 'tools';
	}
	if ( tab === 'pro-analytics' || tab === 'analytics' ) {
		return 'home';
	}
	return tab;
}

/**
 * @param {Object}                                                            props
 * @param {string}                                                            props.tab
 * @param {string}                                                            props.view
 * @param {number}                                                            props.offerId
 * @param {(next: { tab?: string, view?: string, offerId?: number }) => void} props.onNavigate
 */
export default function AdminShell( { tab, view, offerId, onNavigate } ) {
	// Legacy deep-links: CSV → Tools, Analytics → Overview in Free.
	useEffect( () => {
		if ( tab === 'csv' ) {
			onNavigate( { tab: 'tools', view: 'list', offerId: 0 } );
			return;
		}
		if ( tab === 'pro-analytics' || tab === 'analytics' ) {
			onNavigate( { tab: 'home', view: 'list', offerId: 0 } );
		}
	}, [ tab, onNavigate ] );

	const setTab = useCallback(
		( nextTab ) => {
			onNavigate( { tab: nextTab, view: 'list', offerId: 0 } );
		},
		[ onNavigate ]
	);

	const wizardMode =
		( tab === 'home' || tab === 'offers' ) &&
		( view === 'create' || view === 'edit' );

	const effectiveTab = resolveEffectiveTab( tab );

	return (
		<div className={ `bp-admin${ wizardMode ? ' bp-admin--wizard' : '' }` }>
			<header className="bp-admin__header">
				<div className="bp-admin__brand">
					<div className="bp-admin__brand-row">
						<BrandMark />
						<h1>OfferKit</h1>
					</div>
					{ ! wizardMode && (
						<p className="bp-admin__tagline">
							Create bundles, style the storefront widget, and
							track sales.
						</p>
					) }
				</div>
			</header>

			{ ! wizardMode && (
				<nav className="bp-admin__nav" aria-label="OfferKit sections">
					{ BASE_TABS.map( ( item ) => (
						<button
							key={ item.id }
							type="button"
							className={
								'bp-admin__nav-item' +
								( effectiveTab === item.id ? ' is-active' : '' )
							}
							onClick={ () => setTab( item.id ) }
						>
							{ item.label }
						</button>
					) ) }
				</nav>
			) }

			<div className="bp-admin__body">
				<Suspense fallback={ <RouteLoading /> }>
					{ effectiveTab === 'home' && ! wizardMode && (
						<HomePanel
							onCreateOffer={ () =>
								onNavigate( {
									tab: 'home',
									view: 'create',
									offerId: 0,
								} )
							}
							onEditOffer={ ( id ) =>
								onNavigate( {
									tab: 'home',
									view: 'edit',
									offerId: id,
								} )
							}
						/>
					) }
					{ wizardMode && (
						<div className="bp-offers bp-offers--wizard">
							<Wizard
								offerId={ offerId }
								onBackToList={ () =>
									onNavigate( {
										tab: 'home',
										view: 'list',
										offerId: 0,
									} )
								}
							/>
						</div>
					) }
					{ effectiveTab === 'tools' && <ToolsPanel /> }
					{ effectiveTab === 'settings' && <SettingsPanel /> }
					{ effectiveTab === 'upgrade' && <UpgradePanel /> }
				</Suspense>
			</div>
		</div>
	);
}
