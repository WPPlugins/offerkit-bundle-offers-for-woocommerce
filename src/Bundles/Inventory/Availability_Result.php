<?php
/**
 * Structured bundle availability DTO.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Inventory;

defined( 'ABSPATH' ) || exit;

/**
 * Max purchasable quantity and limiting component metadata.
 */
final class Availability_Result {

	/**
	 * Max bundle quantity (null = unlimited).
	 *
	 * @var int|null
	 */
	private $max_quantity;

	/**
	 * Item id of the limiting component, if any.
	 *
	 * @var string|null
	 */
	private $limiting_item_id;

	/**
	 * Per-component availability rows.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $components;

	/**
	 * Constructor.
	 *
	 * @param int|null                         $max_quantity     Max bundles (null = unlimited).
	 * @param string|null                      $limiting_item_id Limiting item id.
	 * @param array<int, array<string, mixed>> $components       Component rows.
	 */
	public function __construct( $max_quantity, $limiting_item_id = null, array $components = array() ) {
		$this->max_quantity     = null === $max_quantity ? null : max( 0, (int) $max_quantity );
		$this->limiting_item_id = null !== $limiting_item_id && '' !== $limiting_item_id
			? (string) $limiting_item_id
			: null;
		$this->components       = array_values( $components );
	}

	/**
	 * Maximum purchasable bundle quantity, or null when unlimited.
	 *
	 * @return int|null
	 */
	public function get_max_quantity() {
		return $this->max_quantity;
	}

	/**
	 * Whether at least one bundle can be purchased (or stock is unlimited).
	 *
	 * @return bool
	 */
	public function is_available() {
		return null === $this->max_quantity || $this->max_quantity >= 1;
	}

	/**
	 * Limiting component item id.
	 *
	 * @return string|null
	 */
	public function get_limiting_item_id() {
		return $this->limiting_item_id;
	}

	/**
	 * Component availability details.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_components() {
		return $this->components;
	}
}
