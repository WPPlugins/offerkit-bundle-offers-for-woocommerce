/**
 * Preserve WordPress's rest_route query parameter on plain permalinks.
 * @param {string} base
 * @param {string} path
 */
export function offerUrl( base, path ) {
	if ( /^https?:\/\//.test( path ) ) {
		return path;
	}
	const url = new URL( base, window.location.href );
	const [ route, query ] = path.split( '?' );
	const append = ( value ) =>
		value.replace( /\/$/, '' ) + '/' + route.replace( /^\//, '' );
	if ( url.searchParams.has( 'rest_route' ) ) {
		url.searchParams.set(
			'rest_route',
			append( url.searchParams.get( 'rest_route' ) )
		);
	} else {
		url.pathname = append( url.pathname );
	}
	new URLSearchParams( query ).forEach( ( value, key ) =>
		url.searchParams.append( key, value )
	);
	return url.href;
}

/**
 * Mirror the initial variation chosen by the storefront.
 * @param {Object} item
 */
export function previewProduct( item ) {
	const meta = item?._meta || {};
	const options = Array.isArray( meta.variations ) ? meta.variations : [];
	const chosen = options.find(
		( option ) => Number( option.id ) === Number( item.variationId )
	);
	if ( ! item?.shopperChoosesVariation ) {
		return chosen || meta;
	}
	const available = ( option ) =>
		option &&
		option.stock_status !== 'outofstock' &&
		option.selectable !== false;
	return available( chosen )
		? chosen
		: options.find( available ) || { ...meta, stock_status: 'outofstock' };
}

export function bundleProblem( items ) {
	for ( const item of items ) {
		const label = item?._meta?.name || 'this product';
		if (
			item?._meta?.type === 'variable' &&
			! item.shopperChoosesVariation &&
			! Number( item.variationId )
		) {
			return (
				'Choose a variation for ' + label + ' or let shoppers choose.'
			);
		}
		const qty = Number( item?.defaultQuantity ?? 1 );
		const min = Number( item?.minimumQuantity ?? 1 );
		const max = Number( item?.maximumQuantity ?? 0 );
		if (
			! [ qty, min, max ].every( Number.isInteger ) ||
			qty < min ||
			min < 1 ||
			max < 0 ||
			( max && qty > max )
		) {
			return 'Check the starting quantity and limits for ' + label + '.';
		}
	}
	return '';
}
