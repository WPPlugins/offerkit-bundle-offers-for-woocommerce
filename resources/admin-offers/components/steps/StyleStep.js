/**
 * Wizard step 3 — style presets + fine-tune.
 */

import {
	Button,
	RangeControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { Check } from 'lucide-react';
import { PRESETS, getPresetSwatches, DEFAULT_COLORS } from '../../presets';
import { getOffersAdminConfig } from '../../api';

/** Fine-tune colour fields shown in the form. */
const COLOR_FIELDS = [
	{ key: 'buttonBg', label: 'Button / accent' },
	{ key: 'badgeBg', label: 'Badge background' },
	{ key: 'offerBg', label: 'Offer background' },
	{ key: 'border', label: 'Border' },
	{ key: 'text', label: 'Text' },
	{ key: 'buttonText', label: 'Button text colour' },
	{ key: 'badgeText', label: 'Badge text' },
];

/**
 * Patch draft.style immutably.
 *
 * @param {Function}        setDraft Draft updater.
 * @param {Object|Function} patch    Partial style or updater.
 */
function updateStyle( setDraft, patch ) {
	setDraft( ( prev ) => {
		const prevStyle = prev.style || {};
		const nextPatch =
			typeof patch === 'function' ? patch( prevStyle ) : patch;
		return {
			...prev,
			style: {
				...prevStyle,
				...nextPatch,
				colors: {
					...( prevStyle.colors || {} ),
					...( nextPatch.colors || {} ),
				},
			},
		};
	} );
}

/**
 * @param {Object}   props
 * @param {Object}   props.draft    Wizard draft.
 * @param {Function} props.setDraft Draft updater (React setState).
 * @return {JSX.Element}
 */
export default function StyleStep( { draft, setDraft } ) {
	const style = draft.style || {};
	const colors = { ...DEFAULT_COLORS, ...( style.colors || {} ) };
	const selectedPreset = style.preset || '';
	const selectedPresetTitle =
		PRESETS.find( ( preset ) => preset.id === selectedPreset )?.title ||
		'Custom';
	const borderRadius =
		typeof style.borderRadius === 'number' ? style.borderRadius : 8;
	const buttonText = style.buttonText || 'Add Bundle to Cart';

	const selectPreset = ( preset ) => {
		if ( ! preset ) {
			return;
		}
		updateStyle( setDraft, {
			preset: preset.id,
			borderRadius: preset.borderRadius,
			buttonStyle: preset.buttonStyle || 'solid',
			colors: { ...preset.colors },
		} );
	};

	const setColor = ( key, value ) => {
		updateStyle( setDraft, ( prevStyle ) => ( {
			colors: {
				...( prevStyle.colors || {} ),
				[ key ]: value,
			},
		} ) );
	};

	const layout = draft?.display?.layout === 'compact' ? 'compact' : 'stacked';
	const collapsible = !! draft?.display?.collapsible;
	const { upgradeUrl } = getOffersAdminConfig();

	const setDisplay = ( patch ) => {
		setDraft( ( prev ) => ( {
			...prev,
			display: {
				...( prev.display || {} ),
				...patch,
			},
		} ) );
	};

	const setLayout = ( next ) => {
		setDisplay( { layout: next } );
	};

	const supportsLayout = true;

	return (
		<div className="bp-style-step">
			{ supportsLayout && (
				<section className="bp-style-step__section">
					<h3 className="bp-style-step__section-title">Layout</h3>
					<p className="bp-style-step__help">
						Choose how products are displayed.
					</p>
					<div
						className="bp-style-step__layout"
						role="group"
						aria-label="Storefront layout"
					>
						<button
							type="button"
							className={
								'bp-style-step__layout-card' +
								( layout === 'stacked' ? ' is-selected' : '' )
							}
							aria-pressed={ layout === 'stacked' }
							onClick={ () => setLayout( 'stacked' ) }
						>
							{ layout === 'stacked' ? (
								<span
									className="bp-style-step__layout-check"
									aria-hidden="true"
								>
									<svg
										width="10"
										height="8"
										viewBox="0 0 10 8"
										fill="none"
									>
										<path
											d="M1 4L3.5 6.5L9 1"
											stroke="currentColor"
											strokeWidth="1.6"
											strokeLinecap="round"
											strokeLinejoin="round"
										/>
									</svg>
								</span>
							) : null }
							<span className="bp-style-step__layout-title">
								Stacked
							</span>
							<span className="bp-style-step__layout-desc">
								Single-column list
							</span>
						</button>
						<button
							type="button"
							className={
								'bp-style-step__layout-card' +
								( layout === 'compact' ? ' is-selected' : '' )
							}
							aria-pressed={ layout === 'compact' }
							onClick={ () => setLayout( 'compact' ) }
						>
							{ layout === 'compact' ? (
								<span
									className="bp-style-step__layout-check"
									aria-hidden="true"
								>
									<svg
										width="10"
										height="8"
										viewBox="0 0 10 8"
										fill="none"
									>
										<path
											d="M1 4L3.5 6.5L9 1"
											stroke="currentColor"
											strokeWidth="1.6"
											strokeLinecap="round"
											strokeLinejoin="round"
										/>
									</svg>
								</span>
							) : null }
							<span className="bp-style-step__layout-title">
								Grid
							</span>
							<span className="bp-style-step__layout-desc">
								Two-column cards
							</span>
						</button>
					</div>
					<div className="bp-style-step__collapsible">
						<ToggleControl
							label="Collapsible items"
							help="Let shoppers expand or collapse the list."
							checked={ collapsible }
							onChange={ ( value ) =>
								setDisplay( { collapsible: !! value } )
							}
						/>
					</div>
				</section>
			) }

			<details className="bp-style-step__section bp-style-step__preset-disclosure">
				<summary className="bp-style-step__preset-summary">
					<span className="bp-style-step__preset-copy">
						<strong>Presets</strong>
						<small>{ `${ PRESETS.length } styles available` }</small>
					</span>
					<span className="bp-style-step__preset-selected">
						{ selectedPresetTitle }
					</span>
					<span
						className="bp-style-step__preset-chevron"
						aria-hidden="true"
					/>
				</summary>
				<div className="bp-style-step__preset-body">
					<p className="bp-style-step__help">
						Pick a starting look. You can fine-tune colours and
						radius below.
					</p>
					<div className="bp-style-step__grid" role="list">
						{ PRESETS.map( ( preset ) => {
							const selected = selectedPreset === preset.id;
							const swatches = getPresetSwatches( preset );
							const className = [
								'bp-style-step__card',
								selected ? 'is-selected' : '',
							]
								.filter( Boolean )
								.join( ' ' );

							return (
								<div
									key={ preset.id }
									className={ className }
									role="listitem"
								>
									<button
										type="button"
										className="bp-style-step__card-btn"
										aria-pressed={ selected }
										onClick={ () => selectPreset( preset ) }
									>
										{ selected ? (
											<span
												className="bp-style-step__card-check"
												aria-hidden="true"
											>
												<Check
													size={ 15 }
													strokeWidth={ 3 }
												/>
											</span>
										) : null }
										<span
											className="bp-style-step__swatches"
											aria-hidden="true"
										>
											{ swatches.map( ( hex, i ) => (
												<span
													key={ `${ preset.id }-${ i }` }
													className="bp-style-step__swatch"
													style={ {
														backgroundColor: hex,
													} }
												/>
											) ) }
										</span>
										<span className="bp-style-step__card-title">
											{ preset.title }
										</span>
										<span className="bp-style-step__card-desc">
											{ preset.description }
										</span>
									</button>
								</div>
							);
						} ) }
					</div>
				</div>
			</details>

			<section className="bp-style-step__section">
				<h3 className="bp-style-step__section-title">Fine-tune</h3>
				<div className="bp-style-step__fine-tune">
					<TextControl
						label="Button text"
						value={ buttonText }
						onChange={ ( value ) =>
							updateStyle( setDraft, { buttonText: value } )
						}
					/>
					<RangeControl
						label="Corner radius"
						value={ borderRadius }
						onChange={ ( value ) =>
							updateStyle( setDraft, {
								borderRadius:
									typeof value === 'number' ? value : 0,
							} )
						}
						min={ 0 }
						max={ 32 }
						step={ 1 }
						withInputField
					/>
					<div className="bp-style-step__colors">
						{ COLOR_FIELDS.map( ( field ) => (
							<label
								key={ field.key }
								className="bp-style-step__color-field"
								htmlFor={ `bp-style-color-${ field.key }` }
							>
								<span className="bp-style-step__color-label">
									{ field.label }
								</span>
								<span className="bp-style-step__color-input-wrap">
									<input
										id={ `bp-style-color-${ field.key }` }
										type="color"
										value={
											colors[ field.key ] ||
											DEFAULT_COLORS[ field.key ]
										}
										onChange={ ( event ) =>
											setColor(
												field.key,
												event.target.value
											)
										}
										aria-label={ field.label }
									/>
									<code className="bp-style-step__color-hex">
										{ (
											colors[ field.key ] ||
											DEFAULT_COLORS[ field.key ]
										).toLowerCase() }
									</code>
								</span>
							</label>
						) ) }
					</div>
				</div>
			</section>

			<section className="bp-style-step__section">
				<h3 className="bp-style-step__section-title">
					Schedule
					<span className="bp-style-step__pro-badge">Pro</span>
				</h3>
				<p className="bp-style-step__help">
					Run this offer only during a set date range.
				</p>
				<div className="bp-style-step__pro-lock">
					{ upgradeUrl && (
						<Button
							variant="primary"
							href={ upgradeUrl }
							target="_blank"
							rel="noreferrer noopener"
						>
							Upgrade to Pro
						</Button>
					) }
				</div>
			</section>
		</div>
	);
}
