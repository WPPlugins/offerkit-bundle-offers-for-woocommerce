<?php
/**
 * Multi-offer stack (accordion) for product pages.
 *
 * Expected vars:
 * - $offerkit_offers: array of HTML strings (each a full offer widget).
 * - $offerkit_titles: array of offer titles (same length).
 * - $offerkit_heading: optional stack heading text.
 * - $offerkit_style: optional style map (accent, header_bg, border, radius, open_first).
 *
 * @package OfferKit
 * @var array  $offerkit_offers
 * @var array  $offerkit_titles
 * @var string $offerkit_heading
 * @var array  $offerkit_style
 */

defined( 'ABSPATH' ) || exit;

$offerkit_offers  = isset( $offerkit_offers ) && is_array( $offerkit_offers ) ? $offerkit_offers : array();
$offerkit_titles  = isset( $offerkit_titles ) && is_array( $offerkit_titles ) ? $offerkit_titles : array();
$offerkit_heading = isset( $offerkit_heading ) ? (string) $offerkit_heading : '';
$offerkit_style   = isset( $offerkit_style ) && is_array( $offerkit_style ) ? $offerkit_style : array();

if ( count( $offerkit_offers ) < 1 ) {
	return;
}

if ( '' === trim( $offerkit_heading ) ) {
	$offerkit_heading = __( 'Choose how you want to buy', 'offerkit-bundle-offers-for-woocommerce' );
}

$offerkit_count      = count( $offerkit_offers );
$offerkit_open_first = ! array_key_exists( 'open_first', $offerkit_style ) || ! empty( $offerkit_style['open_first'] );

$offerkit_css        = array(
	'--bp-stack-accent'      => isset( $offerkit_style['accent'] ) ? (string) $offerkit_style['accent'] : '#2271b1',
	'--bp-stack-header-bg'   => isset( $offerkit_style['header_bg'] ) ? (string) $offerkit_style['header_bg'] : '#f0f6fc',
	'--bp-stack-border'      => isset( $offerkit_style['border'] ) ? (string) $offerkit_style['border'] : '#dcdcde',
	'--bp-stack-text'        => isset( $offerkit_style['text'] ) ? (string) $offerkit_style['text'] : '#1d2327',
	'--bp-stack-accent-text' => isset( $offerkit_style['accent_text'] ) ? (string) $offerkit_style['accent_text'] : '#ffffff',
	'--bp-stack-radius'      => ( isset( $offerkit_style['radius'] ) ? (string) $offerkit_style['radius'] : '8' ) . 'px',
);
$offerkit_style_attr = '';
foreach ( $offerkit_css as $offerkit_prop => $offerkit_val ) {
	if ( '' === $offerkit_val ) {
		continue;
	}
	$offerkit_style_attr .= $offerkit_prop . ':' . $offerkit_val . ';';
}
?>
<div
	class="offerkit-offers-stack"
	data-offerkit-offers-stack
	data-count="<?php echo esc_attr( (string) $offerkit_count ); ?>"
	<?php echo $offerkit_style_attr ? ' style="' . esc_attr( $offerkit_style_attr ) . '"' : ''; ?>
>
	<?php if ( $offerkit_count > 1 ) : ?>
		<div class="offerkit-offers-stack__intro">
			<p class="offerkit-offers-stack__eyebrow">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of offers */
						_n( '%d offer available', '%d offers available', $offerkit_count, 'offerkit-bundle-offers-for-woocommerce' ),
						$offerkit_count
					)
				);
				?>
			</p>
			<h2 class="offerkit-offers-stack__heading">
				<?php echo esc_html( $offerkit_heading ); ?>
			</h2>
		</div>
		<div class="offerkit-offers-stack__list" role="list">
			<?php foreach ( $offerkit_offers as $offerkit_index => $offerkit_html ) : ?>
				<?php
				$offerkit_title = isset( $offerkit_titles[ $offerkit_index ] )
					? (string) $offerkit_titles[ $offerkit_index ]
					: sprintf(
						/* translators: %d: offer number */
						__( 'Offer %d', 'offerkit-bundle-offers-for-woocommerce' ),
						(int) $offerkit_index + 1
					);
				$offerkit_panel_id = 'offerkit-offer-panel-' . (int) $offerkit_index;
				$offerkit_open     = $offerkit_open_first && 0 === (int) $offerkit_index;
				?>
				<details
					class="offerkit-offers-stack__item"
					data-offerkit-offer-item
					role="listitem"
					<?php echo esc_attr( $offerkit_open ? ' open' : '' ); ?>
				>
					<summary class="offerkit-offers-stack__summary">
						<span class="offerkit-offers-stack__summary-index" aria-hidden="true">
							<?php echo esc_html( (string) ( (int) $offerkit_index + 1 ) ); ?>
						</span>
						<span class="offerkit-offers-stack__summary-title">
							<?php echo esc_html( $offerkit_title ); ?>
						</span>
						<span class="offerkit-offers-stack__summary-chevron" aria-hidden="true"></span>
					</summary>
					<div
						id="<?php echo esc_attr( $offerkit_panel_id ); ?>"
						class="offerkit-offers-stack__panel"
					>
						<?php
						\OfferKit\Core\Escaping::allow_css_properties();
						echo wp_kses( $offerkit_html, \OfferKit\Core\Escaping::storefront_tags() );
						\OfferKit\Core\Escaping::restore_css_properties();
						?>
					</div>
				</details>
			<?php endforeach; ?>
		</div>
	<?php else : ?>
		<?php
		\OfferKit\Core\Escaping::allow_css_properties();
		echo wp_kses( $offerkit_offers[0], \OfferKit\Core\Escaping::storefront_tags() );
		\OfferKit\Core\Escaping::restore_css_properties();
		?>
	<?php endif; ?>
</div>
