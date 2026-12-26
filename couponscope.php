<?php

/**
 * Plugin Name:       CouponScope – Coupon & Margin Audit for WooCommerce
 * Description:       Test coupons on a sample cart and check discounts, costs and gross margins before your next sale.
 * Version:           1.0.12
 * Requires at least: 6.5
 * Requires Plugins: woocommerce
 * Requires PHP:      7.4
 * Author:            WPVOID
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       couponscope-coupon-margin-audit-for-woocommerce
 * WC requires at least: 9.0
 * WC tested up to:   11.3
 *
 * @package CouponScope
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// When the premium version is active, this call tells Freemius to auto-deactivate the free version.
if ( function_exists( 'couponscope_fs' ) ) {
    if ( did_action( 'couponscope_fs_loaded' ) ) {
        couponscope_fs()->set_basename( false, __FILE__ );
    }
    // Freemius handles edition switches in wp-admin. WP-CLI skips those admin
    // hooks, so deactivate only the previously loaded edition at the same scope.
    if ( defined( 'WP_CLI' ) && WP_CLI && !is_admin() && defined( 'COUPONSCOPE_FILE' ) ) {
        register_activation_hook( __FILE__, static function ( $network_wide ) {
            $previous = plugin_basename( COUPONSCOPE_FILE );
            if ( is_plugin_active( $previous ) && is_plugin_active_for_network( $previous ) === (bool) $network_wide ) {
                deactivate_plugins( $previous, false, $network_wide );
            }
        } );
    }
} else {
    define( 'COUPONSCOPE_VERSION', '1.0.12' );
    define( 'COUPONSCOPE_FILE', __FILE__ );
    define( 'COUPONSCOPE_PATH', plugin_dir_path( __FILE__ ) );
    define( 'COUPONSCOPE_URL', plugin_dir_url( __FILE__ ) );
    define( 'COUPONSCOPE_SLUG', 'couponscope-coupon-margin-audit-for-woocommerce' );
    define( 'COUPONSCOPE_PREMIUM_SLUG', COUPONSCOPE_SLUG . '-premium' );
    // DO NOT REMOVE this if — it is essential for the function_exists() call above to work correctly.
    if ( !function_exists( 'couponscope_fs' ) ) {
        /**
         * Return this product’s shared Freemius instance.
         *
         * @return Freemius
         */
        function couponscope_fs() {
            global $couponscope_fs;
            if ( !isset( $couponscope_fs ) ) {
                require_once __DIR__ . '/vendor/freemius/start.php';
                // Freemius adds this update header to Pro only. Folder names can change after upload.
                $headers = get_file_data( __FILE__, array(
                    'updates' => 'Update URI',
                ) );
                // Freemius rewrites the inline is_premium flag when packaging Pro.
                $couponscope_fs = fs_dynamic_init( array(
                    'id'               => '48718',
                    'slug'             => COUPONSCOPE_SLUG,
                    'premium_slug'     => COUPONSCOPE_PREMIUM_SLUG,
                    'type'             => 'plugin',
                    'public_key'       => 'pk_abf41e8a5a1d02a854fcb90300d18',
                    'is_premium'       => false,
                    'anonymous_mode'   => '' === $headers['updates'],
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'trial'            => array(
                        'days'               => 7,
                        'is_require_payment' => false,
                    ),
                    'menu'             => array(
                        'slug'    => COUPONSCOPE_SLUG,
                        'contact' => false,
                        'support' => false,
                        'parent'  => array(
                            'slug' => 'woocommerce',
                        ),
                    ),
                    'is_live'          => true,
                ) );
            }
            return $couponscope_fs;
        }

    }
    /**
     * Start the SDK on a normal request or during SDK cleanup.
     */
    function couponscope_boot_sdk() {
        if ( did_action( 'couponscope_fs_loaded' ) ) {
            return;
        }
        // Use the bundled artwork on connection and account screens, even offline.
        couponscope_fs()->add_filter( 'plugin_icon', static function () {
            return COUPONSCOPE_PATH . 'assets/icon.png';
        } );
        couponscope_fs()->add_filter( 'show_trial', '__return_false' );
        // Older installations can already have the SDK promotion queued.
        if ( is_admin() && couponscope_fs()->is_in_trial_promotion() ) {
            couponscope_fs()->remove_sticky( 'trial_promotion' );
        }
        couponscope_fs()->add_action( 'after_uninstall', 'couponscope_uninstall' );
        do_action( 'couponscope_fs_loaded' );
    }

    // WordPress includes inactive plugins for uninstall after plugins_loaded, too.
    // Load the SDK before its registered uninstall callback needs the Freemius class.
    add_action( 'uninstall_' . plugin_basename( __FILE__ ), static function () {
        if ( has_action( 'uninstall_' . plugin_basename( __FILE__ ), array('Freemius', '_uninstall_plugin_hook') ) ) {
            couponscope_boot_sdk();
        }
    }, 1 );
    // Sample carts use product and coupon APIs without reading or writing orders.
    add_action( 'before_woocommerce_init', static function () {
        if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', COUPONSCOPE_FILE, true );
        }
    } );
    require_once COUPONSCOPE_PATH . 'includes/class-activation.php';
    register_activation_hook( __FILE__, array(CouponScope\Activation::class, 'remember') );
    add_action( 'load-plugins.php', array(CouponScope\Activation::class, 'confirmation') );
    add_action( 'plugins_loaded', 'couponscope_load', 20 );
    /**
     * Register the audit only when the required WooCommerce APIs are available.
     */
    function couponscope_load() {
        // Core checks plugin availability. Also guard the minimum version and later deactivation.
        if ( !class_exists( 'WooCommerce' ) || !defined( 'WC_VERSION' ) || version_compare( WC_VERSION, '9.0', '<' ) ) {
            add_action( 'admin_notices', static function () {
                if ( current_user_can( 'activate_plugins' ) ) {
                    echo '<div class="notice notice-warning"><p>' . esc_html__( 'CouponScope needs WooCommerce 9.0 or later. Install, activate or update WooCommerce to enable coupon audits.', 'couponscope-coupon-margin-audit-for-woocommerce' ) . '</p></div>';
                }
            } );
            return;
        }
        couponscope_boot_sdk();
        require_once COUPONSCOPE_PATH . 'includes/class-audit.php';
        if ( is_admin() ) {
            require_once COUPONSCOPE_PATH . 'includes/class-admin.php';
            CouponScope\Admin::register();
        }
    }

    /**
     * Stop scheduled reviews without deleting saved settings.
     */
    function couponscope_deactivate() {
        wp_clear_scheduled_hook( 'couponscope_review' );
    }

    /**
     * Remove the saved sample, report history and any remaining scheduled event.
     */
    function couponscope_uninstall() {
        couponscope_deactivate();
        delete_option( 'couponscope_watch' );
        delete_option( 'couponscope_history' );
    }

    register_deactivation_hook( __FILE__, 'couponscope_deactivate' );
    // The SDK skips registration when WooCommerce or a logged-in administrator is absent.
    register_deactivation_hook( __FILE__, static function () {
        if ( !did_action( 'couponscope_fs_loaded' ) || !get_current_user_id() ) {
            register_uninstall_hook( __FILE__, 'couponscope_uninstall' );
        }
    } );
}