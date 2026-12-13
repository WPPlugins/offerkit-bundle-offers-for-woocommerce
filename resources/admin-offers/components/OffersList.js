/**
 * Free fixed-bundle offers list.
 */

import { useEffect, useState } from '@wordpress/element';
import {
	Button,
	Modal,
	Notice,
	Spinner,
	ToggleControl,
} from '@wordpress/components';
import { AlertTriangle, Package, Trash2 } from 'lucide-react';
import {
	deleteOffer,
	fetchOffers,
	getOffersAdminConfig,
	toggleOfferEnabled,
} from '../api';
import { isActivationLocked } from '../offerState';

/**
 * @param {string} modified
 * @return {string}
 */
function formatModified( modified ) {
	if ( ! modified ) {
		return '—';
	}
	const date = new Date( modified.replace( ' ', 'T' ) );
	return Number.isNaN( date.getTime() ) ? modified : date.toLocaleString();
}

/**
 * @param {Object}   props
 * @param {Object}   props.offer
 * @param {boolean}  props.busy
 * @param {Function} props.onClose
 * @param {Function} props.onConfirm
 * @return {JSX.Element}
 */
function DeleteOfferModal( { offer, busy, onClose, onConfirm } ) {
	const name = offer?.name || `(Untitled #${ offer?.id })`;
	return (
		<Modal
			title="Delete this offer?"
			onRequestClose={ busy ? () => {} : onClose }
			isDismissible={ ! busy }
			className="bp-delete-offer-modal"
			shouldCloseOnClickOutside={ ! busy }
			shouldCloseOnEsc={ ! busy }
		>
			<div className="bp-delete-offer-modal__inner">
				<div className="bp-delete-offer-modal__icon" aria-hidden="true">
					<AlertTriangle size={ 22 } strokeWidth={ 2.25 } />
				</div>
				<p className="bp-delete-offer-modal__lead">
					This permanently removes the offer from OfferKit and linked
					product pages. <strong>{ name }</strong>{ ' ' }
					<span className="bp-delete-offer-modal__type">
						(Bundle)
					</span>
					.
				</p>
				<div className="bp-delete-offer-modal__actions">
					<Button
						variant="tertiary"
						onClick={ onClose }
						disabled={ busy }
					>
						Cancel
					</Button>
					<Button
						variant="primary"
						isDestructive
						className="bp-delete-offer-modal__confirm"
						isBusy={ busy }
						disabled={ busy }
						onClick={ onConfirm }
					>
						<span className="bp-delete-offer-modal__confirm-inner">
							{ ! busy ? (
								<Trash2
									size={ 15 }
									strokeWidth={ 2.25 }
									aria-hidden="true"
								/>
							) : null }
							{ busy ? 'Deleting…' : 'Delete offer' }
						</span>
					</Button>
				</div>
			</div>
		</Modal>
	);
}

/**
 * @param {Object}   props
 * @param {Function} [props.onCreate]
 * @param {Function} [props.onEdit]
 * @return {JSX.Element}
 */
export default function OffersList( { onCreate, onEdit } ) {
	const { strings } = getOffersAdminConfig();
	const [ offers, setOffers ] = useState( [] );
	const [ attempt, setAttempt ] = useState( 0 );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const [ toggling, setToggling ] = useState( {} );
	const [ pendingDelete, setPendingDelete ] = useState( null );
	const [ deleting, setDeleting ] = useState( false );

	const refresh = async () => {
		const data = await fetchOffers();
		setOffers(
			( Array.isArray( data?.offers ) ? data.offers : [] ).filter(
				( offer ) => offer?.typeId === 'fixed'
			)
		);
	};

	useEffect( () => {
		let cancelled = false;
		( async () => {
			try {
				const data = await fetchOffers();
				if ( ! cancelled ) {
					setOffers(
						( Array.isArray( data?.offers )
							? data.offers
							: []
						).filter( ( offer ) => offer?.typeId === 'fixed' )
					);
				}
			} catch ( requestError ) {
				if ( ! cancelled ) {
					setError(
						requestError?.message ||
							strings.loadError ||
							'Could not load bundles.'
					);
				}
			} finally {
				if ( ! cancelled ) {
					setLoading( false );
				}
			}
		} )();
		return () => {
			cancelled = true;
		};
	}, [ strings.loadError, attempt ] );

	const onToggle = async ( offer, enabled ) => {
		setToggling( ( previous ) => ( { ...previous, [ offer.id ]: true } ) );
		try {
			await toggleOfferEnabled( offer.id, enabled );
			await refresh();
		} catch ( requestError ) {
			setError( requestError?.message || 'Could not update bundle.' );
		} finally {
			setToggling( ( previous ) => ( {
				...previous,
				[ offer.id ]: false,
			} ) );
		}
	};

	const confirmDelete = async () => {
		if ( ! pendingDelete ) {
			return;
		}
		setDeleting( true );
		try {
			await deleteOffer( pendingDelete.id );
			setOffers( ( previous ) =>
				previous.filter( ( offer ) => offer.id !== pendingDelete.id )
			);
		} catch ( requestError ) {
			setError( requestError?.message || 'Could not delete bundle.' );
		} finally {
			setDeleting( false );
			setPendingDelete( null );
		}
	};

	return (
		<div className="bp-offers-list">
			<header className="bp-offers-list__header">
				<div>
					<h2>{ strings.offersTitle || 'Your bundles' }</h2>
					<p className="bp-offers-list__subtitle">
						Enable, edit, or delete fixed product bundles.
					</p>
				</div>
				{ onCreate ? (
					<Button variant="primary" onClick={ onCreate }>
						{ strings.createOffer || 'Create bundle' }
					</Button>
				) : null }
			</header>

			{ error ? (
				<Notice
					status="error"
					isDismissible={ offers.length > 0 }
					onRemove={ () => setError( '' ) }
					actions={
						offers.length
							? []
							: [
									{
										label: 'Try again',
										onClick: () => {
											setLoading( true );
											setError( '' );
											setAttempt( attempt + 1 );
										},
									},
							  ]
					}
				>
					{ error }
				</Notice>
			) : null }
			{ loading ? (
				<div className="bp-offers-list__loading">
					<Spinner /> Loading…
				</div>
			) : null }
			{ ! loading && ! error && offers.length === 0 ? (
				<div className="bp-offers-list__empty">
					<h2>{ strings.emptyTitle || 'No bundles yet' }</h2>
					<p>
						{ strings.emptyBody ||
							'Create your first product bundle.' }
					</p>
					{ onCreate ? (
						<Button variant="primary" onClick={ onCreate }>
							Create bundle
						</Button>
					) : null }
				</div>
			) : null }

			{ ! loading && offers.length > 0 ? (
				<div className="bp-offers-list__card">
					<table className="bp-offers-list__table">
						<thead>
							<tr>
								<th
									scope="col"
									className="bp-offers-list__col-icon"
								>
									<span className="screen-reader-text">
										Type icon
									</span>
								</th>
								<th>Name</th>
								<th>Type</th>
								<th>Orders</th>
								<th>Updated</th>
								<th>Live</th>
								<th>
									<span className="screen-reader-text">
										Actions
									</span>
								</th>
							</tr>
						</thead>
						<tbody>
							{ offers.map( ( offer ) => {
								const activationLocked =
									isActivationLocked( offer );
								return (
									<tr key={ offer.id }>
										<td className="bp-offers-list__icon-cell">
											<span
												className="bp-offers-list__type-icon"
												style={ {
													background:
														'linear-gradient(135deg, #0ea5e9 0%, #2563eb 100%)',
												} }
												aria-hidden="true"
											>
												<Package
													size={ 16 }
													strokeWidth={ 2.25 }
												/>
											</span>
										</td>
										<td className="bp-offers-list__name">
											{ offer.name ||
												`(Untitled #${ offer.id })` }
											{ offer.permalink &&
											offer.status === 'published' ? (
												<a
													className="bp-offers-list__view"
													href={ offer.permalink }
													target="_blank"
													rel="noreferrer"
												>
													View
												</a>
											) : null }
										</td>
										<td>
											<span className="bp-offers-list__type-label">
												Bundle
											</span>
										</td>
										<td>{ offer.orderCount ?? 0 }</td>
										<td>
											{ formatModified( offer.modified ) }
										</td>
										<td>
											{ activationLocked ? (
												<span
													className="bp-offers-list__incomplete-live"
													title="Open Edit and finish configuring this bundle before making it live."
												>
													Finish setup
												</span>
											) : (
												<ToggleControl
													label={
														offer.enabled
															? 'On'
															: 'Off'
													}
													checked={ Boolean(
														offer.enabled
													) }
													disabled={ Boolean(
														toggling[ offer.id ]
													) }
													onChange={ ( enabled ) =>
														onToggle(
															offer,
															enabled
														)
													}
													__nextHasNoMarginBottom
												/>
											) }
										</td>
										<td className="bp-offers-list__actions">
											{ onEdit ? (
												<Button
													variant="secondary"
													size="compact"
													onClick={ () =>
														onEdit( offer.id )
													}
												>
													Edit
												</Button>
											) : null }
											<Button
												variant="tertiary"
												size="compact"
												className="bp-offers-list__delete"
												onClick={ () =>
													setPendingDelete( offer )
												}
											>
												Delete
											</Button>
										</td>
									</tr>
								);
							} ) }
						</tbody>
					</table>
				</div>
			) : null }

			{ pendingDelete ? (
				<DeleteOfferModal
					offer={ pendingDelete }
					busy={ deleting }
					onClose={ () => setPendingDelete( null ) }
					onConfirm={ confirmDelete }
				/>
			) : null }
		</div>
	);
}
