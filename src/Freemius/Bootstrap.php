<?php

/**
 * Freemius SDK bootstrap.
 *
 * @package OfferKit
 */
defined( 'ABSPATH' ) || exit;
if ( !function_exists( 'offerkit_fs' ) ) {
    /**
     * Create a helper function for easy SDK access.
     *
     * @return Freemius
     */
    function offerkit_fs() {
        global $offerkit_fs;
        if ( !isset( $offerkit_fs ) ) {
            // Include Freemius SDK.
            require_once OFFERKIT_PATH . 'vendor/freemius/start.php';
            /*
             * Freemius may schedule its first sync while plugins are still loading.
             * WooCommerce's cron filter translates schedule labels, which WordPress
             * 6.7+ correctly flags when that filter runs before `init`. The Freemius
             * event only needs WordPress's built-in `daily` schedule, so temporarily
             * exclude WooCommerce's additional schedules from this one SDK call.
             */
            $woocommerce_cron_callback = array('WC_Install', 'cron_schedules');
            $woocommerce_cron_priority = false;
            if ( !did_action( 'init' ) ) {
                $woocommerce_cron_priority = has_filter( 'cron_schedules', $woocommerce_cron_callback );
                if ( false !== $woocommerce_cron_priority ) {
                    remove_filter( 'cron_schedules', $woocommerce_cron_callback, $woocommerce_cron_priority );
                }
            }
            try {
                $offerkit_fs = fs_dynamic_init( array(
                    'id'               => '34775',
                    'slug'             => 'offerkit-bundle-offers-for-woocommerce',
                    'premium_slug'     => 'offerkit-bundle-offers-for-woocommerce-pro',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_db6c25d747e8518ad5b0d1fdbc055',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'trial'            => array(
                        'days'               => 7,
                        'is_require_payment' => false,
                    ),
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'slug'       => 'offerkit',
                        'capability' => 'manage_woocommerce',
                        'contact'    => false,
                        'support'    => false,
                        'parent'     => array(
                            'slug' => 'woocommerce',
                        ),
                    ),
                    'is_live'          => true,
                ) );
            } finally {
                if ( false !== $woocommerce_cron_priority ) {
                    add_filter( 'cron_schedules', $woocommerce_cron_callback, $woocommerce_cron_priority );
                }
            }
        }
        return $offerkit_fs;
    }

    // Init Freemius.
    offerkit_fs();
    \OfferKit\Freemius\License_Activation_Guard::register();
    // Signal that SDK was initiated.
    do_action( 'offerkit_fs_loaded' );
}