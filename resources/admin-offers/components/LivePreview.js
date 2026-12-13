import { previewProduct } from '../catalog';
/**
 * Polished fixed-bundle preview for the Free offer wizard.
 */

import { useState } from '@wordpress/element';
import { AlertCircle } from 'lucide-react';
import { DEFAULT_COLORS } from '../presets';
import { defaultLabelForType } from '../offerLabels';
import { getPreviewHints } from '../validation';

function itemUnitAmount( item ) {
	const meta = previewProduct( item );
	const direct = Number( meta.price );
	if ( Number.isFinite( direct ) ) {
		return direct;
	}
	const parsed = Number(
		String( meta.priceHtml || '' )
			.replace( /<[^>]+>/g, '' )
			.replace( /[^0-9.,-]/g, '' )
			.replace( /,/g, '' )
	);
	return Number.isFinite( parsed ) ? parsed : 0;
}

function formatMoney( amount ) {
	try {
		return new Intl.NumberFormat( undefined, {
			style: 'currency',
			currency: window.offerkitOffersAdmin?.currency || 'USD',
		} ).format( amount );
	} catch ( error ) {
		return `$${ Number( amount ).toFixed( 2 ) }`;
	}
}

function priceAfterDiscount( subtotal, pricing ) {
	const original = Math.max( 0, Number( subtotal ) || 0 );
	const value = Math.max( 0, Number( pricing?.discountValue ) || 0 );
	if ( pricing?.method === 'fixed_discount' ) {
		return { original, discounted: Math.max( 0, original - value ) };
	}
	if ( ( pricing?.method || 'percentage' ) === 'percentage' ) {
		return {
			original,
			discounted: original * ( 1 - Math.min( 100, value ) / 100 ),
		};
	}
	return { original, discounted: original };
}

function itemStockCode( item ) {
	const status = String(
		previewProduct( item ).stock_status || 'instock'
	).toLowerCase();
	if ( status.includes( 'back' ) ) {
		return 'onbackorder';
	}
	if ( status.includes( 'out' ) ) {
		return 'outofstock';
	}
	return 'instock';
}

function stockStatusLabel( code ) {
	return code === 'onbackorder' ? 'On backorder' : 'Out of stock';
}

export default function LivePreview( { draft } ) {
	const [ collapseOpen, setCollapseOpen ] = useState( true );
	const items = Array.isArray( draft?.items ) ? draft.items : [];
	const hints = getPreviewHints( draft );
	const style = draft?.style || {};
	const pricing = draft?.pricing || {};
	const display = draft?.display || {};
	const colors = { ...DEFAULT_COLORS, ...( style.colors || {} ) };
	const radiusValue = Number( style.borderRadius ) || 8;
	const radius = `${ radiusValue }px`;
	const radiusSmall = `${ Math.max( 0, radiusValue - 2 ) }px`;
	const label = draft?.label || defaultLabelForType( 'fixed' );
	const layout = display.layout === 'compact' ? 'compact' : 'stacked';
	const collapsible = Boolean( display.collapsible );
	const subtotal = items.reduce(
		( sum, item ) =>
			sum +
			itemUnitAmount( item ) *
				Math.max( 1, Number( item.defaultQuantity ) || 1 ),
		0
	);
	const { original, discounted } = priceAfterDiscount( subtotal, pricing );
	const hasDiscount =
		display.showSavings !== false && discounted < original - 0.0001;
	const savingPercent =
		hasDiscount && original > 0
			? Math.round( ( ( original - discounted ) / original ) * 100 )
			: 0;
	const unavailableItems = items.filter(
		( item ) => itemStockCode( item ) !== 'instock'
	);
	const unavailable = unavailableItems.length > 0;
	const cardStyle = {
		backgroundColor: colors.selectedBg || colors.offerBg,
		borderColor: colors.selectedBorder || colors.buttonBg || colors.border,
		borderRadius: radiusSmall,
		color: colors.text,
	};
	const badgeStyle = {
		backgroundColor: colors.badgeBg,
		color: colors.badgeText,
		borderRadius: radiusSmall,
	};
	const widgetStyle = {
		backgroundColor: colors.offerBg,
		borderColor: colors.border,
		borderRadius: radius,
		color: colors.text,
		'--bp-preview-accent': colors.buttonBg,
		'--bp-preview-border': colors.border,
		'--bp-preview-card-bg': colors.selectedBg || colors.offerBg,
	};
	const buttonStyle = style.buttonStyle || 'solid';
	const outlined = buttonStyle === 'outline' || buttonStyle === 'minimal';
	const ctaStyle = unavailable
		? {
				backgroundColor: '#f0f0f1',
				border: '1px solid #dcdcde',
				borderRadius: radiusSmall,
				color: '#8c8f94',
		  }
		: {
				backgroundColor: outlined ? 'transparent' : colors.buttonBg,
				border:
					buttonStyle === 'minimal'
						? '1px solid transparent'
						: `1px solid ${ colors.buttonBg }`,
				borderRadius: radiusSmall,
				color: outlined ? colors.buttonBg : colors.buttonText,
		  };

	const itemList = (
		<ul
			className={
				'bp-offers-preview__bundle-items' +
				( layout === 'compact'
					? ' bp-offers-preview__bundle-items--compact'
					: '' )
			}
		>
			{ items.map( ( item ) => {
				const quantity = Math.max(
					1,
					Number( item.defaultQuantity ) || 1
				);
				const unit = itemUnitAmount( item );
				const stockCode = itemStockCode( item );
				const itemUnavailable = stockCode !== 'instock';
				const thumb = item._meta?.image || '';
				return (
					<li
						key={ item.id }
						className={
							'bp-offers-preview__bundle-card' +
							( itemUnavailable ? ' is-oos' : '' )
						}
						style={ cardStyle }
					>
						{ thumb ? (
							<img
								src={ thumb }
								alt=""
								width={ 52 }
								height={ 52 }
							/>
						) : (
							<span
								className="bp-offers-preview__thumb bp-offers-preview__thumb--placeholder"
								aria-hidden="true"
							/>
						) }
						<div className="bp-offers-preview__bundle-body">
							<div className="bp-offers-preview__bundle-title-row">
								<span
									className="bp-offers-preview__qty-pill"
									style={ badgeStyle }
								>
									{ `×${ quantity }` }
								</span>
								<strong>
									{ item._meta?.name ||
										`Product #${ item.productId }` }
								</strong>
								{ itemUnavailable ? (
									<span
										className={ `bp-offers-preview__stock bp-offers-preview__stock--${ stockCode }` }
									>
										{ stockStatusLabel( stockCode ) }
									</span>
								) : null }
							</div>
							{ item.shopperChoosesVariation ? (
								<span className="bp-offers-preview__variant-mock">
									Variation{ ' ' }
									<em>
										{ Object.values(
											previewProduct( item ).attributes ||
												{}
										)
											.filter( Boolean )
											.join( ' / ' ) ||
											'Shopper selects' }
									</em>
								</span>
							) : null }
							<div className="bp-offers-preview__bundle-price">
								<strong>
									{ formatMoney( unit ) }
									{ quantity > 1 && ' each' }
								</strong>
							</div>
						</div>
					</li>
				);
			} ) }
		</ul>
	);

	return (
		<aside className="bp-offers-preview" aria-label="Live preview">
			<div className="bp-offers-preview__header">
				<span className="bp-offers-preview__badge">Live preview</span>
				<span className="bp-offers-preview__responsive">
					Storefront
				</span>
			</div>
			<div className="bp-offers-preview__chrome">
				{ hints.length ? (
					<div className="bp-offers-preview__hints" role="status">
						{ hints.map( ( hint ) => (
							<div
								className="bp-offers-preview__hint"
								key={ hint }
							>
								<AlertCircle size={ 16 } aria-hidden="true" />
								<span>{ hint }</span>
							</div>
						) ) }
					</div>
				) : null }
				{ ! items.length ? (
					<div className="bp-offers-preview__empty">
						<span className="bp-offers-preview__empty-title">
							Offer preview
						</span>
						<p>Add products to preview this bundle.</p>
					</div>
				) : (
					<div
						className={
							'bp-offers-preview__widget bp-offers-preview__widget--bundle' +
							( layout === 'compact'
								? ' bp-offers-preview__widget--compact'
								: '' )
						}
						style={ widgetStyle }
					>
						<div className="bp-offers-preview__bundle-heading">
							<span
								className="bp-offers-preview__bundle-rule"
								style={ { backgroundColor: colors.border } }
							/>
							<span>{ label }</span>
							<span
								className="bp-offers-preview__bundle-rule"
								style={ { backgroundColor: colors.border } }
							/>
						</div>
						{ collapsible ? (
							<details
								className="bp-offers-preview__collapse"
								open={ collapseOpen }
								onToggle={ ( event ) =>
									setCollapseOpen( event.currentTarget.open )
								}
							>
								<summary className="bp-offers-preview__collapse-summary">
									<span>
										{ collapseOpen
											? 'Hide items'
											: `Show ${ items.length } items` }
									</span>
									<span className="bp-offers-preview__collapse-chevron" />
								</summary>
								{ itemList }
							</details>
						) : (
							itemList
						) }
						<div
							className="bp-offers-preview__bundle-summary"
							style={ cardStyle }
						>
							<strong>Bundle price</strong>
							{ hasDiscount ? (
								<span
									className="bp-offers-preview__qty-pill"
									style={ badgeStyle }
								>
									Save { savingPercent }%
								</span>
							) : null }
							<p className="bp-offers-preview__bundle-totals">
								{ hasDiscount ? (
									<s>{ formatMoney( original ) }</s>
								) : null }
								<em>{ formatMoney( discounted ) }</em>
							</p>
						</div>
						{ unavailable ? (
							<div className="bp-offers-preview__stock-errors">
								<p>Some products are currently unavailable.</p>
							</div>
						) : null }
						<button
							type="button"
							className={
								'bp-offers-preview__offer-cta' +
								( unavailable
									? ' bp-offers-preview__offer-cta--oos'
									: '' )
							}
							style={ ctaStyle }
							disabled
						>
							{ unavailable
								? 'Unavailable'
								: `${
										style.buttonText || 'Add Bundle to Cart'
								  } · ${ formatMoney( discounted ) }` }
						</button>
					</div>
				) }
			</div>
		</aside>
	);
}
