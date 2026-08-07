/**
 * Single bundle item editor row.
 */

import {
	Button,
	CheckboxControl,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { formatVariationLabel } from '../utils';

/**
 * @param {Object}                     props          Props.
 * @param {Object}                     props.item     Item.
 * @param {number}                     props.index    Index.
 * @param {number}                     props.total    Total items.
 * @param {Object.<string, string>}    props.strings  Strings.
 * @param {(patch: Object) => void}    props.onChange Change handler.
 * @param {() => void}                 props.onRemove Remove handler.
 * @param {(dir: 'up'|'down') => void} props.onMove   Move handler.
 * @param {boolean}                    props.disabled Disabled.
 */
export default function ItemRow( {
	item,
	index,
	total,
	strings,
	onChange,
	onRemove,
	onMove,
	disabled,
} ) {
	const meta = item._meta || {};
	const name = meta.name || `Product #${ item.productId }`;
	const variations = meta.variations || [];
	const isVariable =
		meta.type === 'variable' || ( variations.length > 0 && ! meta.type );

	const variationOptions = [
		{ label: strings.selectVariation || 'Select variation…', value: '0' },
		...variations.map( ( v ) => ( {
			label:
				formatVariationLabel( v.attributes ) ||
				`#${ v.id }${ v.sku ? ` (${ v.sku })` : '' }`,
			value: String( v.id ),
		} ) ),
	];

	return (
		<li
			className="offerkit-admin__item"
			draggable={ ! disabled }
			onDragStart={ ( event ) => {
				event.dataTransfer.setData( 'text/plain', String( index ) );
				event.dataTransfer.effectAllowed = 'move';
			} }
			onDragOver={ ( event ) => {
				event.preventDefault();
				event.dataTransfer.dropEffect = 'move';
			} }
			onDrop={ ( event ) => {
				event.preventDefault();
				const from = Number(
					event.dataTransfer.getData( 'text/plain' )
				);
				if ( Number.isNaN( from ) || from === index ) {
					return;
				}
				onMove( from < index ? 'down' : 'up', from, index );
			} }
		>
			<div className="offerkit-admin__item-header">
				{ meta.image ? (
					<img src={ meta.image } alt="" width={ 40 } height={ 40 } />
				) : (
					<span className="offerkit-admin__thumb-placeholder is-large" />
				) }
				<div className="offerkit-admin__item-title">
					<strong>{ name }</strong>
					<span>
						#{ item.productId }
						{ meta.sku ? ` · ${ meta.sku }` : '' }
						{ meta.stock_status === 'outofstock'
							? ` · ${ strings.outOfStock || 'Out of stock' }`
							: '' }
					</span>
				</div>
				<div className="offerkit-admin__item-reorder">
					<Button
						variant="tertiary"
						size="small"
						disabled={ disabled || index === 0 }
						onClick={ () => onMove( 'up' ) }
						aria-label={ strings.moveUp || 'Move up' }
					>
						↑
					</Button>
					<Button
						variant="tertiary"
						size="small"
						disabled={ disabled || index >= total - 1 }
						onClick={ () => onMove( 'down' ) }
						aria-label={ strings.moveDown || 'Move down' }
					>
						↓
					</Button>
					<Button
						variant="tertiary"
						isDestructive
						size="small"
						disabled={ disabled }
						onClick={ onRemove }
					>
						{ strings.removeItem || 'Remove' }
					</Button>
				</div>
			</div>

			{ isVariable && (
				<div className="offerkit-admin__variation-panel">
					<strong className="offerkit-admin__variation-heading">
						{ strings.variationOptions || 'Variation options' }
					</strong>
					<ToggleControl
						label={
							strings.shopperChoosesVariation ||
							'Let shoppers choose variants'
						}
						checked={ Boolean( item.shopperChoosesVariation ) }
						onChange={ ( checked ) =>
							onChange( {
								shopperChoosesVariation: checked,
								variationId: checked
									? 0
									: Number( item.variationId ) || 0,
							} )
						}
						disabled={ disabled }
						__nextHasNoMarginBottom
					/>
					{ ! item.shopperChoosesVariation ? (
						<div className="offerkit-admin__variation-select">
							<SelectControl
								label={ strings.variation || 'Variation' }
								value={ String( item.variationId || 0 ) }
								options={ variationOptions }
								onChange={ ( value ) =>
									onChange( {
										variationId: Number( value ) || 0,
										shopperChoosesVariation: false,
									} )
								}
								disabled={ disabled }
								__nextHasNoMarginBottom
							/>
						</div>
					) : null }
				</div>
			) }

			<div className="offerkit-admin__item-grid">
				<TextControl
					label={ strings.defaultQty || 'Default' }
					type="number"
					min={ 0 }
					value={ String( item.defaultQuantity ) }
					onChange={ ( value ) =>
						onChange( { defaultQuantity: Number( value ) || 0 } )
					}
					disabled={ disabled }
				/>
				<TextControl
					label={ strings.minQty || 'Min' }
					type="number"
					min={ 0 }
					value={ String( item.minimumQuantity ) }
					onChange={ ( value ) =>
						onChange( { minimumQuantity: Number( value ) || 0 } )
					}
					disabled={ disabled }
				/>
				<TextControl
					label={ strings.maxQty || 'Max' }
					type="number"
					min={ 0 }
					value={ String( item.maximumQuantity ) }
					onChange={ ( value ) =>
						onChange( { maximumQuantity: Number( value ) || 0 } )
					}
					disabled={ disabled }
				/>
				<SelectControl
					label={ strings.discountType || 'Item discount' }
					value={ item.discountType || 'none' }
					options={ [
						{ label: 'None', value: 'none' },
						{ label: 'Percentage', value: 'percentage' },
						{ label: 'Fixed', value: 'fixed' },
					] }
					onChange={ ( value ) =>
						onChange( { discountType: value } )
					}
					disabled={ disabled }
				/>
				<TextControl
					label={ strings.discountValue || 'Value' }
					type="number"
					min={ 0 }
					step="0.01"
					value={ String( item.discountValue ?? 0 ) }
					onChange={ ( value ) =>
						onChange( { discountValue: Number( value ) || 0 } )
					}
					disabled={ disabled || item.discountType === 'none' }
				/>
			</div>

			<div className="offerkit-admin__item-toggles">
				<CheckboxControl
					label={ strings.required || 'Required' }
					checked={ Boolean( item.required ) }
					onChange={ ( checked ) =>
						onChange( { required: checked } )
					}
					disabled={ disabled }
				/>
				<CheckboxControl
					label={ strings.customerQty || 'Customer can adjust qty' }
					checked={ Boolean( item.customerAdjustable ) }
					onChange={ ( checked ) =>
						onChange( { customerAdjustable: checked } )
					}
					disabled={ disabled }
				/>
			</div>
		</li>
	);
}
