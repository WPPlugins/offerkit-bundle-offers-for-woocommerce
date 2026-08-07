/**
 * Debounced product search + add controls.
 */

import { useEffect, useState } from '@wordpress/element';
import {
	Button,
	Spinner,
	TextControl,
	SelectControl,
} from '@wordpress/components';
import { searchProducts } from '../api';
import { formatVariationLabel } from '../utils';

const DEBOUNCE_MS = 300;

/**
 * @param {Object}                                         props          Props.
 * @param {Object.<string, string>}                        props.strings  i18n strings.
 * @param {(product: Object, variationId: number) => void} props.onAdd    Add handler.
 * @param {boolean}                                        props.disabled Disabled state.
 */
export default function ProductSearch( { strings, onAdd, disabled } ) {
	const [ query, setQuery ] = useState( '' );
	const [ results, setResults ] = useState( [] );
	const [ searching, setSearching ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ selectedId, setSelectedId ] = useState( 0 );
	const [ variationId, setVariationId ] = useState( 0 );

	useEffect( () => {
		if ( ! query.trim() ) {
			setResults( [] );
			setSearching( false );
			setError( '' );
			return undefined;
		}

		let cancelled = false;
		const timer = setTimeout( async () => {
			setSearching( true );
			setError( '' );
			try {
				const data = await searchProducts( query.trim() );
				if ( cancelled ) {
					return;
				}
				setResults(
					Array.isArray( data?.products ) ? data.products : []
				);
			} catch ( err ) {
				if ( ! cancelled ) {
					setResults( [] );
					setError(
						err?.message || strings.loadError || 'Search failed.'
					);
				}
			} finally {
				if ( ! cancelled ) {
					setSearching( false );
				}
			}
		}, DEBOUNCE_MS );

		return () => {
			cancelled = true;
			clearTimeout( timer );
		};
	}, [ query, strings.loadError ] );

	const selected = results.find(
		( p ) => Number( p.id ) === Number( selectedId )
	);
	const variations = selected?.variations || [];
	const isVariable = selected?.type === 'variable' || variations.length > 0;

	const variationOptions = [
		{ label: strings.selectVariation || 'Select variation…', value: '0' },
		...variations.map( ( v ) => ( {
			label:
				formatVariationLabel( v.attributes ) ||
				`#${ v.id }${ v.sku ? ` (${ v.sku })` : '' }`,
			value: String( v.id ),
		} ) ),
	];

	const canAdd =
		selected && ( ! isVariable || Number( variationId ) > 0 ) && ! disabled;

	return (
		<div className="offerkit-admin__search">
			<TextControl
				label={ strings.searchPlaceholder || 'Search products' }
				hideLabelFromVision
				placeholder={
					strings.searchPlaceholder || 'Search by name, SKU, or ID…'
				}
				value={ query }
				onChange={ setQuery }
				disabled={ disabled }
			/>
			{ searching && (
				<p className="offerkit-admin__status">
					<Spinner /> { strings.searching || 'Searching…' }
				</p>
			) }
			{ error && (
				<p className="offerkit-admin__error" role="alert">
					{ error }
				</p>
			) }
			{ ! searching &&
				query.trim() &&
				results.length === 0 &&
				! error && (
					<p className="offerkit-admin__muted">
						{ strings.noResults || 'No products found.' }
					</p>
				) }
			{ results.length > 0 && (
				<ul className="offerkit-admin__results" role="listbox">
					{ results.map( ( product ) => {
						const active =
							Number( product.id ) === Number( selectedId );
						return (
							<li key={ product.id }>
								<button
									type="button"
									className={
										'offerkit-admin__result' +
										( active ? ' is-selected' : '' )
									}
									onClick={ () => {
										setSelectedId( product.id );
										setVariationId( 0 );
									} }
									disabled={ disabled }
								>
									{ product.image ? (
										<img
											src={ product.image }
											alt=""
											width={ 32 }
											height={ 32 }
										/>
									) : (
										<span className="offerkit-admin__thumb-placeholder" />
									) }
									<span className="offerkit-admin__result-meta">
										<strong>{ product.name }</strong>
										<span>
											#{ product.id }
											{ product.sku
												? ` · ${ product.sku }`
												: '' }
											{ product.price
												? ` · ${ product.price }`
												: '' }
											{ product.stock_status ===
											'outofstock'
												? ` · ${
														strings.outOfStock ||
														'Out of stock'
												  }`
												: '' }
										</span>
									</span>
								</button>
							</li>
						);
					} ) }
				</ul>
			) }
			{ selected && isVariable && (
				<SelectControl
					label={ strings.variation || 'Variation' }
					value={ String( variationId ) }
					options={ variationOptions }
					onChange={ ( value ) =>
						setVariationId( Number( value ) || 0 )
					}
					disabled={ disabled }
				/>
			) }
			<div className="offerkit-admin__search-actions">
				<Button
					variant="secondary"
					disabled={ ! canAdd }
					onClick={ () => {
						if ( ! selected ) {
							return;
						}
						onAdd( selected, isVariable ? variationId : 0 );
						setQuery( '' );
						setResults( [] );
						setSelectedId( 0 );
						setVariationId( 0 );
					} }
				>
					{ strings.addItem || 'Add to bundle' }
				</Button>
			</div>
		</div>
	);
}
