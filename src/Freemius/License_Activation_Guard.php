<?php
/**
 * Compatibility guard for Freemius license activation UI.
 *
 * @package OfferKit
 */

namespace OfferKit\Freemius;

defined( 'ABSPATH' ) || exit;

/**
 * Prevents stale Freemius plan data from leaking a PHP warning into admin UI.
 */
final class License_Activation_Guard {

	/**
	 * Whether this class installed the current error handler.
	 *
	 * @var bool
	 */
	private static $handling = false;

	/**
	 * Surround the Freemius license dialog callback at its default priority.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_footer', array( __CLASS__, 'start' ), 9 );
		add_action( 'admin_footer', array( __CLASS__, 'stop' ), 11 );
	}

	/**
	 * Install the narrow warning handler only when Freemius will render its dialog.
	 *
	 * @return void
	 */
	public static function start() {
		if ( ! function_exists( 'offerkit_fs' ) ) {
			return;
		}

		$fs = offerkit_fs();
		if ( ! is_object( $fs ) || ! has_action( 'admin_footer', array( $fs, '_add_license_activation_dialog_box' ) ) ) {
			return;
		}

		set_error_handler( array( __CLASS__, 'handle_warning' ) );
		self::$handling = true;
	}

	/**
	 * Restore the handler that was active before the Freemius dialog rendered.
	 *
	 * @return void
	 */
	public static function stop() {
		if ( ! self::$handling ) {
			return;
		}

		restore_error_handler();
		self::$handling = false;
	}

	/**
	 * Suppress only Freemius's missing license-plan title warning.
	 *
	 * Returning false delegates every unrelated error to the previous handler.
	 *
	 * @param int    $severity   PHP error severity.
	 * @param string $message    PHP error message.
	 * @param string $error_file File that triggered the error.
	 * @return bool
	 */
	public static function handle_warning( $severity, $message, $error_file ) {
		$normalized_file = str_replace( '\\', '/', (string) $error_file );

		return E_WARNING === $severity
			&& false !== strpos( (string) $message, 'Attempt to read property' )
			&& false !== strpos( (string) $message, 'title' )
			&& false !== strpos( (string) $message, 'on false' )
			&& false !== strpos( $normalized_file, '/vendor/freemius/templates/forms/license-activation.php' );
	}
}
