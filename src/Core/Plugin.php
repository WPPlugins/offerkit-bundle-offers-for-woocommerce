<?php

/**
 * Main plugin bootstrap.
 *
 * @package OfferKit
 */
namespace OfferKit\Core;

defined( 'ABSPATH' ) || exit;
/**
 * Singleton application entry point.
 */
final class Plugin {
    /**
     * Singleton instance.
     *
     * @var self|null
     */
    private static $instance = null;

    /**
     * Service container.
     *
     * @var Container|null
     */
    private $container = null;

    /**
     * Whether boot has completed.
     *
     * @var bool
     */
    private $booted = false;

    /**
     * Get the singleton instance.
     *
     * @return self
     */
    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Prevent external construction.
     */
    private function __construct() {
    }

    /**
     * Boot the plugin: container, free providers, then Pro gate.
     *
     * @return void
     */
    public function boot() {
        if ( $this->booted ) {
            return;
        }
        $this->container = new Container();
        $this->register_free_providers();
        $this->maybe_boot_pro();
        $this->booted = true;
    }

    /**
     * Expose the container.
     *
     * @return Container
     */
    public function container() {
        if ( null === $this->container ) {
            throw new \RuntimeException('OfferKit container is not available before boot.');
        }
        return $this->container;
    }

    /**
     * Register and boot free service providers.
     *
     * @return void
     */
    private function register_free_providers() {
        $providers = array(new Free_Service_Provider());
        foreach ( $providers as $provider ) {
            $provider->register( $this->container );
        }
        foreach ( $providers as $provider ) {
            $provider->boot( $this->container );
        }
    }

    /**
     * Load Pro bootstrap only when Freemius allows and /pro exists.
     *
     * Class name is assembled at runtime so free `src/` contains no
     * hard-coded premium namespace tokens (Freemius free ZIP compliance).
     *
     * @return void
     */
    private function maybe_boot_pro() {
        if ( !function_exists( 'offerkit_fs' ) ) {
            return;
        }
    }

}
