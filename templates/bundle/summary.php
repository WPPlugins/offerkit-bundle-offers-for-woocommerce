<?php
/**
 * Bundle summary: savings badge, totals, CTA.
 *
 * Expected vars: $offerkit_view (legacy $view accepted).
 *
 * @package OfferKit
 * @var array $offerkit_view
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $offerkit_view ) && isset( $view ) && is_array( $view ) ) {
	$offerkit_view = $view;
}

if ( empty( $offerkit_view ) || ! is_array( $offerkit_view ) ) {
	return;
}

$offerkit_prices       = isset( $offerkit_view['prices'] ) && is_array( $offerkit_view['prices'] ) ? $offerkit_view['prices'] : array();
$offerkit_display      = isset( $offerkit_view['display'] ) && is_array( $offerkit_view['display'] ) ? $offerkit_view['display'] : array();
$offerkit_style        = isset( $offerkit_view['style'] ) && is_array( $offerkit_view['style'] ) ? $offerkit_view['style'] : array();
$offerkit_show_savings = ! isset( $offerkit_display['showSavings'] ) || ! empty( $offerkit_display['showSavings'] );
$offerkit_errors       = isset( $offerkit_view['errors'] ) && is_array( $offerkit_view['errors'] ) ? $offerkit_view['errors'] : array();
$offerkit_product_id   = isset( $offerkit_view['product_id'] ) ? (int) $offerkit_view['product_id'] : 0;
$offerkit_savings_pct  = isset( $offerkit_prices['savings_percent'] ) ? (int) $offerkit_prices['savings_percent'] : 0;
$offerkit_subtotal     = isset( $offerkit_prices['subtotal'] ) ? (float) $offerkit_prices['subtotal'] : 0.0;
$offerkit_total        = isset( $offerkit_prices['total'] ) ? (float) $offerkit_prices['total'] : 0.0;
$offerkit_has_discount = $offerkit_subtotal > $offerkit_total + 0.0001;
$offerkit_button_text  = isset( $offerkit_style['buttonText'] ) && '' !== (string) $offerkit_style['buttonText']
	? (string) $offerkit_style['buttonText']
	: __( 'Add Bundle to Cart', 'offerkit-bundle-offers-for-woocommerce' );
$offerkit_max          = array_key_exists( 'max_purchasable', $offerkit_view ) ? $offerkit_view['max_purchasable'] : null;
$offerkit_available    = ! isset( $offerkit_view['is_available'] ) || ! empty( $offerkit_view['is_available'] );
$offerkit_heading_id   = wp_unique_id( 'offerkit-summary-' );
$offerkit_item_count   = 0;
foreach ( $offerkit_view['items'] ?? array() as $offerkit_row ) {
	if ( ! empty( $offerkit_row['selected'] ) ) {
		$offerkit_item_count += (int) $offerkit_row['quantity'];
	}
}
?>
<aside class="offerkit-summary" data-offerkit-summary data-show-savings="<?php echo $offerkit_show_savings ? '1' : '0'; ?>" aria-labelledby="<?php echo esc_attr( $offerkit_heading_id ); ?>">
	<div class="offerkit-summary__card">
		<div class="offerkit-summary__row">
			<div class="offerkit-summary__meta">
				<p id="<?php echo esc_attr( $offerkit_heading_id ); ?>" class="offerkit-summary__heading">
					<?php esc_html_e( 'Bundle total', 'offerkit-bundle-offers-for-woocommerce' ); ?>
				</p>

					<p class="offerkit-summary__count" data-offerkit-count>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: number of products in the bundle */
								_n( '%d item included', '%d items included', $offerkit_item_count, 'offerkit-bundle-offers-for-woocommerce' ),
								$offerkit_item_count
							)
						);
						?>
					</p>
				<?php if ( $offerkit_show_savings && $offerkit_savings_pct > 0 ) : ?>
					<span class="offerkit-summary__save-badge" data-offerkit-save-badge>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: savings percent */
								__( 'Save %d%%', 'offerkit-bundle-offers-for-woocommerce' ),
								(int) $offerkit_savings_pct
							)
						);
						?>
					</span>
				<?php else : ?>
					<span class="offerkit-summary__save-badge is-hidden" data-offerkit-save-badge hidden></span>
				<?php endif; ?>
			</div>

			<div class="offerkit-summary__prices" aria-live="polite" aria-atomic="true">
				<?php if ( $offerkit_show_savings && $offerkit_has_discount ) : ?>
					<s class="offerkit-summary__was" data-offerkit-subtotal>
						<?php echo wp_kses( isset( $offerkit_prices['subtotal_html'] ) ? $offerkit_prices['subtotal_html'] : '', \OfferKit\Core\Escaping::storefront_tags() ); ?>
					</s>
				<?php else : ?>
					<span class="offerkit-summary__was is-hidden" data-offerkit-subtotal hidden></span>
				<?php endif; ?>
				<strong class="offerkit-summary__now" data-offerkit-total>
					<?php echo wp_kses( isset( $offerkit_prices['total_html'] ) ? $offerkit_prices['total_html'] : '', \OfferKit\Core\Escaping::storefront_tags() ); ?>
				</strong>
			</div>
		</div>
	</div>


		<p class="offerkit-summary__max" data-offerkit-max <?php echo null === $offerkit_max ? 'hidden' : ''; ?>>
			<?php
			printf(
				/* translators: %d: maximum purchasable bundle quantity */
				esc_html__( 'Maximum available: %d', 'offerkit-bundle-offers-for-woocommerce' ),
				(int) $offerkit_max
			);
			?>
		</p>

	<div
		class="<?php echo esc_attr( 'offerkit-summary__errors' . ( ! empty( $offerkit_errors ) ? ' has-errors' : '' ) ); ?>"
		data-offerkit-errors
		role="status"
		aria-live="polite"
		aria-atomic="true"
	>
		<?php if ( ! empty( $offerkit_errors ) ) : ?>
			<ul class="offerkit-summary__error-list">
				<?php foreach ( $offerkit_errors as $offerkit_error ) : ?>
					<li><?php echo esc_html( (string) $offerkit_error ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>

	<button type="button" data-offerkit-retry hidden><?php esc_html_e( 'Retry price update', 'offerkit-bundle-offers-for-woocommerce' ); ?></button>
	<button
		type="button"
		class="offerkit-summary__cta single_add_to_cart_button button alt"
		data-offerkit-cta
		data-button-text="<?php echo esc_attr( $offerkit_button_text ); ?>"
		data-kit-id="<?php echo esc_attr( (string) $offerkit_product_id ); ?>"
		<?php disabled( ! $offerkit_available ); ?>
	>
		<span data-offerkit-cta-label>
			<?php
			if ( ! $offerkit_available ) {
				esc_html_e( 'Unavailable', 'offerkit-bundle-offers-for-woocommerce' );
			} else {
				echo esc_html(
					sprintf(
						/* translators: 1: button label, 2: formatted price */
						__( '%1$s · %2$s', 'offerkit-bundle-offers-for-woocommerce' ),
						$offerkit_button_text,
						isset( $offerkit_prices['total_plain'] )
							? (string) $offerkit_prices['total_plain']
							: html_entity_decode(
								wp_strip_all_tags( isset( $offerkit_prices['total_html'] ) ? (string) $offerkit_prices['total_html'] : '' ),
								ENT_QUOTES | ENT_HTML5,
								'UTF-8'
							)
					)
				);
			}
			?>
		</span>
	</button>
</aside>
