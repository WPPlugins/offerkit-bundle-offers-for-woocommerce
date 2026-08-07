<?php
/**
 * Bundle type registry.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Types;

use OfferKit\Bundles\Contracts\Bundle_Type_Interface;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and resolves bundle type implementations by id.
 *
 * Free types are registered from Free_Service_Provider; Pro types append later.
 */
final class Type_Registry {

	/**
	 * Registered types keyed by id.
	 *
	 * @var array<string, Bundle_Type_Interface>
	 */
	private $types = array();

	/**
	 * Register a bundle type.
	 *
	 * @param Bundle_Type_Interface $type Type implementation.
	 * @return void
	 *
	 * @throws InvalidArgumentException When the type id is empty or already registered.
	 */
	public function register( Bundle_Type_Interface $type ) {
		$id = $type->get_id();

		if ( '' === $id ) {
			throw new InvalidArgumentException( 'Bundle type id must not be empty.' );
		}

		if ( isset( $this->types[ $id ] ) ) {
			throw new InvalidArgumentException(
				sprintf(
					'Bundle type "%s" is already registered.',
					esc_html( (string) $id )
				)
			);
		}

		$this->types[ $id ] = $type;
	}

	/**
	 * Whether a type id is registered.
	 *
	 * @param string $id Type id.
	 * @return bool
	 */
	public function has( $id ) {
		return isset( $this->types[ (string) $id ] );
	}

	/**
	 * Get a registered type, or null when unknown.
	 *
	 * @param string $id Type id.
	 * @return Bundle_Type_Interface|null
	 */
	public function get( $id ) {
		$id = (string) $id;

		return isset( $this->types[ $id ] ) ? $this->types[ $id ] : null;
	}

	/**
	 * All registered types keyed by id.
	 *
	 * @return array<string, Bundle_Type_Interface>
	 */
	public function all() {
		return $this->types;
	}
}
