<?php
/**
 * Optional email snippet describing bundle parent/child relationships.
 *
 * Expected vars: $item (WC_Order_Item), $order (WC_Order|null), optional $plain_text (bool).
 *
 * Loaded optionally from Order_Service filters or theme overrides:
 * your-theme/offerkit/email/bundle-items.php
 *
 * @package OfferKit
 * @var object     $item
 * @var mixed|null $order
 * @var bool       $plain_text
 */

defined( 'ABSPATH' ) || exit;

use OfferKit\Bundles\Cart\Cart_Item_Meta;
use OfferKit\Bundles\Orders\Order_Service;

if ( empty( $item ) || ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
	return;
}

$offerkit_role = (string) $item->get_meta( Cart_Item_Meta::ROLE, true );
if ( '' === $offerkit_role ) {
	return;
}

$offerkit_bundle     = (string) $item->get_meta( Order_Service::BUNDLE_LABEL, true );
$offerkit_component  = (string) $item->get_meta( Order_Service::COMPONENT_LABEL, true );
$offerkit_plain_text = ! empty( $plain_text );

if ( 'parent' === $offerkit_role ) {
	$offerkit_rows = Order_Service::parse_bundle_contents(
		$item->get_meta( Cart_Item_Meta::BUNDLE_CONTENTS, true )
	);

	if ( empty( $offerkit_rows ) ) {
		return;
	}

	$offerkit_lines = array();
	foreach ( $offerkit_rows as $offerkit_row ) {
		$offerkit_label = '' !== $offerkit_row['name']
			? $offerkit_row['name']
			: sprintf(
				/* translators: %d: product ID of a component that no longer exists */
				__( 'Product #%d', 'offerkit-bundle-offers-for-woocommerce' ),
				$offerkit_row['product_id']
			);
		$offerkit_lines[] = sprintf( '%d × %s', $offerkit_row['quantity'], $offerkit_label );
	}

	if ( $offerkit_plain_text ) {
		echo esc_html__( 'Includes:', 'offerkit-bundle-offers-for-woocommerce' ) . "\n";
		foreach ( $offerkit_lines as $offerkit_line ) {
			echo '  - ' . esc_html( $offerkit_line ) . "\n";
		}
		return;
	}
	?>
	<ul class="offerkit-email-bundle-meta" style="margin:4px 0 8px;padding:0 0 0 14px;list-style:disc;font-size:12px;color:#555;">
		<?php foreach ( $offerkit_lines as $offerkit_line ) : ?>
			<li><?php echo esc_html( $offerkit_line ); ?></li>
		<?php endforeach; ?>
	</ul>
	<?php
	return;
}

$offerkit_line = __( 'Bundle component', 'offerkit-bundle-offers-for-woocommerce' );
if ( '' !== $offerkit_component ) {
	$offerkit_line = $offerkit_component;
}
if ( '' !== $offerkit_bundle ) {
	$offerkit_line = sprintf(
		/* translators: 1: component label, 2: bundle name */
		__( '%1$s (in bundle: %2$s)', 'offerkit-bundle-offers-for-woocommerce' ),
		$offerkit_line,
		$offerkit_bundle
	);
}

if ( $offerkit_plain_text ) {
	echo esc_html( $offerkit_line ) . "\n";
	return;
}
?>
<ul class="offerkit-email-bundle-meta" style="margin:0 0 8px;padding:0;list-style:none;font-size:12px;color:#555;">
	<li><?php echo esc_html( $offerkit_line ); ?></li>
</ul>
