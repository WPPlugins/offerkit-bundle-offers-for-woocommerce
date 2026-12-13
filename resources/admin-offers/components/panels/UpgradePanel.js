/**
 * Free vs Pro upgrade comparison.
 */

import { Button } from '@wordpress/components';
import { getOffersAdminConfig } from '../../api';

function Cell( { value } ) {
	const v = String( value || '' );
	const positive =
		v.toLowerCase() === 'yes' ||
		v.toLowerCase().includes( 'advanced' ) ||
		v.toLowerCase() === 'basics';
	const empty = v === '—' || v === '-' || v === '';
	return (
		<span
			className={
				'bp-compare__cell' +
				( positive ? ' is-yes' : '' ) +
				( empty ? ' is-no' : '' )
			}
		>
			{ empty ? '—' : v }
		</span>
	);
}

export default function UpgradePanel() {
	const { upgradeRows, checkoutUrl, trialUrl } = getOffersAdminConfig();
	const rows = upgradeRows || [];

	return (
		<div className="bp-panel bp-panel--upgrade">
			<section className="bp-upgrade-hero">
				<div>
					<h2>Upgrade to OfferKit Pro</h2>
					<p>
						Free covers product bundles, the offer wizard, and style
						presets. Pro adds volume discounts, analytics, offer
						scheduling, shortcodes, complementary product offers,
						gifts, and campaigns.
					</p>
					{ trialUrl && (
						<a href={ trialUrl }>Try Pro free for 7 days</a>
					) }
				</div>
				{ checkoutUrl && (
					<Button
						variant="primary"
						className="bp-btn-save bp-upgrade-cta"
						href={ checkoutUrl }
					>
						Upgrade to Pro
					</Button>
				) }
			</section>

			<section className="bp-card bp-compare">
				<table className="bp-compare__table">
					<thead>
						<tr>
							<th scope="col">Feature</th>
							<th scope="col">Free</th>
							<th scope="col">Pro</th>
						</tr>
					</thead>
					<tbody>
						{ rows.length === 0 ? (
							<tr>
								<td colSpan="3">
									Feature list could not be loaded. Reload the
									page and try again.
								</td>
							</tr>
						) : (
							rows.map( ( row ) => (
								<tr key={ row.feature }>
									<td className="bp-compare__feature">
										{ row.feature }
									</td>
									<td>
										<Cell value={ row.free } />
									</td>
									<td>
										<Cell value={ row.pro } />
									</td>
								</tr>
							) )
						) }
					</tbody>
				</table>
			</section>
		</div>
	);
}
