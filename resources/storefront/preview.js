/**
 * Each widget owns its request sequence. Invalidate the old request immediately,
 * even before a new selection has finished debouncing.
 * @param {HTMLElement} root
 * @param {Object}      cfg
 * @param {Function}    render
 */
export function createPreview( root, cfg, render ) {
	let revision = 0;
	let timer;
	const button = root.querySelector( '[data-offerkit-cta]' );
	const retry = root.querySelector( '[data-offerkit-retry]' );
	const errors = root.querySelector( '[data-offerkit-errors]' );
	const product = Number( root.dataset.productId ) || cfg.productId;

	function status( message, canRetry = false ) {
		root.setAttribute( 'aria-busy', 'false' );
		root.classList.add( 'offerkit-preview-failed' );
		if ( errors ) {
			errors.classList.add( 'has-errors' );
			errors.textContent = message;
		}
		if ( retry ) {
			retry.hidden = ! canRetry;
		}
	}

	async function fetchPrice( selected, current ) {
		const controller = new AbortController();
		const timeout = setTimeout( () => controller.abort(), 12000 );
		try {
			const url =
				cfg.restUrl.replace( /\/$/, '' ) +
				'/bundles/' +
				product +
				'/price-preview';
			const response = await fetch( url, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					Accept: 'application/json',
				},
				credentials: 'same-origin',
				signal: controller.signal,
				body: JSON.stringify( {
					selected,
					quantity: Math.max(
						1,
						Number( root.dataset.bpQuantity ) || 1
					),
				} ),
			} );
			const data = await response.json();
			if ( revision !== current ) {
				return;
			}
			if (
				! response.ok ||
				! data.total_html ||
				typeof data.is_available !== 'boolean'
			) {
				throw new Error();
			}
			const discount = Number( data.discount_total || data.savings ) || 0;
			root.dataset.available = data.is_available ? '1' : '0';
			root.classList.toggle(
				'offerkit-storefront--unavailable',
				! data.is_available
			);
			root.setAttribute( 'aria-busy', 'false' );
			root.classList.remove( 'offerkit-preview-failed' );
			render( root, {
				...data,
				savings_percent:
					data.subtotal > 0 && discount > 0
						? Math.round( ( discount / data.subtotal ) * 100 )
						: 0,
				has_discount: discount > 0.0001,
			} );
		} catch {
			if ( revision === current ) {
				status(
					cfg.strings?.previewError ||
						'Could not update the price. Please try again.',
					true
				);
			}
		} finally {
			clearTimeout( timeout );
		}
	}

	return ( selected ) => {
		const current = ++revision;
		clearTimeout( timer );
		if ( retry ) {
			retry.hidden = true;
		}
		if ( button ) {
			button.disabled = true;
			const label = button.querySelector( '[data-offerkit-cta-label]' );
			if ( label ) {
				label.textContent = button.dataset.buttonText;
			}
		}
		if (
			! selected.length ||
			root.querySelector( '[data-offerkit-qty]:enabled:invalid' ) ||
			Array.from(
				root.querySelectorAll(
					'input[type="number"][data-offerkit-qty]:enabled'
				)
			).some( ( input ) => ! input.value )
		) {
			status(
				cfg.strings?.quantityError ||
					'Check the quantities in this bundle.'
			);
			return;
		}
		root.setAttribute( 'aria-busy', 'true' );
		timer = setTimeout( () => fetchPrice( selected, current ), 180 );
	};
}

export function refreshDetails( root, data, showSavings ) {
	const count = root.querySelector( '[data-offerkit-count]' );
	if ( count && data.count_label ) {
		count.textContent = data.count_label;
	}
	const max = root.querySelector( '[data-offerkit-max]' );
	if ( max && data.stock_label !== undefined ) {
		max.hidden = ! data.stock_label;
		max.textContent = data.stock_label;
	}
	root.querySelectorAll( '[data-offerkit-item]' ).forEach( ( item ) => {
		const quantity = item.querySelector( '[data-offerkit-qty]' );
		const badge = item.querySelector( '.offerkit-item__qty-badge' );
		if ( quantity && badge ) {
			badge.textContent = badge.textContent
				.trim()
				.replace( /[0-9]+/, quantity.value );
		}
		const price = item.querySelector( '.offerkit-item__price-now' );
		const was = item.querySelector( '.offerkit-item__price-was' );
		const selected = item.querySelector(
			'[data-offerkit-variation] option:checked'
		);
		if ( ! price || ! data.unit_html ) {
			return;
		}
		const unit = data.unit_html[ item.dataset.itemId ];
		if ( was ) {
			if ( selected ) {
				was.textContent = selected.dataset.priceHtml;
			}
			was.hidden = ! ( showSavings && unit && data.has_discount );
		}
		if ( unit ) {
			price.innerHTML = unit;
		} else if ( was ) {
			price.textContent = was.textContent;
		}
	} );
}
