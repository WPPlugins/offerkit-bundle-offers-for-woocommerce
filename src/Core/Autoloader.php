<?php
/**
 * Lightweight PSR-4 style autoloader (no Composer).
 *
 * @package OfferKit
 */

namespace OfferKit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Registers Free (and optionally Pro) namespace loaders.
 */
final class Autoloader {

	/**
	 * Whether the free autoloader is registered.
	 *
	 * @var bool
	 */
	private static $free_registered = false;

	/**
	 * Whether the Pro autoloader is registered.
	 *
	 * @var bool
	 */
	private static $pro_registered = false;

	/**
	 * Map OfferKit\ → /src/ (skips OfferKit\Pro\).
	 *
	 * @return void
	 */
	public static function register_free() {
		if ( self::$free_registered ) {
			return;
		}

		self::$free_registered = true;

		spl_autoload_register( array( __CLASS__, 'load_free' ) );
	}

	/**
	 * Map OfferKit\Pro\ → /pro/.
	 *
	 * Call only from premium-only bootstrap so free packages never register it.
	 *
	 * @return void
	 */
	public static function register_pro() {
		if ( self::$pro_registered ) {
			return;
		}

		if ( ! defined( 'OFFERKIT_PATH' ) || ! is_dir( OFFERKIT_PATH . 'pro' ) ) {
			return;
		}

		self::$pro_registered = true;

		spl_autoload_register( array( __CLASS__, 'load_pro' ) );
	}

	/**
	 * Autoload free classes from src/.
	 *
	 * @param string $class_name Fully-qualified class name.
	 * @return void
	 */
	public static function load_free( $class_name ) {
		$prefix = 'OfferKit\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		if ( 0 === strpos( $class_name, 'OfferKit\\Pro\\' ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = OFFERKIT_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}

	/**
	 * Autoload Pro classes from pro/.
	 *
	 * @param string $class_name Fully-qualified class name.
	 * @return void
	 */
	public static function load_pro( $class_name ) {
		$prefix = 'OfferKit\\Pro\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = OFFERKIT_PATH . 'pro/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
