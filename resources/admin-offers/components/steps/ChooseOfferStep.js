/**
 * Wizard step 1 — choose offer type, offer name, and product-page label.
 */

import { Button, TextControl } from '@wordpress/components';
import { Sparkles } from 'lucide-react';
import { getOffersAdminConfig } from '../../api';
import { defaultLabelForType, isDefaultLabel } from '../../offerLabels';
import { getChooseOfferErrors } from '../../validation';

/**
 * @param {Object} draft
 * @return {boolean}
 */
export function canContinueFromChooseOffer( draft ) {
	return Object.keys( getChooseOfferErrors( draft ) ).length === 0;
}

/**
 * @param {Object}   props
 * @param {Object}   props.draft
 * @param {Function} props.setDraft
 * @param {Object}   [props.errors]  Field errors to display.
 * @param {boolean}  [props.editing] Whether this is an existing offer.
 */
export default function ChooseOfferStep( {
	draft,
	setDraft,
	errors = {},
	editing = false,
} ) {
	const { types, upgradeUrl, strings } = getOffersAdminConfig();
	const upgradeLabel = strings.upgrade || 'Upgrade';
	const upgradeHref = upgradeUrl;

	const visibleTypes = ( Array.isArray( types ) ? types : [] ).filter(
		( type ) => type?.id && ( type.id === 'fixed' || type.locked )
	);

	const selectType = ( type ) => {
		if ( editing || ! type || type.locked ) {
			return;
		}
		setDraft( ( prev ) => {
			const pricing = { ...( prev.pricing || {} ) };
			let label = prev.label;

			if ( isDefaultLabel( label ) ) {
				label = defaultLabelForType( type.id );
			}

			return {
				...prev,
				kind: type.kind || 'kit',
				typeId: type.id,
				label,
				pricing,
			};
		} );
	};

	return (
		<div className="bp-choose-offer">
			<div className="bp-choose-offer__fields">
				<TextControl
					label="Offer name"
					value={ draft.name || '' }
					onChange={ ( value ) =>
						setDraft( ( prev ) => ( {
							...prev,
							name: value,
						} ) )
					}
					help={
						errors.name
							? undefined
							: 'Shown in your admin list and at checkout.'
					}
					className={ errors.name ? 'has-error' : undefined }
					__nextHasNoMarginBottom
					__next40pxDefaultSize
				/>
				{ errors.name ? (
					<p className="bp-field-error" role="alert">
						{ errors.name }
					</p>
				) : null }
				<TextControl
					label="Product-page label"
					value={ draft.label || '' }
					onChange={ ( value ) =>
						setDraft( ( prev ) => ( {
							...prev,
							label: value,
						} ) )
					}
					help="Shown above the offer on your product page."
					__nextHasNoMarginBottom
					__next40pxDefaultSize
				/>
			</div>

			<div className="bp-choose-offer__group">
				<h3 className="bp-choose-offer__group-title">
					Choose how you want to sell
				</h3>
				{ editing ? (
					<p className="bp-choose-offer__group-sub">
						Type can’t be changed after creation.
					</p>
				) : null }
				<div className="bp-choose-offer__grid" role="list">
					{ visibleTypes.map( ( type ) => {
						const selected = draft.typeId === type.id;
						const disabled = editing || type.locked;
						const className = [
							'bp-choose-offer__card',
							selected ? 'is-selected' : '',
							type.locked ? 'is-locked' : '',
							editing ? 'is-edit-locked' : '',
						]
							.filter( Boolean )
							.join( ' ' );

						return (
							<div
								key={ type.id }
								className={ className }
								role="listitem"
							>
								<button
									type="button"
									className="bp-choose-offer__card-btn"
									disabled={ disabled }
									aria-pressed={ selected }
									onClick={ () => selectType( type ) }
								>
									<span className="bp-choose-offer__card-top">
										<span className="bp-choose-offer__card-label">
											{ type.label }
										</span>
										{ type.locked ? (
											<span className="bp-choose-offer__pro-badge">
												Pro
											</span>
										) : null }
									</span>
									{ type.description ? (
										<span className="bp-choose-offer__card-desc">
											{ type.description }
										</span>
									) : null }
									{ selected ? (
										<span
											className="bp-choose-offer__card-check"
											aria-hidden="true"
										>
											✓
										</span>
									) : null }
								</button>
								{ ! editing && type.locked && upgradeHref ? (
									<div className="bp-choose-offer__card-actions">
										<Button
											variant="secondary"
											href={ upgradeHref }
											target="_blank"
											rel="noreferrer noopener"
											className="bp-choose-offer__upgrade"
										>
											{ upgradeLabel }
										</Button>
									</div>
								) : null }
							</div>
						);
					} ) }
				</div>

				{ ! editing && upgradeHref ? (
					<aside className="bp-choose-offer__upsell">
						<span
							className="bp-choose-offer__upsell-icon"
							aria-hidden="true"
						>
							<Sparkles size={ 18 } strokeWidth={ 2.2 } />
						</span>
						<div className="bp-choose-offer__upsell-copy">
							<strong>Need more ways to sell?</strong>
							<span>
								Unlock volume discounts and product-page offers
								with Pro.
							</span>
						</div>
						<Button
							variant="secondary"
							href={ upgradeHref }
							target="_blank"
							rel="noreferrer noopener"
							className="bp-choose-offer__upsell-action"
						>
							Explore Pro
						</Button>
					</aside>
				) : null }
			</div>

			{ errors.typeId ? (
				<p className="bp-field-error" role="alert">
					{ errors.typeId }
				</p>
			) : null }
		</div>
	);
}
