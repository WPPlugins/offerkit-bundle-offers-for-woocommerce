<?php
/**
 * Add-to-cart result value object.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Success/failure result for cart mutations, with cart keys and messages.
 */
final class Add_To_Cart_Result {

	/**
	 * Whether the operation succeeded.
	 *
	 * @var bool
	 */
	private $success;

	/**
	 * Cart item keys created or touched.
	 *
	 * @var string[]
	 */
	private $cart_keys;

	/**
	 * Human-readable messages.
	 *
	 * @var string[]
	 */
	private $messages;

	/**
	 * Error messages when unsuccessful.
	 *
	 * @var array<int|string, string>
	 */
	private $errors;

	/**
	 * Constructor.
	 *
	 * @param bool                      $success   Whether add succeeded.
	 * @param string[]                  $cart_keys Cart item keys.
	 * @param string[]                  $messages  Informational messages.
	 * @param array<int|string, string> $errors    Error messages.
	 */
	private function __construct( $success, array $cart_keys = array(), array $messages = array(), array $errors = array() ) {
		$this->success   = (bool) $success;
		$this->cart_keys = array_values( $cart_keys );
		$this->messages  = array_values( $messages );
		$this->errors    = $errors;
	}

	/**
	 * Successful add-to-cart result.
	 *
	 * @param string[] $cart_keys Cart item keys.
	 * @param string[] $messages  Optional messages.
	 * @return self
	 */
	public static function success( array $cart_keys = array(), array $messages = array() ) {
		return new self( true, $cart_keys, $messages, array() );
	}

	/**
	 * Failed add-to-cart result.
	 *
	 * @param array<int|string, string> $errors   Error messages.
	 * @param string[]                  $messages Optional messages.
	 * @return self
	 */
	public static function failure( array $errors, array $messages = array() ) {
		return new self( false, array(), $messages, $errors );
	}

	/**
	 * Whether the operation succeeded.
	 *
	 * @return bool
	 */
	public function is_success() {
		return $this->success;
	}

	/**
	 * Whether the operation failed.
	 *
	 * @return bool
	 */
	public function is_failure() {
		return ! $this->success;
	}

	/**
	 * Cart item keys.
	 *
	 * @return string[]
	 */
	public function get_cart_keys() {
		return $this->cart_keys;
	}

	/**
	 * Informational messages.
	 *
	 * @return string[]
	 */
	public function get_messages() {
		return $this->messages;
	}

	/**
	 * Error messages.
	 *
	 * @return array<int|string, string>
	 */
	public function get_errors() {
		return $this->errors;
	}
}
