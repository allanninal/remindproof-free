<?php

/**
 * Plugin Name:       Remindproof Renewal Notices and Cancellation for WooCommerce Subscriptions
 * Description:       Records each customer's agreement to auto-renewal, sends the renewal reminders state law asks for, and gives customers a cancel path that works online. Records and sends; it does not decide what your lawyer would.
 * Version:           0.10.0
 * Plugin URI:        https://www.allanninal.dev/remindproof/
 * Author:            Allan Ninal
 * Author URI:        https://allanninal.dev
 * License:           GPL-2.0-or-later
 * Text Domain:       remindproof
 * Domain Path:       /languages
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 *
 *
 * Two editions from one codebase. Everything the law asks for is free:
 * consent records, renewal reminders, the cancel page and the German button.
 * The paid edition (premium/, removed from the free download by Freemius) adds
 * save offers, the strictest-rule switch and WP-CLI.
 *
 * ---------------------------------------------------------------------------
 * WHY THIS PLUGIN EXISTS
 *
 * US automatic-renewal laws (California first, then a growing list of states)
 * ask a store that sells subscriptions to get clear consent at checkout, send
 * a reminder before certain renewals, and let customers cancel online.
 * WooCommerce Subscriptions does the billing; Remindproof does those three,
 * inside it, and keeps the record (plan section 1).
 *
 * WHAT IT MUST NEVER DO
 *
 * Claim a store is compliant. It records, reminds and offers a cancel path;
 * whether the wording is adequate is a lawyer's call (plan 4.4).
 *
 * Pre-tick the consent box, or fabricate a consent record that was not given.
 * Missing is a value: "no consent on file" (plan 3.3).
 *
 * @package Remindproof
 */
defined( 'ABSPATH' ) || exit;
// Both editions active at once (a paid zip installed beside the free one): the second copy
// stands down, and tells Freemius which file it is so the SDK can deactivate the free one.
if ( defined( 'REMINDPROOF_VERSION' ) ) {
    if ( function_exists( 'remindproof_fs' ) && remindproof_fs() ) {
        remindproof_fs()->set_basename( false, __FILE__ );
    }
    return;
}
define( 'REMINDPROOF_VERSION', '0.10.0' );
define( 'REMINDPROOF_FILE', __FILE__ );
define( 'REMINDPROOF_PATH', plugin_dir_path( __FILE__ ) );
/**
 * The Freemius product's id and public key.
 *
 * These are the PRODUCT's values, not the developer account's. The two look
 * alike; the developer pair yields a plugin that silently fails to license.
 *
 * Created in the Freemius dashboard 2026-11-22 (plan Phase 8). Emptied, the
 * licence gate answers false and only the free edition runs, which is the
 * correct failure: the alternative is giving the paid one away.
 * bin/freemius-setup.php checks that the key belongs to this id.
 */
define( 'REMINDPROOF_FS_ID', '45957' );
define( 'REMINDPROOF_FS_PUBLIC_KEY', 'pk_3c5df7d267c99b6a9869504c15df1' );
/**
 * Freemius bootstrap, as in the six siblings. Returns null when the product
 * is not configured yet or the SDK is absent; everything else goes through
 * remindproof_is_premium().
 */
if ( !function_exists( 'remindproof_fs' ) ) {
    function remindproof_fs() {
        global $remindproof_fs;
        if ( isset( $remindproof_fs ) ) {
            return $remindproof_fs;
        }
        $sdk = REMINDPROOF_PATH . 'vendor/freemius/wordpress-sdk/start.php';
        if ( '' === REMINDPROOF_FS_ID || !file_exists( $sdk ) ) {
            $remindproof_fs = null;
            return null;
        }
        require_once $sdk;
        $remindproof_fs = fs_dynamic_init( array(
            'id'               => REMINDPROOF_FS_ID,
            'slug'             => 'remindproof',
            'type'             => 'plugin',
            'public_key'       => REMINDPROOF_FS_PUBLIC_KEY,
            'is_premium'       => false,
            'is_premium_only'  => false,
            'premium_suffix'   => 'Pro',
            'is_org_compliant' => false,
            'has_addons'       => false,
            'has_paid_plans'   => true,
            'trial'            => array(
                'days'               => 14,
                'is_require_payment' => false,
            ),
            'menu'             => array(
                'slug'    => 'remindproof',
                'parent'  => array(
                    'slug' => 'woocommerce',
                ),
                'contact' => false,
                'support' => false,
            ),
            'is_live'          => true,
        ) );
        return $remindproof_fs;
    }

    remindproof_fs();
    do_action( 'remindproof_fs_loaded' );
    // Freemius refuses a plugin with an uninstall.php, so uninstall is handled here, as in
    // the siblings. Loaded on purpose: on uninstall the licence may be gone and the
    // plugins_loaded branch never ran. It keeps the records unless the store opts out.
    if ( remindproof_fs() ) {
        remindproof_fs()->add_action( 'after_uninstall', static function () : void {
            // Deleting one edition while the other runs (free to paid) must not touch its data.
            if ( class_exists( 'Remindproof_Takeover', false ) ) {
                return;
            }
            require_once REMINDPROOF_PATH . 'includes/store/class-schema.php';
            Remindproof_Schema::uninstall();
        } );
    }
}
/**
 * Is this the paid edition with an active trial or licence? False while Freemius
 * is not wired up, which leaves the free edition running.
 */
if ( !function_exists( 'remindproof_is_premium' ) ) {
    function remindproof_is_premium() : bool {
        $fs = remindproof_fs();
        return $fs && $fs->is_premium() && $fs->can_use_premium_code();
    }

}
/**
 * The same question, filterable, for the test harnesses only. A filter and not
 * an option: it has to be added by code already running on the site.
 */
if ( !function_exists( 'remindproof_can_use_paid' ) ) {
    function remindproof_can_use_paid() : bool {
        /**
         * Filter whether the paid tier is available.
         *
         * @param bool $is_premium
         */
        return (bool) apply_filters( 'remindproof_is_premium', remindproof_is_premium() );
    }

}
// The free edition updates itself from its GitHub releases; Freemius updates the paid one.
if ( remindproof_fs() && !remindproof_fs()->is_premium() ) {
    require_once REMINDPROOF_PATH . 'includes/class-github-updater.php';
    ( new Remindproof_GitHub_Updater(REMINDPROOF_FILE, REMINDPROOF_VERSION) )->boot();
}
/**
 * The bundled translations. There is no wordpress.org listing, so WordPress
 * never downloads a language pack for this plugin; the files ship in languages/.
 */
add_action( 'init', static function () : void {
    load_plugin_textdomain( 'remindproof', false, dirname( plugin_basename( REMINDPROOF_FILE ) ) . '/languages' );
}, 1 );
/**
 * Declare HPOS compatibility from commit one. Orders and subscriptions are read
 * and written only through CRUD; spikes S-1 to S-4 ran with HPOS on and off.
 */
add_action( 'before_woocommerce_init', static function () : void {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', REMINDPROOF_FILE, true );
    }
} );
/**
 * Load the plugin, once WooCommerce and WooCommerce Subscriptions are known to
 * be there. Without either, nothing hooks (plan 4.1).
 */
add_action( 'plugins_loaded', static function () : void {
    if ( !class_exists( 'WooCommerce' ) || !class_exists( 'WC_Subscriptions' ) ) {
        return;
    }
    // The pure core: declarations only, no side effects on load.
    foreach ( ( glob( REMINDPROOF_PATH . 'includes/engine/class-*.php' ) ?: array() ) as $engine ) {
        require_once $engine;
    }
    // The tables: consent records, texts and the log.
    foreach ( ( glob( REMINDPROOF_PATH . 'includes/store/class-*.php' ) ?: array() ) as $store ) {
        require_once $store;
    }
    Remindproof_Schema::migrate();
    require_once REMINDPROOF_PATH . 'includes/class-settings.php';
    require_once REMINDPROOF_PATH . 'includes/class-privacy.php';
    Remindproof_Privacy::boot();
    // If the takeover ran last time and may not now (switched off, or an untested
    // WooCommerce Subscriptions version), hand its reminders back. Nothing is half on.
    require_once REMINDPROOF_PATH . 'includes/class-takeover.php';
    Remindproof_Takeover::maybe_hand_back();
    require_once REMINDPROOF_PATH . 'includes/class-cancel.php';
    Remindproof_Cancel::boot();
    require_once REMINDPROOF_PATH . 'includes/class-kuendigung.php';
    Remindproof_Kuendigung::boot();
    require_once REMINDPROOF_PATH . 'includes/class-texts.php';
    require_once REMINDPROOF_PATH . 'includes/class-rules.php';
    // The WooCommerce layer: the only code that reads or writes orders and subscriptions.
    foreach ( ( glob( REMINDPROOF_PATH . 'includes/wc/class-*.php' ) ?: array() ) as $wc ) {
        require_once $wc;
    }
    // The paid edition only, and only with a trial or licence. Before the admin, so its tab registers.
    if ( remindproof_can_use_paid() && is_file( REMINDPROOF_PATH . 'premium/bootstrap.php' ) ) {
        require_once REMINDPROOF_PATH . 'premium/bootstrap.php';
    }
    foreach ( ( glob( REMINDPROOF_PATH . 'includes/admin/class-*.php' ) ?: array() ) as $admin ) {
        require_once $admin;
    }
    if ( is_admin() ) {
        Remindproof_Admin::boot( remindproof_can_use_paid() );
    }
    Remindproof_Checkout_Classic::boot();
    Remindproof_Checkout_Block::boot();
    Remindproof_Consent_Recorder::boot();
    Remindproof_My_Account::boot();
    Remindproof_Scheduler::boot();
    Remindproof_Reminders::boot();
    Remindproof_Takeover::boot();
} );
// Deactivating hands WooCommerce Subscriptions its reminders back, as a lapse does.
register_deactivation_hook( __FILE__, static function () : void {
    if ( class_exists( 'Remindproof_Takeover' ) && get_option( Remindproof_Takeover::ACTIVE_OPTION ) ) {
        Remindproof_Takeover::hand_back( 'deactivated' );
    }
} );