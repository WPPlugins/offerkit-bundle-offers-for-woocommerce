/**
 * OfferKit admin item builder root.
 */

import { useCallback, useEffect, useState } from '@wordpress/element';
import { Button, Notice, Spinner } from '@wordpress/components';
import { fetchBundle, getAdminConfig, saveBundleItems } from '../api';
import {
	createItemFromProduct,
	isDuplicateItem,
	readAllowDuplicatesFromForm,
	reorderItems,
	syncHiddenItemsInput,
	toPersistableItems,
} from '../utils';
import ItemRow from './ItemRow';
import ProductSearch from './ProductSearch';

/**
 * Enrich stored items with minimal display meta.
 *
 * @param {Array} items Persisted items.
 * @return {Array}
 */
function hydrateItems( items ) {
	return ( items || [] ).map( ( item, index ) => ( {
		...item,
		sortOrder: index,
		_meta: item._meta || {
			name: `Product #${ item.productId }`,
			sku: '',
			price: '',
			type: item.variationId ? 'variable' : 'simple',
			stock_status: '',
			image: '',
			variations: [],
		},
	} ) );
}

export default function App() {
	const { productId, strings } = getAdminConfig();
	const [ loading, setLoading ] = useState( true );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ notice, setNotice ] = useState( '' );
	const [ config, setConfig ] = useState( null );
	const [ items, setItems ] = useState( [] );
	const [ duplicateWarning, setDuplicateWarning ] = useState( '' );

	const getAllowDuplicates = useCallback( () => {
		return readAllowDuplicatesFromForm(
			Boolean( config?.rules?.allowDuplicates )
		);
	}, [ config ] );

	useEffect( () => {
		let cancelled = false;

		async function load() {
			if ( ! productId ) {
				setLoading( false );
				setError(
					strings.loadError ||
						'Save the product first to configure bundle items.'
				);
				return;
			}

			setLoading( true );
			setError( '' );
			try {
				const data = await fetchBundle( productId );
				if ( cancelled ) {
					return;
				}
				const nextConfig = data?.config || null;
				const nextItems = hydrateItems( nextConfig?.items || [] );
				setConfig( nextConfig );
				setItems( nextItems );
				syncHiddenItemsInput( nextItems );
			} catch ( err ) {
				if ( ! cancelled ) {
					setError(
						err?.message ||
							strings.loadError ||
							'Could not load bundle configuration.'
					);
				}
			} finally {
				if ( ! cancelled ) {
					setLoading( false );
				}
			}
		}

		load();
		return () => {
			cancelled = true;
		};
	}, [ productId, strings.loadError ] );

	useEffect( () => {
		syncHiddenItemsInput( items );
	}, [ items ] );

	const updateItem = ( index, patch ) => {
		setItems( ( prev ) =>
			prev.map( ( item, i ) =>
				i === index ? { ...item, ...patch } : item
			)
		);
		setDuplicateWarning( '' );
		setNotice( '' );
	};

	const removeItem = ( index ) => {
		setItems( ( prev ) =>
			prev
				.filter( ( _, i ) => i !== index )
				.map( ( item, i ) => ( { ...item, sortOrder: i } ) )
		);
		setNotice( '' );
	};

	const handleMove = ( index, direction ) => {
		setItems( ( prev ) => reorderItems( prev, index, direction ) );
		setNotice( '' );
	};

	const handleDropReorder = ( fromIndex, toIndex ) => {
		setItems( ( prev ) => {
			if (
				fromIndex < 0 ||
				toIndex < 0 ||
				fromIndex >= prev.length ||
				toIndex >= prev.length ||
				fromIndex === toIndex
			) {
				return prev;
			}
			const next = [ ...prev ];
			const [ moved ] = next.splice( fromIndex, 1 );
			next.splice( toIndex, 0, moved );
			return next.map( ( item, i ) => ( { ...item, sortOrder: i } ) );
		} );
		setNotice( '' );
	};

	const handleAdd = ( product, variationId ) => {
		if (
			isDuplicateItem(
				items,
				product.id,
				variationId,
				getAllowDuplicates()
			)
		) {
			setDuplicateWarning(
				strings.duplicateWarning ||
					'This product is already in the bundle. Duplicates are disabled.'
			);
			return;
		}
		setDuplicateWarning( '' );
		setItems( ( prev ) => [
			...prev,
			createItemFromProduct( product, prev.length, variationId ),
		] );
		setNotice( '' );
	};

	const handleSave = async () => {
		if ( ! productId ) {
			return;
		}
		setSaving( true );
		setError( '' );
		setNotice( '' );
		try {
			const persistable = toPersistableItems( items );
			// Keep classic product form in sync; ajax persists immediately.
			syncHiddenItemsInput( persistable );
			const data = await saveBundleItems( productId, persistable );
			const savedItems = hydrateItems(
				data?.config?.items || persistable
			);
			if ( data?.config ) {
				setConfig( data.config );
			}
			setItems( savedItems );
			syncHiddenItemsInput( savedItems );
			setNotice( strings.saveSuccess || 'Bundle items saved.' );
		} catch ( err ) {
			const message =
				err?.message ||
				strings.saveError ||
				'Could not save bundle items.';
			const detail =
				err?.data?.errors && typeof err.data.errors === 'object'
					? Object.values( err.data.errors ).join( ' ' )
					: '';
			setError( detail ? `${ message } ${ detail }` : message );
		} finally {
			setSaving( false );
		}
	};

	if ( loading ) {
		return (
			<div className="offerkit-admin__loading">
				<Spinner />{ ' ' }
				{ strings.loading || strings.builderPending || 'Loading…' }
			</div>
		);
	}

	return (
		<div className="offerkit-admin__app">
			<p className="offerkit-admin__hint">
				{ strings.saveHint ||
					'Items save with the product, or use Save items below.' }
			</p>

			{ error && (
				<Notice
					status="error"
					isDismissible
					onRemove={ () => setError( '' ) }
				>
					{ error }
				</Notice>
			) }
			{ notice && (
				<Notice
					status="success"
					isDismissible
					onRemove={ () => setNotice( '' ) }
				>
					{ notice }
				</Notice>
			) }
			{ duplicateWarning && (
				<Notice
					status="warning"
					isDismissible
					onRemove={ () => setDuplicateWarning( '' ) }
				>
					{ duplicateWarning }
				</Notice>
			) }

			<ProductSearch
				strings={ strings }
				onAdd={ handleAdd }
				disabled={ saving || ! productId }
			/>

			{ items.length === 0 ? (
				<p className="offerkit-admin__muted">
					{ strings.noItems ||
						'No bundle items yet. Search for a product to add.' }
				</p>
			) : (
				<ol className="offerkit-admin__items">
					{ items.map( ( item, index ) => (
						<ItemRow
							key={ item.id || `idx-${ index }` }
							item={ item }
							index={ index }
							total={ items.length }
							strings={ strings }
							disabled={ saving }
							onChange={ ( patch ) => updateItem( index, patch ) }
							onRemove={ () => removeItem( index ) }
							onMove={ ( direction, from, to ) => {
								if (
									typeof from === 'number' &&
									typeof to === 'number'
								) {
									handleDropReorder( from, to );
									return;
								}
								handleMove( index, direction );
							} }
						/>
					) ) }
				</ol>
			) }

			<div className="offerkit-admin__actions">
				<Button
					variant="primary"
					onClick={ handleSave }
					disabled={ saving || ! productId }
					isBusy={ saving }
				>
					{ strings.saveItems || 'Save items' }
				</Button>
			</div>
		</div>
	);
}
