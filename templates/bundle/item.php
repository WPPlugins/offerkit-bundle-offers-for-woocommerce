<?php
/**
 * Single bundle item row / card.
 *
 * Expected vars: $offerkit_item, $offerkit_display, $offerkit_view
 * (legacy $item / $display / $view still accepted).
 *
 * @package OfferKit
 * @var array $offerkit_item
 * @var array $offerkit_display
 * @var array $offerkit_view
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $offerkit_item ) && isset( $item ) && is_array( $item ) ) {
	$offerkit_item = $item;
}
if ( empty( $offerkit_display ) && isset( $display ) && is_array( $display ) ) {
	$offerkit_display = $display;
}
if ( empty( $offerkit_view ) && isset( $view ) && is_array( $view ) ) {
	$offerkit_view = $view;
}

if ( empty( $offerkit_item ) || ! is_array( $offerkit_item ) ) {
	return;
}

$offerkit_display     = isset( $offerkit_display ) && is_array( $offerkit_display ) ? $offerkit_display : array();
$offerkit_item_id     = isset( $offerkit_item['id'] ) ? (string) $offerkit_item['id'] : '';
$offerkit_required    = ! empty( $offerkit_item['required'] );
$offerkit_selected    = ! empty( $offerkit_item['selected'] );
$offerkit_adjustable  = ! empty( $offerkit_item['customer_adjustable'] );
$offerkit_show_images = ! isset( $offerkit_display['showImages'] ) || ! empty( $offerkit_display['showImages'] );
$offerkit_show_prices = ! isset( $offerkit_display['showPrices'] ) || ! empty( $offerkit_display['showPrices'] );
$offerkit_show_desc   = ! empty( $offerkit_display['showDescriptions'] );
$offerkit_qty         = isset( $offerkit_item['quantity'] ) ? (int) $offerkit_item['quantity'] : 0;
$offerkit_min_qty     = isset( $offerkit_item['minimum_quantity'] ) ? (int) $offerkit_item['minimum_quantity'] : ( $offerkit_required ? 1 : 0 );
$offerkit_max_qty     = isset( $offerkit_item['maximum_quantity'] ) ? (int) $offerkit_item['maximum_quantity'] : 999;
$offerkit_in_stock    = ! isset( $offerkit_item['in_stock'] ) || ! empty( $offerkit_item['in_stock'] );
$offerkit_name        = isset( $offerkit_item['name'] ) ? (string) $offerkit_item['name'] : '';
$offerkit_permalink   = isset( $offerkit_item['permalink'] ) ? (string) $offerkit_item['permalink'] : '';
$offerkit_qty_id      = 'offerkit-qty-' . sanitize_title( $offerkit_item_id );
$offerkit_check_id    = 'offerkit-opt-' . sanitize_title( $offerkit_item_id );
$offerkit_var_id      = 'offerkit-var-' . sanitize_title( $offerkit_item_id );
$offerkit_shopper_var = ! empty( $offerkit_item['shopper_chooses_variation'] );
$offerkit_variations  = isset( $offerkit_item['variations'] ) && is_array( $offerkit_item['variations'] ) ? $offerkit_item['variations'] : array();
$offerkit_attr_label  = isset( $offerkit_item['attribute_label'] ) ? (string) $offerkit_item['attribute_label'] : __( 'Options', 'offerkit-bundle-offers-for-woocommerce' );
$offerkit_variation   = isset( $offerkit_item['variation_id'] ) ? (int) $offerkit_item['variation_id'] : 0;
$offerkit_display_qty = max( 1, $offerkit_qty > 0 ? $offerkit_qty : ( isset( $offerkit_item['default_quantity'] ) ? (int) $offerkit_item['default_quantity'] : 1 ) );

if ( $offerkit_shopper_var && $offerkit_variation < 1 && ! empty( $offerkit_variations ) ) {
	foreach ( $offerkit_variations as $offerkit_vrow ) {
		if ( is_array( $offerkit_vrow ) && ! empty( $offerkit_vrow['in_stock'] ) && ! empty( $offerkit_vrow['id'] ) ) {
			$offerkit_variation = (int) $offerkit_vrow['id'];
			if ( ! empty( $offerkit_vrow['unit_price'] ) ) {
				$offerkit_item['unit_price'] = (string) $offerkit_vrow['unit_price'];
			}
			if ( ! empty( $offerkit_vrow['price_html'] ) ) {
				$offerkit_item['price_html'] = (string) $offerkit_vrow['price_html'];
			}
			break;
		}
	}
}
?>
<li
	class="offerkit-item<?php echo esc_attr( $offerkit_required ? ' offerkit-item--required' : ' offerkit-item--optional' ); ?><?php echo esc_attr( $offerkit_in_stock ? '' : ' offerkit-item--oos' ); ?><?php echo esc_attr( $offerkit_shopper_var ? ' offerkit-item--has-variants' : '' ); ?>"
	data-offerkit-item
	data-item-id="<?php echo esc_attr( $offerkit_item_id ); ?>"
	data-product-id="<?php echo esc_attr( (string) ( isset( $offerkit_item['product_id'] ) ? $offerkit_item['product_id'] : 0 ) ); ?>"
	data-variation-id="<?php echo esc_attr( (string) $offerkit_variation ); ?>"
	data-required="<?php echo esc_attr( $offerkit_required ? '1' : '0' ); ?>"
	data-min="<?php echo esc_attr( (string) $offerkit_min_qty ); ?>"
	data-max="<?php echo esc_attr( (string) $offerkit_max_qty ); ?>"
	data-unit-price="<?php echo esc_attr( (string) ( isset( $offerkit_item['unit_price'] ) ? $offerkit_item['unit_price'] : '0' ) ); ?>"
	data-line-total="<?php echo esc_attr( (string) ( isset( $offerkit_item['line_total'] ) ? $offerkit_item['line_total'] : '0' ) ); ?>"
	data-in-stock="<?php echo esc_attr( $offerkit_in_stock ? '1' : '0' ); ?>"
>
	<?php if ( $offerkit_show_images && ! empty( $offerkit_item['image_html'] ) ) : ?>
		<div class="offerkit-item__media">
			<?php if ( '' !== $offerkit_permalink ) : ?>
				<a
					class="offerkit-item__link offerkit-item__link--media"
					href="<?php echo esc_url( $offerkit_permalink ); ?>"
					target="_blank"
					rel="noopener noreferrer"
					aria-label="<?php echo esc_attr( $offerkit_name ); ?>"
				>
					<?php echo wp_kses( $offerkit_item['image_html'], \OfferKit\Core\Escaping::storefront_tags() ); ?>
				</a>
			<?php else : ?>
				<?php echo wp_kses( $offerkit_item['image_html'], \OfferKit\Core\Escaping::storefront_tags() ); ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<div class="offerkit-item__body">
		<div class="offerkit-item__header">
			<span class="offerkit-item__qty-badge" aria-hidden="true">
				<?php
				printf(
					/* translators: %d: quantity */
					esc_html__( 'x%d', 'offerkit-bundle-offers-for-woocommerce' ),
					(int) $offerkit_display_qty
				);
				?>
			</span>

			<?php if ( ! $offerkit_required ) : ?>
				<span class="offerkit-item__optional-label">
					<input
						type="checkbox"
						id="<?php echo esc_attr( $offerkit_check_id ); ?>"
						class="offerkit-item__optional"
						data-offerkit-optional
						<?php checked( $offerkit_selected ); ?>
						<?php disabled( ! $offerkit_in_stock ); ?>
						aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name */ __( 'Include %s', 'offerkit-bundle-offers-for-woocommerce' ), $offerkit_name ) ); ?>"
					/>
					<?php if ( '' !== $offerkit_permalink ) : ?>
						<a
							class="offerkit-item__name offerkit-item__link"
							href="<?php echo esc_url( $offerkit_permalink ); ?>"
							target="_blank"
							rel="noopener noreferrer"
						>
							<?php echo esc_html( $offerkit_name ); ?>
						</a>
					<?php else : ?>
						<label class="offerkit-item__name" for="<?php echo esc_attr( $offerkit_check_id ); ?>">
							<?php echo esc_html( $offerkit_name ); ?>
						</label>
					<?php endif; ?>
				</span>
			<?php elseif ( '' !== $offerkit_permalink ) : ?>
				<a
					class="offerkit-item__name offerkit-item__link"
					id="<?php echo esc_attr( $offerkit_qty_id ); ?>-label"
					href="<?php echo esc_url( $offerkit_permalink ); ?>"
					target="_blank"
					rel="noopener noreferrer"
				>
					<?php echo esc_html( $offerkit_name ); ?>
				</a>
			<?php else : ?>
				<span class="offerkit-item__name" id="<?php echo esc_attr( $offerkit_qty_id ); ?>-label">
					<?php echo esc_html( $offerkit_name ); ?>
				</span>
			<?php endif; ?>

			<?php
			$offerkit_stock_label = isset( $offerkit_item['stock_status'] ) ? (string) $offerkit_item['stock_status'] : '';
			$offerkit_stock_code  = isset( $offerkit_item['stock_status_code'] ) ? (string) $offerkit_item['stock_status_code'] : '';
			if ( ! $offerkit_in_stock || in_array( $offerkit_stock_code, array( 'outofstock', 'onbackorder' ), true ) ) :
				if ( '' === $offerkit_stock_label ) {
					$offerkit_stock_label = __( 'Out of stock', 'offerkit-bundle-offers-for-woocommerce' );
				}
				?>
				<span
					class="offerkit-item__stock offerkit-item__stock--<?php echo esc_attr( $offerkit_stock_code ? $offerkit_stock_code : 'outofstock' ); ?>"
				>
					<?php echo esc_html( $offerkit_stock_label ); ?>
				</span>
			<?php endif; ?>
		</div>

		<?php if ( $offerkit_show_desc && ! empty( $offerkit_item['description'] ) ) : ?>
			<div class="offerkit-item__description">
				<?php echo wp_kses_post( wpautop( $offerkit_item['description'] ) ); ?>
			</div>
		<?php endif; ?>

		<?php if ( $offerkit_shopper_var && ! empty( $offerkit_variations ) ) : ?>
			<div class="offerkit-item__variation">
				<label class="offerkit-item__variation-label" for="<?php echo esc_attr( $offerkit_var_id ); ?>">
					<?php echo esc_html( $offerkit_attr_label ); ?>
				</label>
				<select
					id="<?php echo esc_attr( $offerkit_var_id ); ?>"
					class="offerkit-item__variation-select"
					data-offerkit-variation
					<?php disabled( ! $offerkit_in_stock || ( ! $offerkit_required && ! $offerkit_selected ) ); ?>
				>
					<?php foreach ( $offerkit_variations as $offerkit_vrow ) : ?>
						<?php
						if ( ! is_array( $offerkit_vrow ) || empty( $offerkit_vrow['id'] ) ) {
							continue;
						}
						$offerkit_vid = (int) $offerkit_vrow['id'];
						?>
						<option
							value="<?php echo esc_attr( (string) $offerkit_vid ); ?>"
							data-unit-price="<?php echo esc_attr( (string) ( isset( $offerkit_vrow['unit_price'] ) ? $offerkit_vrow['unit_price'] : '0' ) ); ?>"
							data-price-html="<?php echo esc_attr( (string) ( isset( $offerkit_vrow['price_html'] ) ? wp_strip_all_tags( $offerkit_vrow['price_html'] ) : '' ) ); ?>"
							data-in-stock="<?php echo esc_attr( empty( $offerkit_vrow['in_stock'] ) ? '0' : '1' ); ?>"
							<?php selected( $offerkit_variation, $offerkit_vid ); ?>
							<?php disabled( empty( $offerkit_vrow['in_stock'] ) ); ?>
						>
							<?php echo esc_html( isset( $offerkit_vrow['label'] ) ? (string) $offerkit_vrow['label'] : (string) $offerkit_vid ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
		<?php endif; ?>

		<?php if ( $offerkit_show_prices ) : ?>
			<?php
			$offerkit_has_disc = ! empty( $offerkit_item['has_discount'] );
			$offerkit_save_pct = isset( $offerkit_item['savings_percent'] ) ? (int) $offerkit_item['savings_percent'] : 0;
			?>
			<div class="offerkit-item__price">
				<span class="screen-reader-text"><?php esc_html_e( 'Item price', 'offerkit-bundle-offers-for-woocommerce' ); ?></span>
				<span class="offerkit-item__price-row" data-offerkit-item-price>
					<?php if ( $offerkit_has_disc && ! empty( $offerkit_item['compare_price_html'] ) ) : ?>
						<s class="offerkit-item__price-was">
							<?php echo wp_kses( $offerkit_item['compare_price_html'], \OfferKit\Core\Escaping::storefront_tags() ); ?>
						</s>
					<?php endif; ?>
					<strong class="offerkit-item__price-now">
						<?php echo wp_kses( isset( $offerkit_item['price_html'] ) ? $offerkit_item['price_html'] : '', \OfferKit\Core\Escaping::storefront_tags() ); ?>
					</strong>
				</span>
				<?php if ( $offerkit_has_disc && $offerkit_save_pct > 0 ) : ?>
					<span class="offerkit-item__save">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: savings percent for this line */
								__( 'Save %d%%', 'offerkit-bundle-offers-for-woocommerce' ),
								$offerkit_save_pct
							)
						);
						?>
					</span>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( $offerkit_adjustable ) : ?>
			<div class="offerkit-item__qty">
				<label class="offerkit-item__qty-label" for="<?php echo esc_attr( $offerkit_qty_id ); ?>">
					<?php esc_html_e( 'Quantity', 'offerkit-bundle-offers-for-woocommerce' ); ?>
				</label>
				<div class="offerkit-item__qty-controls">
					<button
						type="button"
						class="offerkit-item__qty-btn offerkit-item__qty-btn--minus"
						data-offerkit-qty-step="-1"
						aria-label="<?php esc_attr_e( 'Decrease quantity', 'offerkit-bundle-offers-for-woocommerce' ); ?>"
						<?php disabled( ! $offerkit_required && ! $offerkit_selected ); ?>
					>
						−
					</button>
					<input
						type="number"
						id="<?php echo esc_attr( $offerkit_qty_id ); ?>"
						class="offerkit-item__qty-input"
						data-offerkit-qty
						value="<?php echo esc_attr( (string) max( $offerkit_min_qty, $offerkit_qty ) ); ?>"
						min="<?php echo esc_attr( (string) $offerkit_min_qty ); ?>"
						max="<?php echo esc_attr( (string) $offerkit_max_qty ); ?>"
						step="1"
						inputmode="numeric"
						<?php echo $offerkit_required ? 'aria-labelledby="' . esc_attr( $offerkit_qty_id ) . '-label"' : ''; ?>
						<?php disabled( ! $offerkit_required && ! $offerkit_selected ); ?>
					/>
					<button
						type="button"
						class="offerkit-item__qty-btn offerkit-item__qty-btn--plus"
						data-offerkit-qty-step="1"
						aria-label="<?php esc_attr_e( 'Increase quantity', 'offerkit-bundle-offers-for-woocommerce' ); ?>"
						<?php disabled( ! $offerkit_required && ! $offerkit_selected ); ?>
					>
						+
					</button>
				</div>
			</div>
		<?php else : ?>
			<input
				type="hidden"
				class="offerkit-item__qty-input"
				data-offerkit-qty
				value="<?php echo esc_attr( (string) $offerkit_display_qty ); ?>"
			/>
		<?php endif; ?>
	</div>
</li>
