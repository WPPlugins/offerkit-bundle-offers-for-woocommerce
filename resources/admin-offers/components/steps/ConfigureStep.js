/**
 * Wizard step 2 — configure a Free fixed bundle.
 */

import { useEffect, useMemo, useState } from '@wordpress/element';
import {
	Button,
	SelectControl,
	Spinner,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { previewProduct } from '../../catalog';
import { searchProducts } from '../../api';
import {
	createItemFromProduct,
	formatVariationLabel,
	isDuplicateItem,
} from '../../../admin/utils';
import { getConfigureErrors } from '../../validation';

const PRICING_METHOD_OPTIONS = [
	{ label: 'Percentage off', value: 'percentage' },
	{ label: 'Fixed amount off', value: 'fixed_discount' },
	{ label: 'Sum of components', value: 'component_sum' },
];

/**
 * @param {Object} draft
 * @return {boolean}
 */
export function canContinueFromConfigure( draft ) {
	return Object.keys( getConfigureErrors( draft ) ).length === 0;
}

/**
 * @param {Object} product
 * @return {boolean}
 */
function isCatalogProduct( product ) {
	return Boolean( product?.id ) && product.type !== 'offerkit_bundle';
}

/**
 * @param {Object} product
 * @return {string}
 */
function productPrice( product ) {
	if (
		product?.price !== '' &&
		Number.isFinite( Number( product?.price ) )
	) {
		return new Intl.NumberFormat( undefined, {
			style: 'currency',
			currency: window.offerkitOffersAdmin?.currency || 'USD',
		} ).format( product.price );
	}
	const raw = product?.priceHtml || '';
	return String( raw )
		.replace( /<[^>]+>/g, '' )
		.trim();
}

function catalogPrice( product ) {
	if ( product.type !== 'variable' || ! product.variations?.length ) {
		return productPrice( product );
	}
	const available = product.variations.filter(
		( option ) =>
			option.stock_status !== 'outofstock' && option.selectable !== false
	);
	return available.length
		? 'From ' +
				productPrice(
					available.sort( ( a, b ) => a.price - b.price )[ 0 ]
				)
		: productPrice( product );
}

/**
 * @param {string} method
 * @return {string}
 */
function discountTypeForMethod( method ) {
	if ( method === 'percentage' ) {
		return 'percentage';
	}
	if ( method === 'fixed_discount' ) {
		return 'fixed';
	}
	return 'none';
}

/**
 * @param {Object}   props
 * @param {Object}   props.draft
 * @param {Function} props.setDraft
 * @param {Object}   [props.errors]
 * @return {JSX.Element}
 */
export default function ConfigureStep( { draft, setDraft, errors = {} } ) {
	const [ query, setQuery ] = useState( '' );
	const [ results, setResults ] = useState( [] );
	const [ searching, setSearching ] = useState( true );
	const [ searchError, setSearchError ] = useState( '' );
	const items = useMemo(
		() => ( Array.isArray( draft.items ) ? draft.items : [] ),
		[ draft.items ]
	);
	const pricing = draft.pricing || {};
	const excludeIds = useMemo( () => {
		const productId = Number( draft.productId ) || 0;
		return productId > 0 ? [ productId ] : [];
	}, [ draft.productId ] );

	useEffect( () => {
		let cancelled = false;
		const term = query.trim();
		setSearching( true );
		setSearchError( '' );
		const timer = setTimeout(
			async () => {
				try {
					const data = await searchProducts(
						term,
						20,
						1,
						excludeIds
					);
					if ( ! cancelled ) {
						setResults(
							( Array.isArray( data?.products )
								? data.products
								: []
							).filter( isCatalogProduct )
						);
					}
				} catch ( error ) {
					if ( ! cancelled ) {
						setResults( [] );
						setSearchError(
							error?.message || 'Could not load products.'
						);
					}
				} finally {
					if ( ! cancelled ) {
						setSearching( false );
					}
				}
			},
			term ? 300 : 0
		);

		return () => {
			cancelled = true;
			clearTimeout( timer );
		};
	}, [ query, excludeIds ] );

	const addProduct = ( product ) => {
		if ( ! isCatalogProduct( product ) ) {
			return;
		}
		setDraft( ( previous ) => {
			const current = Array.isArray( previous.items )
				? previous.items
				: [];
			if ( isDuplicateItem( current, product.id, 0, false ) ) {
				return previous;
			}
			return {
				...previous,
				items: [
					...current,
					createItemFromProduct( product, current.length, 0 ),
				],
			};
		} );
	};

	const patchItem = ( itemId, patchItemValues ) => {
		setDraft( ( previous ) => ( {
			...previous,
			items: ( previous.items || [] ).map( ( item ) =>
				item.id === itemId ? { ...item, ...patchItemValues } : item
			),
		} ) );
	};

	const removeItem = ( itemId ) => {
		setDraft( ( previous ) => ( {
			...previous,
			items: ( previous.items || [] )
				.filter( ( item ) => item.id !== itemId )
				.map( ( item, index ) => ( { ...item, sortOrder: index } ) ),
		} ) );
	};

	const setItemQuantity = ( itemId, quantity ) => {
		const value = Math.max( 1, Number( quantity ) || 1 );
		setDraft( ( previous ) => ( {
			...previous,
			items: ( previous.items || [] ).map( ( item ) =>
				item.id === itemId
					? {
							...item,
							defaultQuantity: value,
							minimumQuantity: Math.min(
								Number( item.minimumQuantity ) || 1,
								value
							),
							maximumQuantity: Math.max(
								Number( item.maximumQuantity ) || 1,
								value
							),
					  }
					: item
			),
		} ) );
	};

	const updatePricing = ( method ) => {
		setDraft( ( previous ) => ( {
			...previous,
			pricing: {
				...( previous.pricing || {} ),
				method,
				discountType: discountTypeForMethod( method ),
				discountValue:
					method === 'component_sum'
						? 0
						: Number( previous.pricing?.discountValue ) || 10,
				tiers: [],
			},
		} ) );
	};

	return (
		<div className="bp-configure bp-configure--compact">
			<section className="bp-configure__section bp-configure__section--pricing">
				<div className="bp-configure__section-head">
					<div>
						<h3 className="bp-configure__section-title">Pricing</h3>
						<p className="bp-configure__help">
							Set how much shoppers save on this bundle.
						</p>
					</div>
				</div>
				<div className="bp-configure__pricing bp-configure__pricing--highlight">
					<SelectControl
						label="Discount method"
						value={ pricing.method || 'percentage' }
						options={ PRICING_METHOD_OPTIONS }
						onChange={ updatePricing }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					{ ( pricing.method || 'percentage' ) !== 'component_sum' ? (
						<TextControl
							label={
								pricing.method === 'fixed_discount'
									? 'Discount amount'
									: 'Discount percentage'
							}
							type="number"
							min="0"
							max={
								pricing.method === 'percentage'
									? '100'
									: undefined
							}
							value={ pricing.discountValue ?? 10 }
							onChange={ ( value ) =>
								setDraft( ( previous ) => ( {
									...previous,
									pricing: {
										...( previous.pricing || {} ),
										discountValue: Number( value ) || 0,
									},
								} ) )
							}
							__nextHasNoMarginBottom
							__next40pxDefaultSize
						/>
					) : null }
				</div>
			</section>

			<section className="bp-configure__section">
				<div className="bp-configure__section-head">
					<div>
						<h3 className="bp-configure__section-title">
							Products
						</h3>
						<p className="bp-configure__help">
							{ items.length >= 2
								? items.length +
								  ' products in this bundle. Add more or adjust them below.'
								: 'Add at least two products to this bundle.' }
						</p>
					</div>
				</div>
				<div className="bp-configure__search-row">
					<div className="bp-configure__search-field">
						<TextControl
							label="Search products"
							placeholder="Product name, SKU or ID"
							value={ query }
							onChange={ setQuery }
							__nextHasNoMarginBottom
							__next40pxDefaultSize
						/>
					</div>
					{ searching ? <Spinner /> : null }
				</div>
				{ searchError ? (
					<p className="bp-field-error" role="alert">
						{ searchError }
					</p>
				) : null }
				{ ! searching && ! searchError && ! results.length && (
					<p role="status">
						{ query.trim()
							? 'No products found. Try another name or SKU.'
							: 'Add products in WooCommerce to start a bundle.' }
					</p>
				) }
				<ul className="bp-configure__grid" aria-busy={ searching }>
					{ results.map( ( product ) => {
						const selected = items.some(
							( item ) =>
								Number( item.productId ) ===
								Number( product.id )
						);
						return (
							<li className="bp-product-card" key={ product.id }>
								{ product.image ? (
									<img
										className="bp-product-card__img"
										src={ product.image }
										alt=""
										width={ 48 }
										height={ 48 }
									/>
								) : (
									<span
										className="bp-product-card__img bp-product-card__img--empty"
										aria-hidden="true"
									/>
								) }
								<div className="bp-product-card__body">
									<strong className="bp-product-card__name">
										{ product.name }
									</strong>
									<span className="bp-product-card__meta">
										{ [
											product.sku,
											catalogPrice( product ),
											product.stock_status ===
												'outofstock' && 'Out of stock',
											product.stock_status ===
												'onbackorder' && 'On backorder',
										]
											.filter( Boolean )
											.join( ' · ' ) }
									</span>
								</div>
								<Button
									variant="secondary"
									disabled={ searching || selected }
									onClick={ () => addProduct( product ) }
								>
									{ selected ? 'Added' : 'Add' }
								</Button>
							</li>
						);
					} ) }
				</ul>
				{ errors.items ? (
					<p className="bp-field-error" role="alert">
						{ errors.items }
					</p>
				) : null }
			</section>

			{ items.length ? (
				<section className="bp-configure__section bp-configure__in-offer">
					<div className="bp-configure__in-offer-head">
						<div>
							<h3 className="bp-configure__in-offer-title">
								Products in this bundle
							</h3>
							<p className="bp-configure__in-offer-help">
								Set quantities and product options before
								continuing.
							</p>
						</div>
						<span className="bp-configure__selected-badge">
							{ items.length } selected
						</span>
					</div>
					<ul className="bp-configure__selected">
						{ items.map( ( item ) => {
							const variations = Array.isArray(
								item._meta?.variations
							)
								? item._meta.variations
								: [];
							const isVariable =
								item._meta?.type === 'variable' ||
								item._meta?.type === 'variable-subscription' ||
								variations.length > 0;
							const variationOptions = [
								{ label: 'Select a variant…', value: '0' },
								...variations.map( ( variation ) => ( {
									label:
										formatVariationLabel(
											variation.attributes
										) || `#${ variation.id }`,
									value: String( variation.id ),
								} ) ),
							];

							return (
								<li
									className="bp-configure__selected-card"
									key={ item.id }
								>
									{ item._meta?.image ? (
										<img
											className="bp-configure__selected-img"
											src={ item._meta.image }
											alt=""
											width={ 72 }
											height={ 72 }
										/>
									) : (
										<span
											className="bp-configure__selected-img bp-configure__selected-img--empty"
											aria-hidden="true"
										/>
									) }
									<div className="bp-configure__selected-info">
										<strong className="bp-configure__selected-name">
											{ item._meta?.name ||
												`Product #${ item.productId }` }
										</strong>
										<span className="bp-configure__selected-price">
											{ productPrice(
												previewProduct( item )
											) }
										</span>
										<ToggleControl
											label="Customer can change quantity"
											checked={ Boolean(
												item.customerAdjustable
											) }
											onChange={ ( checked ) =>
												patchItem( item.id, {
													customerAdjustable: checked,
													minimumQuantity: checked
														? Number(
																item.minimumQuantity
														  ) || 1
														: item.defaultQuantity ||
														  1,
													maximumQuantity: checked
														? Math.max(
																Number(
																	item.maximumQuantity
																) || 1,
																Number(
																	item.defaultQuantity
																) || 1
														  )
														: item.defaultQuantity ||
														  1,
												} )
											}
											__nextHasNoMarginBottom
										/>
										{ item.customerAdjustable ? (
											<div className="bp-configure__quantity-range">
												<TextControl
													label="Minimum"
													type="number"
													min="1"
													value={
														item.minimumQuantity ||
														1
													}
													onChange={ ( value ) =>
														patchItem( item.id, {
															minimumQuantity:
																Math.max(
																	1,
																	Number(
																		value
																	) || 1
																),
														} )
													}
												/>
												<TextControl
													label="Maximum"
													type="number"
													min={
														item.minimumQuantity ||
														1
													}
													value={
														item.maximumQuantity ||
														1
													}
													onChange={ ( value ) =>
														patchItem( item.id, {
															maximumQuantity:
																Math.max(
																	Number(
																		item.minimumQuantity
																	) || 1,
																	Number(
																		value
																	) || 1
																),
														} )
													}
												/>
											</div>
										) : null }
										{ isVariable ? (
											<div className="bp-configure__variant">
												<ToggleControl
													label="Let shoppers choose variants"
													checked={ Boolean(
														item.shopperChoosesVariation
													) }
													onChange={ ( checked ) =>
														patchItem( item.id, {
															shopperChoosesVariation:
																checked,
															variationId: checked
																? 0
																: Number(
																		item.variationId
																  ) || 0,
														} )
													}
												/>
												{ ! item.shopperChoosesVariation ? (
													<SelectControl
														label="Locked variant"
														value={ String(
															item.variationId ||
																0
														) }
														options={
															variationOptions
														}
														onChange={ ( value ) =>
															patchItem(
																item.id,
																{
																	variationId:
																		Number(
																			value
																		) || 0,
																}
															)
														}
													/>
												) : null }
											</div>
										) : null }
									</div>
									<label
										className="bp-configure__qty-field"
										htmlFor={ `bp-bundle-qty-${ item.id }` }
									>
										<span>Quantity</span>
										<input
											id={ `bp-bundle-qty-${ item.id }` }
											type="number"
											min="1"
											value={ item.defaultQuantity || 1 }
											onChange={ ( event ) =>
												setItemQuantity(
													item.id,
													event.target.value
												)
											}
										/>
									</label>
									<Button
										variant="tertiary"
										isDestructive
										className="bp-configure__remove"
										onClick={ () => removeItem( item.id ) }
									>
										Remove
									</Button>
								</li>
							);
						} ) }
					</ul>
				</section>
			) : null }
		</div>
	);
}
