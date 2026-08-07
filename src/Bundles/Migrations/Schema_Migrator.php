<?php
/**
 * Versioned bundle configuration migrator.
 *
 * @package OfferKit
 */

namespace OfferKit\Bundles\Migrations;

use OfferKit\Bundles\Schema\Schema_V1;

defined( 'ABSPATH' ) || exit;

/**
 * Applies explicit one-version-at-a-time transforms and fails closed when a
 * migration step is missing. This prevents newer code silently interpreting an
 * older or future schema incorrectly.
 */
final class Schema_Migrator {

	/**
	 * Target schema version.
	 *
	 * @var int
	 */
	private $target_version;

	/**
	 * Migrations keyed by source schema version.
	 *
	 * @var array<int, callable>
	 */
	private $migrations;

	/**
	 * Constructor.
	 *
	 * @param int                  $target_version Target schema version.
	 * @param array<int, callable> $migrations     Source-version migrations.
	 */
	public function __construct( $target_version = Schema_V1::VERSION, array $migrations = array() ) {
		$this->target_version = (int) $target_version;
		$this->migrations     = $migrations;
	}

	/**
	 * Whether the stored version already matches the target (no migration needed).
	 *
	 * @param int $from_version Stored schema version.
	 * @return bool
	 */
	public function needs_migration( $from_version ) {
		return (int) $from_version !== $this->target_version;
	}

	/**
	 * Migrate a configuration array through every intermediate version.
	 *
	 * @param array $configuration Configuration array.
	 * @param int   $from_version  Stored schema version.
	 * @return array Unchanged configuration when already at target.
	 */
	public function migrate( array $configuration, $from_version ) {
		$version = (int) $from_version;
		if ( ! $this->needs_migration( $version ) ) {
			return $configuration;
		}
		if ( $version < 1 || $version > $this->target_version ) {
			throw new \RuntimeException( 'Unsupported OfferKit schema version.' );
		}

		while ( $version < $this->target_version ) {
			if ( ! isset( $this->migrations[ $version ] ) || ! is_callable( $this->migrations[ $version ] ) ) {
				throw new \RuntimeException(
					sprintf(
						'Missing OfferKit schema migration from version %s.',
						esc_html( (string) $version )
					)
				);
			}
			$configuration = call_user_func( $this->migrations[ $version ], $configuration );
			if ( ! is_array( $configuration ) ) {
				throw new \RuntimeException( 'OfferKit schema migration returned invalid data.' );
			}
			++$version;
			$configuration['schemaVersion'] = $version;
		}

		return $configuration;
	}

	/**
	 * Target version.
	 *
	 * @return int
	 */
	public function get_target_version() {
		return $this->target_version;
	}
}
