/**
 * Create / Edit offer wizard shell.
 */

import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { Button, Notice, Spinner } from '@wordpress/components';
import { createEmptyDraft } from '../state';
import {
	fetchOffer,
	getOffersAdminConfig,
	replaceWizardEditUrl,
	saveOffer,
} from '../api';
import {
	canContinueFromStep,
	getContinueMessage,
	getDraftSaveBlocker,
	getPublishBlocker,
	getStepErrors,
} from '../validation';
import WizardHeader from './WizardHeader';
import WizardToast from './WizardToast';
import LivePreview from './LivePreview';
import ChooseOfferStep from './steps/ChooseOfferStep';
import ConfigureStep from './steps/ConfigureStep';
import StyleStep from './steps/StyleStep';
import ReviewStep from './steps/ReviewStep';

const STEPS = [
	{
		id: 1,
		title: 'Choose the offer',
		body: 'Pick a type and name your offer.',
	},
	{
		id: 2,
		title: 'Configure',
		body: 'Add products and set your rules.',
	},
	{
		id: 3,
		title: 'Style the widget',
		body: 'Pick a look and customize it.',
	},
	{
		id: 4,
		title: 'Review & publish',
		body: 'Check the summary, then save as draft or publish the offer.',
	},
];

const PUBLISH_REDIRECT_MS = 800;

/**
 * Stable-enough draft fingerprint for local dirty-state protection.
 *
 * @param {Object} draft Offer draft.
 * @return {string}
 */
function fingerprintDraft( draft ) {
	return JSON.stringify( draft || {} );
}

/**
 * Merge a fetched draft onto createEmptyDraft() defaults.
 *
 * @param {Object} data Server draft.
 * @return {Object}
 */
function hydrateDraft( data ) {
	const base = createEmptyDraft();
	const incoming = data && typeof data === 'object' ? data : {};
	const draft = {
		...base,
		...incoming,
		items: Array.isArray( incoming.items ) ? incoming.items : base.items,
		rules: {
			...base.rules,
			...( incoming.rules && typeof incoming.rules === 'object'
				? incoming.rules
				: {} ),
		},
		pricing: {
			...base.pricing,
			...( incoming.pricing && typeof incoming.pricing === 'object'
				? incoming.pricing
				: {} ),
		},
		display: {
			...base.display,
			...( incoming.display && typeof incoming.display === 'object'
				? incoming.display
				: {} ),
		},
		style: {
			...base.style,
			...( incoming.style && typeof incoming.style === 'object'
				? incoming.style
				: {} ),
			colors: {
				...( base.style?.colors || {} ),
				...( incoming.style?.colors &&
				typeof incoming.style.colors === 'object'
					? incoming.style.colors
					: {} ),
			},
		},
		productId: Number( incoming.productId || 0 ),
	};

	return draft;
}

/**
 * @param {Object}   props
 * @param {number}   props.offerId      Offer ID when editing (0 for create).
 * @param {Function} props.onBackToList Back to offers callback.
 * @return {JSX.Element}
 */
export default function Wizard( { offerId = 0, onBackToList } ) {
	const editing = Number( offerId ) > 0;
	const [ step, setStep ] = useState( 1 );
	const [ draft, setDraft ] = useState( () => {
		const empty = createEmptyDraft();
		if ( editing ) {
			empty.productId = Number( offerId );
		}
		return empty;
	} );
	const [ notice, setNotice ] = useState( null );
	const [ toast, setToast ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ loading, setLoading ] = useState( editing );
	const [ loadError, setLoadError ] = useState( null );
	const [ showStepErrors, setShowStepErrors ] = useState( false );
	const savedFingerprint = useRef( fingerprintDraft( draft ) );
	const isDirty = fingerprintDraft( draft ) !== savedFingerprint.current;

	const dismissToast = useCallback( () => {
		setToast( null );
	}, [] );

	useEffect( () => {
		if ( ! editing ) {
			return undefined;
		}

		let cancelled = false;
		setLoading( true );
		setLoadError( null );

		( async () => {
			try {
				const data = await fetchOffer( Number( offerId ) );
				if ( cancelled ) {
					return;
				}
				const hydrated = hydrateDraft( data );
				savedFingerprint.current = fingerprintDraft( hydrated );
				setDraft( hydrated );
				setLoading( false );
			} catch ( err ) {
				if ( cancelled ) {
					return;
				}
				const { strings } = getOffersAdminConfig();
				setLoadError(
					err?.message || strings.offerNotFound || 'Offer not found.'
				);
				setLoading( false );
			}
		} )();

		return () => {
			cancelled = true;
		};
	}, [ editing, offerId ] );

	useEffect( () => {
		setShowStepErrors( false );
		window.requestAnimationFrame( () => {
			document.getElementById( `bp-wizard-step-${ step }` )?.focus();
		} );
	}, [ step ] );

	useEffect( () => {
		if ( ! isDirty ) {
			return undefined;
		}
		const warnBeforeUnload = ( event ) => {
			event.preventDefault();
			event.returnValue = '';
		};
		window.addEventListener( 'beforeunload', warnBeforeUnload );
		return () => {
			window.removeEventListener( 'beforeunload', warnBeforeUnload );
		};
	}, [ isDirty ] );

	const current = STEPS.find( ( s ) => s.id === step ) || STEPS[ 0 ];
	const isFirst = step <= 1;
	const isLast = step >= STEPS.length;
	const canContinue = canContinueFromStep( draft, step );
	const stepErrors = showStepErrors ? getStepErrors( draft, step ) : {};
	const continueHint =
		showStepErrors && ! canContinue
			? getContinueMessage( draft, step )
			: null;

	/**
	 * @param {'draft'|'publish'} mode Save mode.
	 */
	const handleSave = async ( mode ) => {
		if ( mode === 'draft' ) {
			const blocker = getDraftSaveBlocker( draft );
			if ( blocker ) {
				setStep( blocker.step );
				setShowStepErrors( true );
				const errorToast = {
					status: 'error',
					message: blocker.message,
				};
				if ( editing ) {
					setToast( errorToast );
					setNotice( null );
				} else {
					setNotice( errorToast );
				}
				return;
			}
		}

		if ( mode === 'publish' ) {
			const blocker = getPublishBlocker( draft );
			if ( blocker ) {
				setStep( blocker.step );
				setShowStepErrors( true );
				const errorToast = {
					status: 'error',
					message: blocker.message,
				};
				if ( editing ) {
					setToast( errorToast );
					setNotice( null );
				} else {
					setNotice( errorToast );
				}
				return;
			}
		}

		setSaving( true );
		setNotice( null );
		setToast( null );
		try {
			const data = await saveOffer( draft, mode );
			const savedDraft = {
				...draft,
				productId: data.productId,
				status: data.status === 'publish' ? 'published' : 'draft',
			};
			savedFingerprint.current = fingerprintDraft( savedDraft );
			setDraft( savedDraft );
			replaceWizardEditUrl( data.productId );

			if ( mode === 'publish' ) {
				const { strings } = getOffersAdminConfig();
				setToast( {
					status: 'success',
					message: editing
						? strings.applySuccess || 'Your offer changes are live.'
						: strings.publishSuccess ||
						  'Offer published successfully.',
				} );
				if ( ! editing ) {
					if ( onBackToList ) {
						window.setTimeout( () => {
							onBackToList();
						}, PUBLISH_REDIRECT_MS );
					}
				}
			} else {
				setToast( {
					status: 'success',
					message: 'Draft saved.',
				} );
			}
		} catch ( err ) {
			const data = err?.data || {};
			if ( data.step ) {
				setStep( Number( data.step ) );
				setShowStepErrors( true );
			}
			const errorToast = {
				status: 'error',
				message: err?.message || 'Could not save the offer.',
			};
			if ( editing ) {
				setToast( errorToast );
			} else {
				setNotice( errorToast );
			}
		} finally {
			setSaving( false );
		}
	};

	const handleBackToList = () => {
		if (
			isDirty &&
			! window.confirm(
				'You have unsaved changes. Leave this offer without saving?'
			)
		) {
			return;
		}
		onBackToList?.();
	};

	const goNext = () => {
		if ( ! canContinue ) {
			setShowStepErrors( true );
			return;
		}
		setShowStepErrors( false );
		setStep( ( s ) => Math.min( STEPS.length, s + 1 ) );
	};

	if ( loading ) {
		const { strings } = getOffersAdminConfig();
		return (
			<div className="bp-offers-wizard bp-offers-wizard--loading">
				<Spinner />
				<span>{ strings.loading || 'Loading…' }</span>
			</div>
		);
	}

	if ( loadError ) {
		return (
			<div className="bp-offers-wizard">
				<Notice status="error" isDismissible={ false }>
					{ loadError }
				</Notice>
			</div>
		);
	}

	return (
		<div className="bp-offers-wizard">
			<WizardHeader
				editing={ editing }
				status={ draft.status === 'published' ? 'published' : 'draft' }
				canPublish={
					! saving &&
					! getPublishBlocker( draft ) &&
					( editing || step === 4 )
				}
				onSaveDraft={ () => handleSave( 'draft' ) }
				onPublish={ () => handleSave( 'publish' ) }
				onBack={ handleBackToList }
				saving={ saving }
			/>

			{ notice && ! editing && (
				<Notice
					status={ notice.status }
					isDismissible
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }

			{ toast && (
				<WizardToast
					status={ toast.status }
					message={ toast.message }
					onDismiss={ dismissToast }
				/>
			) }

			<div className="bp-offers-wizard__body">
				<div className="bp-offers-wizard__main">
					<nav
						className="bp-offers-wizard__steps"
						aria-label="Wizard steps"
					>
						<ol>
							{ STEPS.map( ( s ) => {
								const canJump =
									s.id === step ||
									s.id < step ||
									Number( offerId ) > 0 ||
									s.id === 1;
								return (
									<li
										key={ s.id }
										className={ [
											'bp-offers-wizard__step-tab',
											s.id === step ? 'is-active' : '',
											s.id < step ? 'is-complete' : '',
											canJump ? 'is-clickable' : '',
										]
											.filter( Boolean )
											.join( ' ' ) }
									>
										<button
											type="button"
											disabled={ ! canJump || saving }
											onClick={ () => {
												if ( canJump ) {
													setStep( s.id );
												}
											} }
										>
											<span className="bp-offers-wizard__step-num">
												{ s.id }
											</span>
											<span className="bp-offers-wizard__step-label">
												{ s.title }
											</span>
										</button>
									</li>
								);
							} ) }
						</ol>
					</nav>

					<section
						className="bp-offers-wizard__panel"
						aria-labelledby={ `bp-wizard-step-${ current.id }` }
					>
						<h2
							id={ `bp-wizard-step-${ current.id }` }
							tabIndex="-1"
						>
							Step { current.id }: { current.title }
						</h2>
						<p>{ current.body }</p>
						{ step === 1 && (
							<ChooseOfferStep
								draft={ draft }
								setDraft={ setDraft }
								errors={ stepErrors }
								editing={ editing }
							/>
						) }
						{ step === 2 && (
							<ConfigureStep
								draft={ draft }
								setDraft={ setDraft }
								errors={ stepErrors }
							/>
						) }
						{ step === 3 && (
							<StyleStep draft={ draft } setDraft={ setDraft } />
						) }
						{ step === 4 && <ReviewStep draft={ draft } /> }
					</section>

					{ continueHint && (
						<div
							className="bp-offers-wizard__validation"
							role="alert"
						>
							{ continueHint }
						</div>
					) }

					<div className="bp-offers-wizard__nav">
						<Button
							variant="tertiary"
							disabled={ isFirst || saving }
							onClick={ () =>
								setStep( ( s ) => Math.max( 1, s - 1 ) )
							}
						>
							Back
						</Button>
						{ ! isLast && (
							<Button
								variant="primary"
								disabled={ saving }
								className={
									! canContinue
										? 'is-validation-blocked'
										: undefined
								}
								onClick={ goNext }
								aria-disabled={ ! canContinue }
							>
								Continue
							</Button>
						) }
					</div>
				</div>

				<div className="bp-offers-wizard__aside">
					<LivePreview draft={ draft } />
				</div>
			</div>
		</div>
	);
}
