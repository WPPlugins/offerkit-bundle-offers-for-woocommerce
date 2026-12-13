/**
 * Wizard step 4 — review summary before publish.
 */

import { previewProduct } from '../../catalog';
import { PRESETS } from '../../presets';
import { getPublishBlocker as getPublishBlockerFromValidation } from '../../validation';

const PRICING_LABELS = {
	percentage: 'Percentage off',
	fixed_discount: 'Fixed amount off',
	component_sum: 'Sum of components',
};

/**
 * Client-side publish checklist. Returns a blocker pointing at the owning step,
 * or null when publish may proceed.
 *
 * @param {Object} draft Wizard draft.
 * @return {{ step: number, message: string, field?: string }|null}
 */
export function getPublishBlocker( draft ) {
	return getPublishBlockerFromValidation( draft );
}

/**
 * @param {Object} pricing Pricing config.
 * @return {string}
 */
function formatPricing( pricing ) {
	const method = pricing?.method || 'percentage';
	const label = PRICING_LABELS[ method ] || method;
	const value = Number( pricing?.discountValue );

	if ( method === 'percentage' && Number.isFinite( value ) ) {
		return `${ label } (${ value }%)`;
	}
	if ( method === 'fixed_discount' && Number.isFinite( value ) ) {
		return `${ label } (${ value })`;
	}
	return label;
}

/**
 * @param {Object} props
 * @param {Object} props.draft Wizard draft.
 * @return {JSX.Element}
 */
export default function ReviewStep( { draft } ) {
	const items = Array.isArray( draft.items ) ? draft.items : [];
	const presetId = draft.style?.preset || '';
	const preset = PRESETS.find( ( p ) => p.id === presetId ) || null;
	const presetLabel = preset?.title || ( presetId ? presetId : 'Custom' );

	return (
		<div className="bp-review-step">
			<dl className="bp-review-step__summary">
				<div className="bp-review-step__row">
					<dt>Offer name</dt>
					<dd>{ draft.name?.trim() || '—' }</dd>
				</div>
				{ draft.label?.trim() &&
					draft.label.trim() !== draft.name?.trim() && (
						<div className="bp-review-step__row">
							<dt>Product-page label</dt>
							<dd>{ draft.label.trim() }</dd>
						</div>
					) }
				<div className="bp-review-step__row">
					<dt>Products</dt>
					<dd>
						{ items.length === 0 ? (
							'None yet'
						) : (
							<ul className="bp-review-step__items">
								{ items.map( ( item ) => (
									<li key={ item.id }>
										{ item._meta?.image && (
											<img
												src={ item._meta.image }
												alt=""
												width="44"
												height="44"
											/>
										) }
										<div>
											<strong>
												{ item._meta?.name ||
													'Product #' +
														item.productId }
											</strong>
											<div className="bp-review-step__muted">
												{ [
													item.customerAdjustable
														? 'Quantity ' +
														  item.minimumQuantity +
														  '–' +
														  ( item.maximumQuantity ||
																'∞' )
														: 'Quantity ' +
														  item.defaultQuantity,
													item.shopperChoosesVariation &&
														'Shopper chooses variation',
													previewProduct( item )
														.stock_status ===
														'outofstock' &&
														'Out of stock',
												]
													.filter( Boolean )
													.join( ' · ' ) }
											</div>
										</div>
									</li>
								) ) }
							</ul>
						) }
					</dd>
				</div>
				{ draft.typeId === 'fixed' && (
					<div className="bp-review-step__row">
						<dt>Shows on</dt>
						<dd>
							Each selected product page ({ items.length }{ ' ' }
							{ items.length === 1 ? 'product' : 'products' })
						</dd>
					</div>
				) }
				<div className="bp-review-step__row">
					<dt>Pricing</dt>
					<dd>{ formatPricing( draft.pricing ) }</dd>
				</div>
				<div className="bp-review-step__row">
					<dt>Style preset</dt>
					<dd>{ presetLabel }</dd>
				</div>
			</dl>
			<p className="bp-review-step__help">
				{ draft.status === 'published'
					? 'Apply changes to update this bundle on your store.'
					: 'Save a draft to finish later, or publish when you’re ready.' }
			</p>
		</div>
	);
}
