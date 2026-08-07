/**
 * Storefront settings panel — placement, multi-offer stack, and behaviour.
 */

import {
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import {
	Button,
	SelectControl,
	CheckboxControl,
	ToggleControl,
	TextControl,
	RangeControl,
} from '@wordpress/components';
import { Check, ChevronLeft, ChevronRight } from 'lucide-react';
import { getOffersAdminConfig } from '../../api';
import { PRESETS } from '../../presets';
import WizardToast from '../WizardToast';

const PLACEMENT_OPTIONS = [
	{
		label: 'Under the Add to cart button',
		value: 'after_add_to_cart',
	},
	{
		label: 'Above the Add to cart button',
		value: 'before_add_to_cart',
	},
	{
		label: 'In the product summary (after price)',
		value: 'before_product_summary',
	},
	{
		label: 'Below the product summary',
		value: 'after_product_summary',
	},
];

const STACK_PRESETS = PRESETS.map( ( preset ) => ( {
	id: preset.id,
	label: preset.title,
	stack_accent: preset.colors.buttonBg,
	stack_header_bg: preset.colors.selectedBg,
	stack_border: preset.colors.border,
	stack_text: preset.colors.text,
	stack_accent_text: preset.colors.buttonText,
	stack_radius: preset.borderRadius,
} ) );

const PREVIEW_OFFERS = [
	{ title: 'Bundle & Save', open: true },
	{ title: 'Buy More & Save', open: false },
];

/**
 * @param {Object|undefined} cfgSettings
 * @return {Object} Normalized storefront settings.
 */
function initialSettings( cfgSettings ) {
	const s = cfgSettings || {};
	const defaultPosition = PLACEMENT_OPTIONS.some(
		( option ) => option.value === s.default_position
	)
		? s.default_position
		: 'after_add_to_cart';
	return {
		default_position: defaultPosition,
		bundle_overlaps: s.bundle_overlaps || 'allow',
		stack_heading: s.stack_heading || 'Choose how you want to buy',
		stack_accent: s.stack_accent || '#2271b1',
		stack_header_bg: s.stack_header_bg || '#f0f6fc',
		stack_border: s.stack_border || '#dcdcde',
		stack_text: s.stack_text || '#1d2327',
		stack_accent_text: s.stack_accent_text || '#ffffff',
		stack_radius: Number( s.stack_radius ) || 8,
		stack_open_first: ( s.stack_open_first || 'yes' ) !== 'no',
	};
}

/**
 * @param {Object} settings
 * @return {string|null} Matching preset ID, if any.
 */
function activePresetId( settings ) {
	const match = STACK_PRESETS.find(
		( preset ) =>
			preset.stack_accent.toLowerCase() ===
				String( settings.stack_accent || '' ).toLowerCase() &&
			preset.stack_header_bg.toLowerCase() ===
				String( settings.stack_header_bg || '' ).toLowerCase() &&
			preset.stack_border.toLowerCase() ===
				String( settings.stack_border || '' ).toLowerCase() &&
			preset.stack_text.toLowerCase() ===
				String( settings.stack_text || '' ).toLowerCase() &&
			preset.stack_accent_text.toLowerCase() ===
				String( settings.stack_accent_text || '' ).toLowerCase() &&
			Number( preset.stack_radius ) === Number( settings.stack_radius )
	);
	return match ? match.id : null;
}

/**
 * Compact horizontal theme picker that stays one row tall as presets grow.
 *
 * @param {Object}   props
 * @param {Object[]} props.presets
 * @param {string}   props.selectedId
 * @param {Function} props.onSelect
 */
function PresetRail( { presets, selectedId, onSelect } ) {
	const viewportRef = useRef( null );

	useEffect( () => {
		const selected = viewportRef.current?.querySelector(
			'[aria-pressed="true"]'
		);
		if ( selected ) {
			selected.scrollIntoView( {
				behavior: 'smooth',
				block: 'nearest',
				inline: 'nearest',
			} );
		}
	}, [ selectedId ] );

	const scrollRail = ( direction ) => {
		const viewport = viewportRef.current;
		if ( ! viewport ) {
			return;
		}
		viewport.scrollBy( {
			left: direction * Math.max( viewport.clientWidth * 0.82, 280 ),
			behavior: 'smooth',
		} );
	};

	return (
		<div className="bp-settings-presets">
			<div className="bp-settings-presets__header">
				<div>
					<span className="bp-settings-presets__label">
						Choose a style
					</span>
					<span className="bp-settings-presets__count">
						{ presets.length } themes
					</span>
				</div>
				<div className="bp-settings-presets__nav">
					<button
						type="button"
						onClick={ () => scrollRail( -1 ) }
						aria-label="Previous style presets"
					>
						<ChevronLeft size={ 16 } aria-hidden="true" />
					</button>
					<button
						type="button"
						onClick={ () => scrollRail( 1 ) }
						aria-label="Next style presets"
					>
						<ChevronRight size={ 16 } aria-hidden="true" />
					</button>
				</div>
			</div>
			<div className="bp-settings-presets__rail">
				<div
					ref={ viewportRef }
					className="bp-settings-presets__viewport"
					role="group"
					aria-label="Offer group style"
				>
					{ presets.map( ( preset ) => {
						const selected = selectedId === preset.id;
						return (
							<button
								key={ preset.id }
								type="button"
								className={
									'bp-settings-presets__card' +
									( selected ? ' is-selected' : '' )
								}
								onClick={ () => onSelect( preset ) }
								aria-pressed={ selected }
							>
								{ selected ? (
									<span
										className="bp-settings-presets__check"
										aria-hidden="true"
									>
										<Check size={ 13 } strokeWidth={ 3 } />
									</span>
								) : null }
								<span
									className="bp-settings-presets__mini"
									style={ {
										'--bp-preset-accent':
											preset.stack_accent,
										'--bp-preset-header':
											preset.stack_header_bg,
										'--bp-preset-border':
											preset.stack_border,
										'--bp-preset-radius': `${ preset.stack_radius }px`,
									} }
									aria-hidden="true"
								>
									<span className="bp-settings-presets__mini-header" />
									<span className="bp-settings-presets__mini-line" />
									<span className="bp-settings-presets__mini-line bp-settings-presets__mini-line--short" />
									<span className="bp-settings-presets__mini-cta" />
								</span>
								<span className="bp-settings-presets__name">
									{ preset.label }
								</span>
							</button>
						);
					} ) }
				</div>
			</div>
		</div>
	);
}

/**
 * Live preview of the multi-offer accordion stack.
 *
 * @param {Object} props
 * @param {Object} props.settings
 */
function StackPreview( { settings } ) {
	const radius = `${ Number( settings.stack_radius ) || 0 }px`;
	const heading = settings.stack_heading || 'Choose how you want to buy';
	const openFirst = !! settings.stack_open_first;

	return (
		<div className="bp-stack-preview" aria-label="Multi-offer live preview">
			<div className="bp-stack-preview__badge">Live preview</div>
			<div
				className="bp-stack-preview__stack"
				style={ {
					'--bp-stack-accent': settings.stack_accent,
					'--bp-stack-header-bg': settings.stack_header_bg,
					'--bp-stack-border': settings.stack_border,
					'--bp-stack-text': settings.stack_text,
					'--bp-stack-accent-text': settings.stack_accent_text,
					'--bp-stack-radius': radius,
				} }
			>
				<div className="bp-stack-preview__intro">
					<p className="bp-stack-preview__eyebrow">Offers</p>
					<h4 className="bp-stack-preview__heading">{ heading }</h4>
				</div>
				<ul className="bp-stack-preview__list">
					{ PREVIEW_OFFERS.map( ( offer, index ) => {
						const isOpen = openFirst && index === 0;
						return (
							<li
								key={ offer.title }
								className={
									'bp-stack-preview__item' +
									( isOpen ? ' is-open' : '' )
								}
							>
								<div className="bp-stack-preview__summary">
									<span className="bp-stack-preview__index">
										{ index + 1 }
									</span>
									<span className="bp-stack-preview__title">
										{ offer.title }
									</span>
									<span
										className="bp-stack-preview__chevron"
										aria-hidden="true"
									/>
								</div>
								{ isOpen ? (
									<div className="bp-stack-preview__panel">
										<div className="bp-stack-preview__mock-row" />
										<div className="bp-stack-preview__mock-row bp-stack-preview__mock-row--short" />
										<div className="bp-stack-preview__mock-cta" />
									</div>
								) : null }
							</li>
						);
					} ) }
				</ul>
			</div>
		</div>
	);
}

export default function SettingsPanel() {
	const cfg = getOffersAdminConfig();
	const { upgradeUrl } = cfg;
	const [ settings, setSettings ] = useState( () =>
		initialSettings( cfg.settings )
	);
	const [ deleteData, setDeleteData ] = useState( cfg.deleteData === 'yes' );
	const [ saving, setSaving ] = useState( false );
	const [ toast, setToast ] = useState( null );

	const dismissToast = useCallback( () => {
		setToast( null );
	}, [] );

	const selectedPreset = useMemo(
		() => activePresetId( settings ),
		[ settings ]
	);

	const patch = ( key, value ) => {
		setSettings( ( prev ) => ( { ...prev, [ key ]: value } ) );
	};

	const applyPreset = ( preset ) => {
		setSettings( ( prev ) => ( {
			...prev,
			stack_accent: preset.stack_accent,
			stack_header_bg: preset.stack_header_bg,
			stack_border: preset.stack_border,
			stack_text: preset.stack_text,
			stack_accent_text: preset.stack_accent_text,
			stack_radius: preset.stack_radius,
		} ) );
	};

	const onSave = async ( event ) => {
		event.preventDefault();
		setSaving( true );
		setToast( null );
		try {
			const nonce = cfg.settingsNonce || '';
			if ( ! nonce ) {
				throw new Error(
					'Missing security token. Reload the page and try again.'
				);
			}
			const payload = {
				...cfg.settings,
				default_position: settings.default_position,
				auto_placement: 'yes',
				bundle_overlaps: settings.bundle_overlaps,
				stack_heading: settings.stack_heading,
				stack_accent: settings.stack_accent,
				stack_header_bg: settings.stack_header_bg,
				stack_border: settings.stack_border,
				stack_text: settings.stack_text,
				stack_accent_text: settings.stack_accent_text,
				stack_radius: String( settings.stack_radius ),
				stack_open_first: settings.stack_open_first ? 'yes' : 'no',
			};
			const body = new FormData();
			body.append( 'action', 'offerkit_save_settings' );
			body.append( 'nonce', nonce );
			body.append( 'settings', JSON.stringify( payload ) );
			body.append( 'delete_data', deleteData ? 'yes' : 'no' );

			const response = await fetch( cfg.ajaxUrl, {
				method: 'POST',
				body,
				credentials: 'same-origin',
			} );
			const json = await response.json();
			if ( ! response.ok || ! json?.success ) {
				throw new Error(
					json?.data?.message ||
						cfg.strings?.saveError ||
						'Save failed.'
				);
			}
			if ( json.data?.settings ) {
				setSettings( initialSettings( json.data.settings ) );
			}
			setToast( {
				status: 'success',
				title: 'Settings saved',
				message:
					json.data?.message ||
					cfg.strings?.settingsSaved ||
					'Your storefront settings were updated.',
			} );
		} catch ( err ) {
			setToast( {
				status: 'error',
				title: 'Could not save',
				message: err?.message || 'Save failed.',
			} );
		} finally {
			setSaving( false );
		}
	};

	return (
		<div className="bp-panel bp-panel--settings">
			{ toast ? (
				<WizardToast
					status={ toast.status }
					title={ toast.title }
					message={ toast.message }
					onDismiss={ dismissToast }
				/>
			) : null }

			<header className="bp-settings-header">
				<div>
					<h2>Settings</h2>
					<p>
						Choose where offers appear and how multiple offers are
						grouped on product pages.
					</p>
				</div>
			</header>

			<form onSubmit={ onSave } className="bp-settings-form">
				<section className="bp-card bp-settings-section">
					<div className="bp-settings-section__heading">
						<span className="bp-settings-section__step">1</span>
						<div>
							<h3>Product page placement</h3>
							<p>
								Choose when and where shoppers see your offers.
							</p>
						</div>
					</div>

					<div className="bp-settings-placement">
						<p className="description">
							OfferKit automatically adds eligible offers to the
							selected product-page location.
						</p>
						{ upgradeUrl ? (
							<div className="bp-settings-plan-note">
								<span>
									Manual placement is available on Pro.
								</span>
								<a href={ upgradeUrl }>View plans</a>
							</div>
						) : null }
						<div className="bp-settings-placement__fields">
							<SelectControl
								label="Offer location"
								className="bp-select"
								value={ settings.default_position }
								options={ PLACEMENT_OPTIONS }
								onChange={ ( v ) =>
									patch( 'default_position', v )
								}
								__nextHasNoMarginBottom
								__next40pxDefaultSize
							/>
							<SelectControl
								label="If several offers match"
								className="bp-select"
								value={ settings.bundle_overlaps }
								options={ [
									{
										label: 'Show every matching offer',
										value: 'allow',
									},
									{
										label: 'Show the first offer only',
										value: 'prevent',
									},
								] }
								onChange={ ( v ) =>
									patch( 'bundle_overlaps', v )
								}
								__nextHasNoMarginBottom
								__next40pxDefaultSize
							/>
						</div>
					</div>
				</section>

				<section className="bp-card bp-settings-section bp-settings-stack">
					<div className="bp-settings-section__heading">
						<span className="bp-settings-section__step">2</span>
						<div>
							<h3>Offer group appearance</h3>
							<p>
								Style the group shoppers see when several offers
								match one product.
							</p>
						</div>
					</div>

					<div className="bp-settings-stack__layout">
						<div className="bp-settings-stack__controls">
							<PresetRail
								presets={ STACK_PRESETS }
								selectedId={ selectedPreset }
								onSelect={ applyPreset }
							/>

							<TextControl
								label="Group heading"
								value={ settings.stack_heading }
								onChange={ ( v ) =>
									patch( 'stack_heading', v )
								}
								__nextHasNoMarginBottom
								__next40pxDefaultSize
							/>
							<ToggleControl
								label="Open the first offer"
								help="Shoppers see its details immediately."
								checked={ !! settings.stack_open_first }
								onChange={ ( value ) =>
									patch( 'stack_open_first', !! value )
								}
							/>

							<details className="bp-settings-advanced">
								<summary>Custom colours and corners</summary>
								<div className="bp-settings-advanced__body">
									<div className="bp-settings-colors">
										<label
											className="bp-settings-color"
											htmlFor="bp-stack-accent"
										>
											<span>Accent</span>
											<input
												id="bp-stack-accent"
												type="color"
												value={ settings.stack_accent }
												onChange={ ( e ) =>
													patch(
														'stack_accent',
														e.target.value
													)
												}
											/>
										</label>
										<label
											className="bp-settings-color"
											htmlFor="bp-stack-header-bg"
										>
											<span>Header background</span>
											<input
												id="bp-stack-header-bg"
												type="color"
												value={
													settings.stack_header_bg
												}
												onChange={ ( e ) =>
													patch(
														'stack_header_bg',
														e.target.value
													)
												}
											/>
										</label>
										<label
											className="bp-settings-color"
											htmlFor="bp-stack-border"
										>
											<span>Border</span>
											<input
												id="bp-stack-border"
												type="color"
												value={ settings.stack_border }
												onChange={ ( e ) =>
													patch(
														'stack_border',
														e.target.value
													)
												}
											/>
										</label>
										<label
											className="bp-settings-color"
											htmlFor="bp-stack-text"
										>
											<span>Text</span>
											<input
												id="bp-stack-text"
												type="color"
												value={ settings.stack_text }
												onChange={ ( e ) =>
													patch(
														'stack_text',
														e.target.value
													)
												}
											/>
										</label>
									</div>
									<RangeControl
										label="Roundness"
										value={ settings.stack_radius }
										onChange={ ( v ) =>
											patch(
												'stack_radius',
												Number( v ) || 0
											)
										}
										min={ 0 }
										max={ 32 }
										__nextHasNoMarginBottom
										__next40pxDefaultSize
									/>
								</div>
							</details>
						</div>

						<StackPreview settings={ settings } />
					</div>
				</section>

				<section className="bp-card bp-settings-section bp-settings-data">
					<div className="bp-settings-section__heading">
						<span className="bp-settings-section__step">3</span>
						<div>
							<h3>Data on uninstall</h3>
							<p>Choose what happens if OfferKit is deleted.</p>
						</div>
					</div>
					<div className="bp-settings-data__control">
						<CheckboxControl
							label="Remove plugin settings and temporary data"
							help={
								deleteData
									? 'Bundle configurations will be permanently deleted and bundle product shells moved to Trash.'
									: 'Bundle products will become drafts with their configurations intact, ready to review after reinstalling.'
							}
							checked={ deleteData }
							onChange={ setDeleteData }
						/>
					</div>
				</section>

				<div className="bp-settings-form__actions">
					<span>Changes apply to your storefront after saving.</span>
					<Button
						type="submit"
						variant="primary"
						className="bp-btn-save bp-settings-form__save"
						isBusy={ saving }
						disabled={ saving }
					>
						{ cfg.strings?.saveSettings || 'Save settings' }
					</Button>
				</div>
			</form>
		</div>
	);
}
