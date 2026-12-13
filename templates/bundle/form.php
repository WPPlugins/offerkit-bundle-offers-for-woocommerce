<?php
/**
 * Bundle storefront form fields (injected into WooCommerce product form).
 *
 * Expected vars: $offerkit_view (array), or legacy $view.
 *
 * @package OfferKit
 * @var array $offerkit_view
 * @var array $view
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $offerkit_view ) && isset( $view ) && is_array( $view ) ) {
	$offerkit_view = $view;
}

if ( empty( $offerkit_view ) || ! is_array( $offerkit_view ) ) {
	return;
}

$offerkit_layout_class  = isset( $offerkit_view['layout_class'] ) ? (string) $offerkit_view['layout_class'] : 'offerkit-layout--stacked';
$offerkit_field_name    = isset( $offerkit_view['field_name'] ) ? (string) $offerkit_view['field_name'] : 'offerkit_selected';
$offerkit_instance_id   = wp_unique_id( 'bundle-' );
$offerkit_product_id    = isset( $offerkit_view['product_id'] ) ? (int) $offerkit_view['product_id'] : 0;
$offerkit_items         = isset( $offerkit_view['items'] ) && is_array( $offerkit_view['items'] ) ? $offerkit_view['items'] : array();
$offerkit_display       = isset( $offerkit_view['display'] ) && is_array( $offerkit_view['display'] ) ? $offerkit_view['display'] : array();
$offerkit_style         = isset( $offerkit_view['style'] ) && is_array( $offerkit_view['style'] ) ? $offerkit_view['style'] : array();
$offerkit_colors        = isset( $offerkit_style['colors'] ) && is_array( $offerkit_style['colors'] ) ? $offerkit_style['colors'] : array();
$offerkit_selected_json = isset( $offerkit_view['selected_json'] ) ? (string) $offerkit_view['selected_json'] : '[]';
$offerkit_templates     = ( isset( $offerkit_view['templates'] ) && $offerkit_view['templates'] instanceof \OfferKit\Storefront\Templates )
	? $offerkit_view['templates']
	: new \OfferKit\Storefront\Templates();

$offerkit_heading   = isset( $offerkit_display['label'] ) ? (string) $offerkit_display['label'] : '';
$offerkit_type      = isset( $offerkit_view['type'] ) ? (string) $offerkit_view['type'] : 'fixed';
$offerkit_available = ! isset( $offerkit_view['is_available'] ) || ! empty( $offerkit_view['is_available'] );

if ( '' === $offerkit_heading ) {
	$offerkit_heading = __( 'Bundle & Save', 'offerkit-bundle-offers-for-woocommerce' );
}

/**
 * Resolve a configured colour, falling back when it is absent or not a colour.
 *
 * Values reach an inline `style` attribute, so anything that is not a valid
 * colour is discarded rather than escaped — escaping would still allow a value
 * like `red;background-image:url(…)` to add a second declaration. Configs saved
 * before colours were validated on input are corrected here too.
 *
 * @param array  $colors   Configured colour map.
 * @param string $key      Colour key.
 * @param string $fallback Default colour.
 * @return string
 */
$offerkit_color = static function ( array $colors, $key, $fallback ) {
	$value = isset( $colors[ $key ] ) ? \OfferKit\Core\Css::color( $colors[ $key ] ) : '';

	return '' !== $value ? $value : $fallback;
};

$offerkit_accent = $offerkit_color( $offerkit_colors, 'buttonBg', '#b3416b' );
$offerkit_css    = array(
	'--offerkit-accent'       => $offerkit_accent,
	'--offerkit-accent-soft'  => $offerkit_color( $offerkit_colors, 'selectedBg', '#fce4ec' ),
	'--offerkit-badge-text'   => $offerkit_color( $offerkit_colors, 'badgeText', $offerkit_accent ),
	'--offerkit-badge-bg'     => $offerkit_color( $offerkit_colors, 'badgeBg', '#b3416b' ),
	'--offerkit-offer-bg'     => $offerkit_color( $offerkit_colors, 'offerBg', 'transparent' ),
	'--offerkit-card-bg'      => $offerkit_color( $offerkit_colors, 'selectedBg', '#fff9e6' ),
	'--offerkit-card-border'  => $offerkit_color( $offerkit_colors, 'selectedBorder', '#b3416b' ),
	'--offerkit-border'       => $offerkit_color( $offerkit_colors, 'border', '#e8d5a8' ),
	'--offerkit-text'         => $offerkit_color( $offerkit_colors, 'text', '#2d2d2d' ),
	'--offerkit-button-text'  => $offerkit_color( $offerkit_colors, 'buttonText', '#ffffff' ),
	'--offerkit-button-hover' => $offerkit_color(
		$offerkit_colors,
		'buttonHover',
		$offerkit_color( $offerkit_colors, 'buttonBg', '#9a355c' )
	),
	'--offerkit-radius'       => \OfferKit\Core\Css::px(
		isset( $offerkit_style['borderRadius'] ) ? $offerkit_style['borderRadius'] : 16
	),
);

$offerkit_style_attr = \OfferKit\Core\Css::inline_style( $offerkit_css );
?>
<section
	class="offerkit-storefront <?php echo esc_attr( $offerkit_layout_class ); ?><?php echo esc_attr( $offerkit_available ? '' : ' offerkit-storefront--unavailable' ); ?>"
	data-offerkit-storefront
	data-offer-type="<?php echo esc_attr( $offerkit_type ); ?>"
	data-product-id="<?php echo esc_attr( (string) $offerkit_product_id ); ?>"
	data-host-product-id="<?php echo esc_attr( (string) ( isset( $offerkit_view['host_product_id'] ) ? (int) $offerkit_view['host_product_id'] : 0 ) ); ?>"
	data-available="<?php echo esc_attr( $offerkit_available ? '1' : '0' ); ?>"
	aria-labelledby="offerkit-heading-<?php echo esc_attr( $offerkit_instance_id ); ?>"
	<?php echo $offerkit_style_attr ? ' style="' . esc_attr( $offerkit_style_attr ) . '"' : ''; ?>
>
	<input
		type="hidden"
		name="<?php echo esc_attr( $offerkit_field_name ); ?>"
		id="offerkit-selected-<?php echo esc_attr( $offerkit_instance_id ); ?>"
		class="offerkit-selected-input"
		value="<?php echo esc_attr( $offerkit_selected_json ); ?>"
		data-offerkit-selected
	/>
	<input
		type="hidden"
		name="offerkit_kit_id"
		value="<?php echo esc_attr( (string) $offerkit_product_id ); ?>"
		data-offerkit-kit-id
	/>

	<?php
		$offerkit_collapsible = ! empty( $offerkit_display['collapsible'] )
			|| ( isset( $offerkit_display['layout'] ) && 'collapsible' === $offerkit_display['layout'] );
		$offerkit_item_count  = count( $offerkit_items );
	?>
		<div class="offerkit-storefront__heading-wrap">
			<span class="offerkit-storefront__heading-rule" aria-hidden="true"></span>
			<h2 id="offerkit-heading-<?php echo esc_attr( $offerkit_instance_id ); ?>" class="offerkit-storefront__heading">
				<?php echo esc_html( $offerkit_heading ); ?>
			</h2>
			<span class="offerkit-storefront__heading-rule" aria-hidden="true"></span>
		</div>

		<?php if ( $offerkit_collapsible ) : ?>
			<details class="offerkit-storefront__collapse" data-offerkit-collapse open>
				<summary class="offerkit-storefront__collapse-summary">
					<span class="offerkit-storefront__collapse-label">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: number of products in the bundle */
								_n( 'Show %d item', 'Show %d items', $offerkit_item_count, 'offerkit-bundle-offers-for-woocommerce' ),
								$offerkit_item_count
							)
						);
						?>
					</span>
					<span class="offerkit-storefront__collapse-label is-open" aria-hidden="true">
						<?php esc_html_e( 'Hide items', 'offerkit-bundle-offers-for-woocommerce' ); ?>
					</span>
					<span class="offerkit-storefront__collapse-chevron" aria-hidden="true"></span>
				</summary>
				<ul class="offerkit-items" role="list">
					<?php
					foreach ( $offerkit_items as $offerkit_item ) {
						if ( ! is_array( $offerkit_item ) ) {
							continue;
						}
						$offerkit_templates->get_template(
							'bundle/item',
							array(
								'offerkit_item'    => $offerkit_item,
								'offerkit_display' => $offerkit_display,
								'offerkit_view'    => $offerkit_view,
							)
						);
					}
					?>
				</ul>
			</details>
		<?php else : ?>
			<ul class="offerkit-items" role="list">
				<?php
				foreach ( $offerkit_items as $offerkit_item ) {
					if ( ! is_array( $offerkit_item ) ) {
						continue;
					}
					$offerkit_templates->get_template(
						'bundle/item',
						array(
							'offerkit_item'    => $offerkit_item,
							'offerkit_display' => $offerkit_display,
							'offerkit_view'    => $offerkit_view,
						)
					);
				}
				?>
			</ul>
		<?php endif; ?>

		<?php
		$offerkit_templates->get_template(
			'bundle/summary',
			array(
				'offerkit_view' => $offerkit_view,
			)
		);
		?>
</section>
