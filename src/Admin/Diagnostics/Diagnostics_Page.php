<?php
/**
 * Admin Tools / diagnostics page.
 *
 * @package OfferKit
 */

namespace OfferKit\Admin\Diagnostics;

use OfferKit\Admin\Import_Export\Json_Import_Export;
use OfferKit\Admin\Menu;
use OfferKit\Core\Capabilities;
use OfferKit\Core\Requirements;

defined( 'ABSPATH' ) || exit;

/**
 * Shows environment diagnostics and hosts Free tools (JSON import/export).
 */
final class Diagnostics_Page {

	/**
	 * Submenu slug.
	 */
	const SLUG = 'offerkit-tools';

	/**
	 * JSON import/export UI.
	 *
	 * @var Json_Import_Export
	 */
	private $import_export;

	/**
	 * Constructor.
	 *
	 * @param Json_Import_Export $import_export Import/export section.
	 */
	public function __construct( Json_Import_Export $import_export ) {
		$this->import_export = $import_export;
	}

	/**
	 * Register menu and optional WC logger channel.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 65 );
		add_filter( 'woocommerce_logger_log_message', array( $this, 'logger_channel_stub' ), 10, 3 );
	}

	/**
	 * Legacy submenu registration (disabled — Tools is a tab in the unified app).
	 *
	 * @return void
	 */
	public function register_menu() {
		// Intentionally empty: WooCommerce → OfferKit hosts all sections.
	}

	/**
	 * Public diagnostics rows for the React admin shell.
	 *
	 * @return array<string, string>
	 */
	public function get_diagnostics() {
		return $this->collect_diagnostics();
	}

	/**
	 * Optional WooCommerce logger channel stub (`offerkit` source).
	 *
	 * Pass-through only — documents the intended log source without writing noise.
	 *
	 * @param string $message Message.
	 * @param string $level   Level.
	 * @param array  $context Context (may include source).
	 * @return string
	 */
	public function logger_channel_stub( $message, $level = '', $context = array() ) {
		unset( $level, $context );
		return $message;
	}

	/**
	 * Render Tools page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'offerkit-bundle-offers-for-woocommerce' ) );
		}

		$rows = $this->collect_diagnostics();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'OfferKit Tools', 'offerkit-bundle-offers-for-woocommerce' ); ?></h1>

			<h2><?php esc_html_e( 'Diagnostics', 'offerkit-bundle-offers-for-woocommerce' ); ?></h2>
			<table class="widefat striped" style="max-width:720px;">
				<tbody>
					<?php foreach ( $rows as $label => $value ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $label ); ?></th>
							<td><?php echo esc_html( $value ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<hr />
			<?php $this->import_export->render_section(); ?>
		</div>
		<?php
	}

	/**
	 * Collect safe diagnostic values (no secrets).
	 *
	 * @return array<string, string>
	 */
	private function collect_diagnostics() {
		global $wp_version;

		$hpos       = $this->detect_hpos_status();
		$plugin_ver = defined( 'OFFERKIT_VERSION' ) ? OFFERKIT_VERSION : '';

		return array(
			__( 'OfferKit', 'offerkit-bundle-offers-for-woocommerce' ) => $plugin_ver,
			__( 'WordPress', 'offerkit-bundle-offers-for-woocommerce' )   => $this->format_version_status(
				is_string( $wp_version ) ? $wp_version : '',
				Requirements::MIN_WP
			),
			__( 'WooCommerce', 'offerkit-bundle-offers-for-woocommerce' ) => $this->format_version_status(
				defined( 'WC_VERSION' ) ? WC_VERSION : '',
				Requirements::MIN_WC
			),
			__( 'PHP', 'offerkit-bundle-offers-for-woocommerce' )         => $this->format_version_status(
				PHP_VERSION,
				Requirements::MIN_PHP
			),
			__( 'HPOS', 'offerkit-bundle-offers-for-woocommerce' ) => $hpos,
		);
	}

	/**
	 * Append the minimum-version compatibility result to a version value.
	 *
	 * @param string $version Current version.
	 * @param string $minimum Minimum supported version.
	 * @return string
	 */
	private function format_version_status( $version, $minimum ) {
		$version   = trim( (string) $version );
		$display   = '' !== $version
			? $version
			: __( 'Not detected', 'offerkit-bundle-offers-for-woocommerce' );
		$supported = '' !== $version && version_compare( $version, $minimum, '>=' );

		return sprintf(
			/* translators: 1: detected software version, 2: support status */
			__( '%1$s — %2$s', 'offerkit-bundle-offers-for-woocommerce' ),
			$display,
			$supported
				? __( 'Supported', 'offerkit-bundle-offers-for-woocommerce' )
				: __( 'Not supported', 'offerkit-bundle-offers-for-woocommerce' )
		);
	}

	/**
	 * Best-effort HPOS detection without requiring WC internals.
	 *
	 * @return string
	 */
	private function detect_hpos_status() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			if ( method_exists( '\Automattic\WooCommerce\Utilities\OrderUtil', 'custom_orders_table_usage_is_enabled' ) ) {
				return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
					? __( 'Enabled', 'offerkit-bundle-offers-for-woocommerce' )
					: __( 'Disabled', 'offerkit-bundle-offers-for-woocommerce' );
			}
		}

		$option = get_option( 'woocommerce_custom_orders_table_enabled', null );
		if ( null !== $option ) {
			return in_array( $option, array( 'yes', true, '1', 1 ), true )
				? __( 'Enabled', 'offerkit-bundle-offers-for-woocommerce' )
				: __( 'Disabled', 'offerkit-bundle-offers-for-woocommerce' );
		}

		return __( 'Unknown', 'offerkit-bundle-offers-for-woocommerce' );
	}
}
