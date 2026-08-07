const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const fs = require( 'fs' );
const path = require( 'path' );

/**
 * Multi-entrypoint build for Free + Pro assets.
 *
 * Output:
 *   build/free/{admin,storefront}.{js,css,asset.php}
 *   build/pro/{admin-pro,storefront-pro,analytics,blocks}.{js,css,asset.php}
 */
const entries = {
	'free/admin': path.resolve( process.cwd(), 'resources/admin/index.js' ),
	'free/admin-offers': path.resolve(
		process.cwd(),
		'resources/admin-offers/index.js'
	),
	'free/storefront': path.resolve(
		process.cwd(),
		'resources/storefront/index.js'
	),
	'free/dashboard-widget': path.resolve(
		process.cwd(),
		'resources/dashboard-widget/index.js'
	),
};

if ( fs.existsSync( path.resolve( process.cwd(), 'resources/pro' ) ) ) {
	Object.assign( entries, {
		'pro/admin-offers-pro': path.resolve(
			process.cwd(),
			'resources/pro/admin-offers-full/index.js'
		),
		'pro/blocks': path.resolve(
			process.cwd(),
			'resources/pro/blocks/index.js'
		),
		'pro/admin-pro': path.resolve(
			process.cwd(),
			'resources/pro/admin-pro/index.js'
		),
		'pro/storefront-pro': path.resolve(
			process.cwd(),
			'resources/pro/storefront-pro/index.js'
		),
		'pro/storefront-full': path.resolve(
			process.cwd(),
			'resources/pro/storefront-full/index.js'
		),
		'pro/analytics': path.resolve(
			process.cwd(),
			'resources/pro/analytics/index.js'
		),
	} );
}

module.exports = {
	...defaultConfig,
	entry: entries,
	output: {
		...defaultConfig.output,
		path: path.resolve( process.cwd(), 'build' ),
	},
	module: {
		...defaultConfig.module,
		rules: defaultConfig.module.rules.map( ( rule ) => {
			if (
				rule.type !== 'asset/resource' ||
				! String( rule.test ).includes( 'png' )
			) {
				return rule;
			}

			return {
				...rule,
				generator: {
					...rule.generator,
					/*
					 * Keep generated images inside the same Free/Pro boundary
					 * as their source. Freemius removes build/pro from Free.
					 */
					filename: ( pathData ) => {
						const resource =
							pathData &&
							pathData.module &&
							typeof pathData.module.resource === 'string'
								? pathData.module.resource
								: '';
						const normalized = resource.replace( /\\/g, '/' );
						const scope = normalized.includes( '/resources/pro/' )
							? 'pro'
							: 'free';

						return `${ scope }/images/[name].[contenthash:8][ext]`;
					},
				},
			};
		} ),
	},
	optimization: {
		...defaultConfig.optimization,
		// Keep every dependency inside its Free or Pro entry bundle. Shared chunks
		// would otherwise land at build/*.js and survive Freemius stripping.
		splitChunks: false,
		runtimeChunk: false,
	},
};
