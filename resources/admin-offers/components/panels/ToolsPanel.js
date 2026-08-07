/**
 * Tools — backup/restore and diagnostics.
 */

import { useEffect, useMemo, useState } from '@wordpress/element';
import { Button, SelectControl, Spinner } from '@wordpress/components';
import { fetchOffers, getOffersAdminConfig } from '../../api';

/**
 * @param {File|null} file
 * @return {string} Display name for the selected file.
 */
function fileLabel( file ) {
	if ( ! file ) {
		return 'No file chosen';
	}
	return file.name || 'Selected file';
}

export default function ToolsPanel() {
	const { diagnostics, tools, upgradeUrl } = getOffersAdminConfig();
	const rows = Array.isArray( diagnostics )
		? diagnostics
		: Object.keys( diagnostics || {} ).map( ( label ) => ( {
				label,
				value: diagnostics[ label ],
		  } ) );
	const t = tools || {};

	const [ offers, setOffers ] = useState( [] );
	const [ loadingOffers, setLoadingOffers ] = useState( true );
	const [ exportId, setExportId ] = useState( '' );
	const [ importId, setImportId ] = useState( '' );
	const [ importFile, setImportFile ] = useState( null );

	useEffect( () => {
		let cancelled = false;
		( async () => {
			setLoadingOffers( true );
			try {
				const data = await fetchOffers();
				if ( cancelled ) {
					return;
				}
				const list = Array.isArray( data?.offers ) ? data.offers : [];
				setOffers( list.filter( ( o ) => o && o.kind === 'kit' ) );
			} catch ( err ) {
				if ( ! cancelled ) {
					setOffers( [] );
				}
			} finally {
				if ( ! cancelled ) {
					setLoadingOffers( false );
				}
			}
		} )();
		return () => {
			cancelled = true;
		};
	}, [] );

	const options = useMemo( () => {
		const base = [ { label: 'Select a bundle…', value: '' } ];
		return base.concat(
			offers.map( ( offer ) => ( {
				label: `${ offer.name || `Offer #${ offer.id }` } (#${
					offer.id
				})`,
				value: String( offer.id ),
			} ) )
		);
	}, [ offers ] );

	const upgradeHref = upgradeUrl;

	return (
		<div className="bp-panel">
			<section className="bp-card">
				<h2>Backup & restore</h2>
				<p className="description">
					Move bundle configuration between sites with JSON.
				</p>

				{ loadingOffers && (
					<p className="bp-configure__status">
						<Spinner /> Loading bundles…
					</p>
				) }

				{ ! loadingOffers && offers.length === 0 && (
					<p className="description">
						Create a bundle offer first — then you can export or
						import its configuration here.
					</p>
				) }

				<div className="bp-tools-grid">
					<form
						method="post"
						action={ t.adminPostUrl }
						className="bp-tool-card"
					>
						<input
							type="hidden"
							name="action"
							value={ t.exportAction }
						/>
						<input
							type="hidden"
							name="offerkit_export_nonce"
							value={ t.exportNonce }
						/>
						<input
							type="hidden"
							name="product_id"
							value={ exportId }
						/>
						<h3>Export JSON</h3>
						<p>
							Choose a bundle and download its configuration as
							JSON.
						</p>
						<SelectControl
							label="Bundle"
							value={ exportId }
							options={ options }
							onChange={ setExportId }
							__nextHasNoMarginBottom
							__next40pxDefaultSize
						/>
						<Button
							type="submit"
							variant="primary"
							disabled={ ! exportId }
						>
							Download JSON
						</Button>
					</form>

					<form
						method="post"
						action={ t.adminPostUrl }
						encType="multipart/form-data"
						className="bp-tool-card"
					>
						<input
							type="hidden"
							name="action"
							value={ t.importAction }
						/>
						<input
							type="hidden"
							name="offerkit_import_nonce"
							value={ t.importNonce }
						/>
						<input
							type="hidden"
							name="product_id"
							value={ importId }
						/>
						<h3>Import JSON</h3>
						<p>
							Choose the target bundle, then upload a previously
							exported JSON file.
						</p>
						<SelectControl
							label="Target bundle"
							value={ importId }
							options={ options }
							onChange={ setImportId }
							__nextHasNoMarginBottom
							__next40pxDefaultSize
						/>
						<label
							className="bp-file-field"
							htmlFor="offerkit-json-file"
						>
							<span className="bp-file-field__label">
								JSON file
							</span>
							<span className="bp-file-field__control">
								<span className="bp-file-field__btn">
									Choose file
								</span>
								<span className="bp-file-field__name">
									{ fileLabel( importFile ) }
								</span>
								<input
									id="offerkit-json-file"
									type="file"
									name="offerkit_json"
									accept="application/json,.json"
									required
									onChange={ ( event ) =>
										setImportFile(
											event.target.files?.[ 0 ] || null
										)
									}
								/>
							</span>
						</label>
						<Button
							type="submit"
							variant="secondary"
							disabled={ ! importId }
						>
							Import onto product
						</Button>
					</form>
				</div>

				<div className="bp-tools-pro-lock bp-tools-pro-lock--csv">
					<p>
						CSV bulk import and export is available in OfferKit Pro.
					</p>
					{ upgradeHref ? (
						<Button variant="secondary" href={ upgradeHref }>
							Upgrade to Pro
						</Button>
					) : null }
				</div>
			</section>

			<section className="bp-card">
				<h2>Diagnostics</h2>
				<p className="description">
					Environment snapshot for support and troubleshooting.
				</p>
				{ rows.length === 0 ? (
					<p className="description">
						Diagnostics could not be loaded. Reload the page, or
						confirm OfferKit is fully activated with WooCommerce.
					</p>
				) : (
					<table className="bp-table bp-table--modern">
						<tbody>
							{ rows.map( ( row ) => (
								<tr key={ row.label }>
									<th scope="row">{ row.label }</th>
									<td>
										<code>{ row.value }</code>
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
				) }
			</section>
		</div>
	);
}
