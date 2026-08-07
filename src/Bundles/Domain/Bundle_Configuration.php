<?php
/**
 * Bundle configuration DTO for schema v1.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Domain;

use OfferKit\Bundles\Schema\Schema_V1;

defined( 'ABSPATH' ) || exit;

/**
 * Structured wrapper around a schema v1 configuration array.
 */
final class Bundle_Configuration {

	/**
	 * Underlying schema array.
	 *
	 * @var array
	 */
	private $data;

	/**
	 * Constructor.
	 *
	 * @param array $data Configuration array.
	 */
	public function __construct( array $data = array() ) {
		$this->data = self::normalize( $data );
	}

	/**
	 * Create from an array.
	 *
	 * @param array $data Configuration array.
	 * @return self
	 */
	public static function from_array( array $data ) {
		return new self( $data );
	}

	/**
	 * Export as array.
	 *
	 * @return array
	 */
	public function to_array() {
		return $this->data;
	}

	/**
	 * Schema version.
	 *
	 * @return int
	 */
	public function get_schema_version() {
		return (int) $this->data['schemaVersion'];
	}

	/**
	 * Bundle type id when present.
	 *
	 * @return string
	 */
	public function get_type() {
		return (string) $this->data['type'];
	}

	/**
	 * Pricing block.
	 *
	 * @return array
	 */
	public function get_pricing() {
		return $this->data['pricing'];
	}

	/**
	 * Items list when present.
	 *
	 * @return array
	 */
	public function get_items() {
		return $this->data['items'];
	}

	/**
	 * Rules block.
	 *
	 * @return array
	 */
	public function get_rules() {
		return $this->data['rules'];
	}

	/**
	 * Display block.
	 *
	 * @return array
	 */
	public function get_display() {
		return $this->data['display'];
	}

	/**
	 * Inventory block.
	 *
	 * @return array
	 */
	public function get_inventory() {
		return $this->data['inventory'];
	}

	/**
	 * Read a top-level key.
	 *
	 * @param string $key     Config key.
	 * @param mixed  $fallback Default when missing.
	 * @return mixed
	 */
	public function get( $key, $fallback = null ) {
		return array_key_exists( $key, $this->data ) ? $this->data[ $key ] : $fallback;
	}

	/**
	 * Fill missing top-level keys with schema defaults.
	 *
	 * @param array $data Raw configuration.
	 * @return array
	 */
	private static function normalize( array $data ) {
		$pricing = ( isset( $data['pricing'] ) && is_array( $data['pricing'] ) )
			? array_merge( Schema_V1::default_pricing(), $data['pricing'] )
			: Schema_V1::default_pricing();

		$rules = ( isset( $data['rules'] ) && is_array( $data['rules'] ) )
			? array_merge( Schema_V1::default_rules(), $data['rules'] )
			: Schema_V1::default_rules();

		$display = ( isset( $data['display'] ) && is_array( $data['display'] ) )
			? array_merge( Schema_V1::default_display(), $data['display'] )
			: Schema_V1::default_display();

		$inventory = ( isset( $data['inventory'] ) && is_array( $data['inventory'] ) )
			? $data['inventory']
			: Schema_V1::default_inventory();

		$items = ( isset( $data['items'] ) && is_array( $data['items'] ) )
			? array_values( $data['items'] )
			: array();

		return array(
			'schemaVersion' => isset( $data['schemaVersion'] )
				? (int) $data['schemaVersion']
				: Schema_V1::VERSION,
			'type'          => isset( $data['type'] ) ? (string) $data['type'] : '',
			'pricing'       => $pricing,
			'items'         => $items,
			'rules'         => $rules,
			'display'       => $display,
			'inventory'     => $inventory,
			'groups'        => ( isset( $data['groups'] ) && is_array( $data['groups'] ) ) ? array_values( $data['groups'] ) : array(),
		);
	}
}
