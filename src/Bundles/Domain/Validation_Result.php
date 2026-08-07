<?php
/**
 * Validation result value object.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable-ish success/failure result with messages and errors.
 */
final class Validation_Result {

	/**
	 * Whether validation passed.
	 *
	 * @var bool
	 */
	private $ok;

	/**
	 * Informational messages.
	 *
	 * @var string[]
	 */
	private $messages;

	/**
	 * Error messages keyed by field when useful.
	 *
	 * @var array<int|string, string>
	 */
	private $errors;

	/**
	 * Constructor.
	 *
	 * @param bool                      $ok       Whether validation passed.
	 * @param string[]                  $messages Informational messages.
	 * @param array<int|string, string> $errors   Error messages.
	 */
	private function __construct( $ok, array $messages = array(), array $errors = array() ) {
		$this->ok       = (bool) $ok;
		$this->messages = array_values( $messages );
		$this->errors   = $errors;
	}

	/**
	 * Successful validation result.
	 *
	 * @param string[] $messages Optional messages.
	 * @return self
	 */
	public static function success( array $messages = array() ) {
		return new self( true, $messages, array() );
	}

	/**
	 * Failed validation result.
	 *
	 * @param array<int|string, string> $errors   Error messages.
	 * @param string[]                  $messages Optional messages.
	 * @return self
	 */
	public static function failure( array $errors, array $messages = array() ) {
		return new self( false, $messages, $errors );
	}

	/**
	 * Whether validation passed.
	 *
	 * @return bool
	 */
	public function is_ok() {
		return $this->ok;
	}

	/**
	 * Whether validation failed.
	 *
	 * @return bool
	 */
	public function is_failure() {
		return ! $this->ok;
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
