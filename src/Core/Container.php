<?php
/**
 * Simple service container.
 *
 * @package OfferKit
 */

namespace OfferKit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Lightweight DI container with optional factory bindings.
 */
final class Container {

	/**
	 * Resolved instances.
	 *
	 * @var array<string, mixed>
	 */
	private $services = array();

	/**
	 * Factory callables keyed by id.
	 *
	 * @var array<string, callable>
	 */
	private $factories = array();

	/**
	 * Set a concrete service instance.
	 *
	 * @param string $id      Service id.
	 * @param mixed  $service Service instance.
	 * @return void
	 */
	public function set( $id, $service ) {
		$this->services[ $id ] = $service;
	}

	/**
	 * Bind a factory that creates the service on first get().
	 *
	 * @param string   $id      Service id.
	 * @param callable $factory Factory receiving this container.
	 * @return void
	 */
	public function bind( $id, $factory ) {
		$this->factories[ $id ] = $factory;
		unset( $this->services[ $id ] );
	}

	/**
	 * Whether a service or factory is registered.
	 *
	 * @param string $id Service id.
	 * @return bool
	 */
	public function has( $id ) {
		return isset( $this->services[ $id ] ) || isset( $this->factories[ $id ] );
	}

	/**
	 * Get a service, resolving a factory if needed.
	 *
	 * @param string $id Service id.
	 * @return mixed
	 *
	 * @throws \RuntimeException When the service is not registered.
	 */
	public function get( $id ) {
		if ( isset( $this->services[ $id ] ) ) {
			return $this->services[ $id ];
		}

		if ( isset( $this->factories[ $id ] ) ) {
			$this->services[ $id ] = call_user_func( $this->factories[ $id ], $this );
			unset( $this->factories[ $id ] );
			return $this->services[ $id ];
		}

		throw new \RuntimeException(
			esc_html(
				sprintf(
					'Service "%s" is not registered in the OfferKit container.',
					(string) $id
				)
			)
		);
	}
}
