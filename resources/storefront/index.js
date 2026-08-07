/**
 * OfferKit storefront (free) — selection sync + live summary preview.
 */
import './index.scss';

const rootSelector = '[data-offerkit-storefront]';

/**
 * @param {HTMLElement} root
 * @return {object[]}
 */
function collectSelection( root ) {
	const items = [];
	root.querySelectorAll( '[data-offerkit-item]' ).forEach( ( el ) => {
		const required = el.dataset.required === '1';
		const optional = el.querySelector( '[data-offerkit-optional]' );
		const selected = required || ( optional ? optional.checked : true );
		const qtyInput = el.querySelector( '[data-offerkit-qty]' );
		const quantity = qtyInput ? parseInt( qtyInput.value, 10 ) || 0 : 0;
		const variationSelect = el.querySelector( '[data-offerkit-variation]' );
		if ( variationSelect ) {
			el.dataset.variationId = String(
				parseInt( variationSelect.value, 10 ) || 0
			);
		}
		// Omit unchecked optionals — cart resolves qty with max(1, …).
		if ( ! selected || quantity < 1 ) {
			return;
		}
		items.push( {
			id: el.dataset.itemId || '',
			productId: parseInt( el.dataset.productId, 10 ) || 0,
			variationId: parseInt( el.dataset.variationId, 10 ) || 0,
			quantity,
			required,
		} );
	} );
	return items;
}

/**
 * @param {HTMLElement} root
 * @param {object[]}    selected
 */
function syncHiddenField( root, selected ) {
	const input = root.querySelector( '[data-offerkit-selected]' );
	if ( input ) {
		input.value = JSON.stringify( selected );
	}
}

/**
 * Lightweight client preview from localized line unit prices (server still authoritative on add).
 *
 * @param {HTMLElement} root
 * @param {object[]}    selected
 * @param {Object}      cfg
 */
function clientPreview( root, selected, cfg ) {
	const decimals =
		typeof cfg.priceDecimals === 'number' ? cfg.priceDecimals : 2;
	let subtotal = 0;
	let count = 0;

	selected.forEach( ( row ) => {
		if ( row.quantity < 1 ) {
			return;
		}
		count += 1;
		const el = Array.from(
			root.querySelectorAll( '[data-offerkit-item][data-item-id]' )
		).find( ( node ) => node.dataset.itemId === String( row.id ) );
		const unit = el ? parseFloat( el.dataset.unitPrice || '0' ) : 0;
		subtotal += unit * row.quantity;
	} );

	const pricing = cfg.pricing || {};
	let total = subtotal;
	let discount = 0;
	const method = pricing.method || 'component_sum';
	const discountType = pricing.discountType || 'none';
	const discountValue = parseFloat( pricing.discountValue || 0 ) || 0;

	if (
		method === 'fixed' &&
		pricing.fixedPrice !== null &&
		pricing.fixedPrice !== undefined
	) {
		total = parseFloat( pricing.fixedPrice ) || 0;
		discount = Math.max( 0, subtotal - total );
	} else if ( method === 'percentage' || discountType === 'percentage' ) {
		discount = ( subtotal * discountValue ) / 100;
		total = Math.max( 0, subtotal - discount );
	} else if ( method === 'fixed_discount' || discountType === 'fixed' ) {
		discount = Math.min( subtotal, discountValue );
		total = Math.max( 0, subtotal - discount );
	}

	const savingsPercent =
		subtotal > 0 && discount > 0
			? Math.round( ( discount / subtotal ) * 100 )
			: 0;

	updateSummary( root, {
		selected_count: count,
		subtotal_html: formatMoney( subtotal, cfg, decimals ),
		savings_html: formatMoney( discount, cfg, decimals ),
		total_html: formatMoney( total, cfg, decimals ),
		total_plain: formatMoney( total, cfg, decimals ),
		savings_percent: savingsPercent,
		has_discount: discount > 0.0001,
		errors: [],
	} );
}

/**
 * @param {number} amount
 * @param {Object} cfg
 * @param {number} decimals
 * @return {string}
 */
function formatMoney( amount, cfg, decimals ) {
	const value = Number( amount ).toFixed( decimals );
	if ( cfg.currencyFormat && typeof cfg.currencyFormat === 'string' ) {
		return decodeEntities( cfg.currencyFormat.replace( '%s', value ) );
	}
	const symbol = cfg.currencySymbol || '';
	return symbol ? `${ symbol }${ value }` : value;
}

/**
 * Decode HTML entities and strip tags from price HTML.
 *
 * @param {string} html
 * @return {string}
 */
function decodeEntities( html ) {
	const raw = String( html || '' )
		.replace( /<[^>]+>/g, ' ' )
		.replace( /\s+/g, ' ' )
		.trim();
	if ( ! raw ) {
		return '';
	}
	const el = document.createElement( 'textarea' );
	el.innerHTML = raw;
	return el.value.trim();
}

/**
 * @param {HTMLElement} root
 * @param {Object}      data
 */
function updateSummary( root, data ) {
	const subEl = root.querySelector( '[data-offerkit-subtotal]' );
	const totalEl = root.querySelector( '[data-offerkit-total]' );
	const errEl = root.querySelector( '[data-offerkit-errors]' );
	const badge = root.querySelector( '[data-offerkit-save-badge]' );
	const ctaLabel = root.querySelector( '[data-offerkit-cta-label]' );
	const cta = root.querySelector( '[data-offerkit-cta]' );

	if ( subEl && data.subtotal_html ) {
		subEl.innerHTML = data.subtotal_html;
		const showWas = Boolean( data.has_discount );
		subEl.hidden = ! showWas;
		subEl.classList.toggle( 'is-hidden', ! showWas );
	}
	if ( totalEl && data.total_html ) {
		totalEl.innerHTML = data.total_html;
	}
	if ( badge ) {
		const pct = parseInt( data.savings_percent, 10 ) || 0;
		if ( pct > 0 ) {
			badge.hidden = false;
			badge.classList.remove( 'is-hidden' );
			badge.textContent = `Save ${ pct }%`;
		} else {
			badge.hidden = true;
			badge.classList.add( 'is-hidden' );
			badge.textContent = '';
		}
	}
	if ( ctaLabel && data.total_html ) {
		const buttonText =
			( cta && cta.dataset.buttonText ) || 'Add Bundle to Cart';
		const plain = data.total_plain || decodeEntities( data.total_html );
		ctaLabel.textContent = plain
			? `${ buttonText } · ${ plain }`
			: buttonText;
	}
	if ( errEl ) {
		const errors = Array.isArray( data.errors ) ? data.errors : [];
		errEl.classList.toggle( 'has-errors', errors.length > 0 );
		if ( ! errors.length ) {
			errEl.innerHTML = '';
		} else {
			errEl.innerHTML =
				'<ul class="offerkit-summary__error-list">' +
				errors
					.map( ( e ) => `<li>${ escapeHtml( String( e ) ) }</li>` )
					.join( '' ) +
				'</ul>';
		}
	}
	syncCtaAvailability( root );
}

/**
 * @param {string} str
 * @return {string}
 */
function escapeHtml( str ) {
	return str
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' )
		.replace( /"/g, '&quot;' );
}

/**
 * @param {HTMLElement} root
 * @param {object[]}    selected
 * @param {Object}      cfg
 * @return {Promise<void>}
 */
async function restPreview( root, selected, cfg ) {
	const productId =
		parseInt( root.dataset.productId || '', 10 ) || cfg.productId || 0;
	if ( ! cfg.restUrl || ! productId ) {
		clientPreview( root, selected, cfg );
		return;
	}

	const url = `${ cfg.restUrl.replace(
		/\/$/,
		''
	) }/bundles/${ productId }/price-preview`;
	// Preview this offer's own quantity, not the host product's qty input.
	const quantity = Math.max(
		1,
		parseInt( root.dataset.bpQuantity || '1', 10 ) || 1
	);

	try {
		const res = await fetch( url, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				Accept: 'application/json',
			},
			credentials: 'same-origin',
			body: JSON.stringify( { selected, quantity } ),
		} );
		if ( ! res.ok ) {
			throw new Error( 'preview failed' );
		}
		const data = await res.json();
		const subtotal = parseFloat( data.subtotal ) || 0;
		const discount = parseFloat( data.discount_total || data.savings ) || 0;
		updateSummary( root, {
			...data,
			savings_percent:
				subtotal > 0 && discount > 0
					? Math.round( ( discount / subtotal ) * 100 )
					: 0,
			has_discount: discount > 0.0001,
		} );
	} catch ( e ) {
		clientPreview( root, selected, cfg );
	}
}

/**
 * @param {HTMLElement} root
 */
function refreshQtyDisabled( root ) {
	root.querySelectorAll( '[data-offerkit-item]' ).forEach( ( el ) => {
		const required = el.dataset.required === '1';
		const optional = el.querySelector( '[data-offerkit-optional]' );
		const enabled = required || ( optional && optional.checked );
		el.querySelectorAll(
			'[data-offerkit-qty], [data-offerkit-qty-step], [data-offerkit-variation]'
		).forEach( ( control ) => {
			control.disabled = ! enabled;
		} );
	} );
}

/**
 * Disable ATC when any selected/required item (or variation) is out of stock.
 *
 * @param {HTMLElement} root
 */
function syncCtaAvailability( root ) {
	const cta = root.querySelector( '[data-offerkit-cta]' );
	const ctaLabel = root.querySelector( '[data-offerkit-cta-label]' );
	if ( ! cta || cta.classList.contains( 'is-loading' ) ) {
		return;
	}

	// Server already marked the offer unavailable (OOS / backorder components).
	if ( root.getAttribute( 'data-available' ) === '0' ) {
		cta.disabled = true;
		if ( ctaLabel ) {
			ctaLabel.textContent = 'Unavailable';
		}
		return;
	}

	let available = true;
	root.querySelectorAll( '[data-offerkit-item]' ).forEach( ( el ) => {
		const optional = el.querySelector( '[data-offerkit-optional]' );
		if ( optional && ! optional.checked ) {
			return;
		}
		const select = el.querySelector( '[data-offerkit-variation]' );
		if ( select ) {
			const option =
				select.selectedOptions && select.selectedOptions[ 0 ];
			if ( option && option.getAttribute( 'data-in-stock' ) === '0' ) {
				available = false;
			}
			return;
		}
		if ( el.dataset.inStock === '0' ) {
			available = false;
		}
	} );

	cta.disabled = ! available;
	if ( ! ctaLabel ) {
		return;
	}
	if ( ! available ) {
		ctaLabel.textContent = 'Unavailable';
		return;
	}
	// Restore a price label when stock comes back (preview will refine it).
	if (
		ctaLabel.textContent === 'Unavailable' ||
		ctaLabel.textContent === 'Out of stock'
	) {
		const buttonText = cta.dataset.buttonText || 'Add to Cart';
		ctaLabel.textContent = buttonText;
	}
}

/**
 * Apply selected variation price onto the item row.
 *
 * @param {HTMLSelectElement} select
 */
function applyVariationChoice( select ) {
	const item = select.closest( '[data-offerkit-item]' );
	if ( ! item ) {
		return;
	}
	const option = select.selectedOptions && select.selectedOptions[ 0 ];
	const variationId = parseInt( select.value, 10 ) || 0;
	item.dataset.variationId = String( variationId );
	if ( option ) {
		const unit = option.getAttribute( 'data-unit-price' );
		if ( unit !== null ) {
			item.dataset.unitPrice = unit;
		}
		const inStock = option.getAttribute( 'data-in-stock' );
		if ( inStock !== null ) {
			item.dataset.inStock = inStock;
		}
		const priceNow = item.querySelector( '.offerkit-item__price-now' );
		const priceRow = item.querySelector( '[data-offerkit-item-price]' );
		const priceHtml = option.getAttribute( 'data-price-html' );
		if ( priceHtml ) {
			if ( priceNow ) {
				priceNow.textContent = priceHtml;
			} else if ( priceRow ) {
				priceRow.textContent = priceHtml;
			}
		}
	}
}

/**
 * Find the product add-to-cart form (offer may render outside it).
 *
 * @param {HTMLElement} root
 * @return {HTMLFormElement|null}
 */
function findCartForm( root ) {
	return (
		root.closest( 'form.cart' ) ||
		document.querySelector( 'form.cart' ) ||
		null
	);
}

/**
 * Submit the host product cart form as this kit offer.
 *
 * @param {HTMLElement}    root
 * @param {() => object[]} [getSelected]
 */
/**
 * @param {HTMLButtonElement|null} cta
 * @param {boolean}                loading
 */
function setCtaLoading( cta, loading ) {
	if ( ! cta ) {
		return;
	}
	if ( loading ) {
		cta.dataset.bpOriginalHtml = cta.innerHTML;
		cta.disabled = true;
		cta.classList.add( 'is-loading' );
		cta.setAttribute( 'aria-busy', 'true' );
		cta.innerHTML =
			'<span class="offerkit-summary__cta-spinner" aria-hidden="true"></span>' +
			'<span class="offerkit-summary__cta-loading-label">Adding to cart…</span>';
		return;
	}
	cta.classList.remove( 'is-loading' );
	cta.removeAttribute( 'aria-busy' );
	if ( cta.dataset.bpOriginalHtml ) {
		cta.innerHTML = cta.dataset.bpOriginalHtml;
		delete cta.dataset.bpOriginalHtml;
	}
	cta.disabled = false;
}

function submitOfferToCart( root, getSelected ) {
	const cta = root.querySelector( '[data-offerkit-cta]' );

	if ( typeof getSelected === 'function' ) {
		syncHiddenField( root, getSelected() );
	}

	const selectedInput = root.querySelector( '[data-offerkit-selected]' );
	const kitInput = root.querySelector( '[data-offerkit-kit-id]' );
	const kitId =
		( kitInput && kitInput.value ) ||
		( cta && cta.dataset.kitId ) ||
		root.dataset.productId ||
		'';

	if ( ! kitId ) {
		return;
	}

	/*
	 * Submit through a dedicated form rather than the host product's form.cart.
	 * Every offer on a product page shares that one form, so reusing it mixed
	 * this offer's fields with the other offers' hidden inputs and with the host
	 * product's own quantity — adding the wrong offer, at the wrong quantity.
	 */
	const hostForm = findCartForm( root );
	const form = document.createElement( 'form' );
	form.method = 'post';
	form.action =
		( hostForm && hostForm.getAttribute( 'action' ) ) ||
		window.location.href;
	form.style.display = 'none';

	const fields = {
		'add-to-cart': String( kitId ),
		// The offer carries its own quantity; the host qty input belongs to the
		// plain product purchase, not to this bundle.
		quantity: String(
			Math.max( 1, parseInt( root.dataset.bpQuantity || '1', 10 ) || 1 )
		),
		offerkit_selected: selectedInput ? selectedInput.value : '[]',
		offerkit_kit_id: String( kitId ),
	};

	Object.keys( fields ).forEach( ( name ) => {
		const input = document.createElement( 'input' );
		input.type = 'hidden';
		input.name = name;
		input.value = fields[ name ];
		form.appendChild( input );
	} );

	setCtaLoading( cta, true );

	document.body.appendChild( form );
	form.submit();
}

/**
 * @param {HTMLElement}    root
 * @param {() => object[]} getSelected
 */
function bindOfferCta( root, getSelected ) {
	const cta = root.querySelector( '[data-offerkit-cta]' );
	if ( ! cta || cta.dataset.bpCtaBound ) {
		return;
	}
	cta.dataset.bpCtaBound = '1';
	cta.addEventListener( 'click', ( event ) => {
		if ( cta.disabled || cta.classList.contains( 'is-loading' ) ) {
			return;
		}
		event.preventDefault();
		submitOfferToCart( root, getSelected );
	} );
}

/**
 * Accordion: only one offer panel open at a time.
 */
function bindOffersStack() {
	document
		.querySelectorAll( '[data-offerkit-offers-stack]' )
		.forEach( ( stack ) => {
			if ( stack.dataset.bpStackBound ) {
				return;
			}
			stack.dataset.bpStackBound = '1';
			const items = stack.querySelectorAll(
				'[data-offerkit-offer-item]'
			);
			items.forEach( ( item ) => {
				item.addEventListener( 'toggle', () => {
					if ( ! item.open ) {
						return;
					}
					items.forEach( ( other ) => {
						if ( other !== item ) {
							other.open = false;
						}
					} );
				} );
			} );
		} );
}

/**
 * @param {HTMLElement} root
 * @param {Object}      cfg
 */
function bindRoot( root, cfg ) {
	const schedulePreview = debounce( () => {
		const selected = collectSelection( root );
		syncHiddenField( root, selected );
		refreshQtyDisabled( root );
		if ( cfg.useRestPreview ) {
			restPreview( root, selected, cfg );
		} else {
			clientPreview( root, selected, cfg );
		}
	}, 180 );

	root.addEventListener( 'change', ( event ) => {
		const t = event.target;
		if ( ! t ) {
			return;
		}
		if ( t.matches( '[data-offerkit-variation]' ) ) {
			applyVariationChoice( t );
			syncCtaAvailability( root );
			schedulePreview();
			return;
		}
		if (
			t.matches( '[data-offerkit-qty]' ) ||
			t.matches( '[data-offerkit-optional]' )
		) {
			syncCtaAvailability( root );
			schedulePreview();
		}
	} );

	root.addEventListener( 'input', ( event ) => {
		const t = event.target;
		if ( t && t.matches( '[data-offerkit-qty]' ) ) {
			schedulePreview();
		}
	} );

	root.addEventListener( 'click', ( event ) => {
		const btn = event.target.closest( '[data-offerkit-qty-step]' );
		if ( ! btn || ! root.contains( btn ) || btn.disabled ) {
			return;
		}
		event.preventDefault();
		const item = btn.closest( '[data-offerkit-item]' );
		const input = item && item.querySelector( '[data-offerkit-qty]' );
		if ( ! input || input.disabled ) {
			return;
		}
		const step = parseInt( btn.dataset.offerkitQtyStep, 10 ) || 0;
		const min = parseInt( input.min, 10 ) || 0;
		const max = parseInt( input.max, 10 ) || 999;
		let next = ( parseInt( input.value, 10 ) || 0 ) + step;
		next = Math.max( min, Math.min( max, next ) );
		input.value = String( next );
		schedulePreview();
	} );

	const form = findCartForm( root );
	if ( form ) {
		form.addEventListener( 'submit', () => {
			syncHiddenField( root, collectSelection( root ) );
		} );
	}

	bindOfferCta( root, () => collectSelection( root ) );

	root.querySelectorAll( '[data-offerkit-variation]' ).forEach(
		( select ) => {
			applyVariationChoice( select );
		}
	);

	const selected = collectSelection( root );
	syncHiddenField( root, selected );
	refreshQtyDisabled( root );
	syncCtaAvailability( root );
	schedulePreview();
}

/**
 * @param {Function} fn
 * @param {number}   wait
 * @return {Function}
 */
function debounce( fn, wait ) {
	let timer = null;
	return function debounced( ...args ) {
		if ( timer ) {
			clearTimeout( timer );
		}
		timer = setTimeout( () => {
			timer = null;
			fn.apply( this, args );
		}, wait );
	};
}

function init() {
	const cfg =
		typeof window.offerkitStorefront === 'object' &&
		window.offerkitStorefront
			? window.offerkitStorefront
			: {};
	bindOffersStack();
	document.querySelectorAll( rootSelector ).forEach( ( root ) => {
		bindRoot( root, cfg );
	} );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', init );
} else {
	init();
}
