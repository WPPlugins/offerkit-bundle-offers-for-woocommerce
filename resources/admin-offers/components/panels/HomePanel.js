/**
 * Overview — quick stats + offers list.
 */

import { getOffersAdminConfig } from '../../api';
import {
	BadgeDollarSign,
	CalendarDays,
	PackageCheck,
	Percent,
	ShoppingCart,
} from 'lucide-react';
import OffersList from '../OffersList';

/**
 * @param {Object}               props
 * @param {() => void}           props.onCreateOffer
 * @param {(id: number) => void} props.onEditOffer
 */
export default function HomePanel( { onCreateOffer, onEditOffer } ) {
	const { analytics } = getOffersAdminConfig();
	const orders = analytics?.orders ?? 0;
	const revenue = analytics?.revenueHtml ?? '—';
	const last30Revenue = analytics?.last30RevenueHtml ?? '—';
	const last30AddToCart = analytics?.last30AddToCart ?? 0;
	const last30Orders = analytics?.last30Orders ?? 0;
	const conversionRate =
		last30AddToCart > 0
			? Math.min( 100, ( last30Orders / last30AddToCart ) * 100 )
			: 0;
	const conversionLabel = `${ conversionRate
		.toFixed( 1 )
		.replace( /\.0$/, '' ) }%`;
	const stats = [
		{
			id: 'orders',
			label: 'Bundle orders',
			value: orders,
			meta: 'Lifetime total',
			Icon: PackageCheck,
		},
		{
			id: 'revenue',
			label: 'Bundle revenue',
			value: revenue,
			meta: 'Lifetime total',
			Icon: BadgeDollarSign,
		},
		{
			id: 'recent-revenue',
			label: 'Revenue',
			value: last30Revenue,
			meta: 'Last 30 days',
			Icon: CalendarDays,
		},
		{
			id: 'recent-carts',
			label: 'Add to carts',
			value: last30AddToCart,
			meta: 'Last 30 days',
			Icon: ShoppingCart,
		},
		{
			id: 'conversion',
			label: 'Conversion rate',
			value: conversionLabel,
			meta: 'Orders from carts · Last 30 days',
			Icon: Percent,
		},
	];

	return (
		<div className="bp-panel bp-panel--home">
			<section
				className="bp-overview-stats"
				aria-label="Offer performance"
			>
				{ stats.map( ( stat ) => {
					const Icon = stat.Icon;
					return (
						<article
							key={ stat.id }
							className={ `bp-stat-card bp-stat-card--${ stat.id }` }
						>
							<div className="bp-stat-card__top">
								<span
									className="bp-stat-card__icon"
									aria-hidden="true"
								>
									<Icon size={ 18 } strokeWidth={ 2.2 } />
								</span>
								<span className="bp-stat-card__label">
									{ stat.label }
								</span>
							</div>
							<strong className="bp-stat-card__value">
								{ stat.value }
							</strong>
							<span className="bp-stat-card__meta">
								{ stat.meta }
							</span>
						</article>
					);
				} ) }
			</section>

			<section className="bp-card bp-card--flush bp-panel__offers">
				<OffersList onCreate={ onCreateOffer } onEdit={ onEditOffer } />
			</section>
		</div>
	);
}
