<?php
/**
 * WordPress privacy policy integrations.
 *
 * @package OfferKit
 */

namespace OfferKit\Privacy;

defined( 'ABSPATH' ) || exit;

/**
 * Suggests privacy policy text and registers exporter/eraser stubs.
 *
 * OfferKit does not store personal customer data beyond standard WooCommerce
 * order records. Freemius is documented as an external licensing service.
 */
final class Privacy_Policy {

	/**
	 * Register privacy hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	/**
	 * Add suggested privacy policy content.
	 *
	 * @return void
	 */
	public function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<h2>' . esc_html__( 'OfferKit', 'offerkit-bundle-offers-for-woocommerce' ) . '</h2>';
		$content .= '<p>' . esc_html__( 'OfferKit stores bundle product configuration in WordPress product meta and order line meta for purchased kits. Bundle sales counters are stored as site options. OfferKit does not send product, cart, order, or customer data to servers controlled by WPVOID.', 'offerkit-bundle-offers-for-woocommerce' ) . '</p>';
		$content .= '<p>' . esc_html__( 'Licensing, billing, upgrade checkout, premium updates, and optional usage opt-in are provided by Freemius, an external service. When you opt in or purchase Pro, Freemius may process account and licence information according to their terms and privacy policy.', 'offerkit-bundle-offers-for-woocommerce' ) . '</p>';
		$content .= '<p>' . esc_html__( 'In OfferKit Pro, an administrator may explicitly configure and enable a purchase webhook to an HTTPS endpoint they control. When enabled, the webhook receives an event name, bundle product ID, WooCommerce order ID, purchase quantity, revenue, and discount amount. No webhook is contacted by default.', 'offerkit-bundle-offers-for-woocommerce' ) . '</p>';
		$content .= '<p>' . esc_html__( 'Freemius privacy policy:', 'offerkit-bundle-offers-for-woocommerce' ) . ' <a href="https://freemius.com/privacy/" rel="noopener noreferrer">' . esc_html__( 'https://freemius.com/privacy/', 'offerkit-bundle-offers-for-woocommerce' ) . '</a></p>';
		$content .= '<p>' . esc_html__( 'Freemius terms:', 'offerkit-bundle-offers-for-woocommerce' ) . ' <a href="https://freemius.com/terms/" rel="noopener noreferrer">' . esc_html__( 'https://freemius.com/terms/', 'offerkit-bundle-offers-for-woocommerce' ) . '</a></p>';

		wp_add_privacy_policy_content( 'OfferKit', wp_kses_post( $content ) );
	}

	/**
	 * Register a personal data exporter stub.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters['offerkit'] = array(
			'exporter_friendly_name' => __( 'OfferKit', 'offerkit-bundle-offers-for-woocommerce' ),
			'callback'               => array( $this, 'export_personal_data' ),
		);

		return $exporters;
	}

	/**
	 * Register a personal data eraser stub.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers['offerkit'] = array(
			'eraser_friendly_name' => __( 'OfferKit', 'offerkit-bundle-offers-for-woocommerce' ),
			'callback'             => array( $this, 'erase_personal_data' ),
		);

		return $erasers;
	}

	/**
	 * Exporter stub — OfferKit does not store user meta keyed to customers.
	 *
	 * @param string $email_address Email.
	 * @param int    $page          Page.
	 * @return array{data: array, done: bool}
	 */
	public function export_personal_data( $email_address, $page = 1 ) {
		unset( $email_address, $page );

		return array(
			'data' => array(),
			'done' => true,
		);
	}

	/**
	 * Eraser stub — no OfferKit user meta to erase.
	 *
	 * @param string $email_address Email.
	 * @param int    $page          Page.
	 * @return array{items_removed: bool, items_retained: bool, messages: array, done: bool}
	 */
	public function erase_personal_data( $email_address, $page = 1 ) {
		unset( $email_address, $page );

		return array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
