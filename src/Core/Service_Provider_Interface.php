<?php
/**
 * Service provider contract.
 *
 * @package OfferKit
 */

namespace OfferKit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Registers services on the container and optionally boots them.
 */
interface Service_Provider_Interface {

	/**
	 * Register bindings on the container.
	 *
	 * @param Container $container Service container.
	 * @return void
	 */
	public function register( Container $container );

	/**
	 * Boot services after all providers have registered.
	 *
	 * @param Container $container Service container.
	 * @return void
	 */
	public function boot( Container $container );
}
