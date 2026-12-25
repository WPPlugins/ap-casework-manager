<?php

/**
 * The plugin bootstrap file
 *
 * @link              https://ancestorpress.com/
 * @since             0.1.0
 * @package           APCWM_Casework_Manager
 *
 * @wordpress-plugin
 * Plugin Name:       AP Casework Manager
 * Plugin URI:        https://www.ancestorpress.com/ap-casework-manager-wordpress-plugin/
 * Description:       Client casework for professional genealogists, on your own website: enquiries, client records with GDPR tools, a genealogy intake form sent as a private link, and secure uploads.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            AncestorPress
 * Author URI:        https://ancestorpress.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Copyright:         Copyright (c) 2026 Symposium Group Ltd
 * Text Domain:       ap-casework-manager
 * Domain Path:       /languages
 */
// If this file is called directly, abort.
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Current plugin version.
 */
define( 'APCWM_VERSION', '1.1.0' );
/**
 * Plugin directory path and URL constants.
 */
define( 'APCWM_PATH', plugin_dir_path( __FILE__ ) );
define( 'APCWM_DIR', plugin_dir_path( __FILE__ ) );
define( 'APCWM_FILE', __FILE__ );
define( 'APCWM_URL', plugin_dir_url( __FILE__ ) );
require_once APCWM_PATH . 'includes/db/class-apcwm-db.php';
require_once APCWM_PATH . 'includes/class-apcwm-activator.php';
require_once APCWM_PATH . 'includes/class-apcwm-deactivator.php';
require_once APCWM_PATH . 'includes/class-apcwm-clients.php';
require_once APCWM_PATH . 'includes/class-apcwm-engagement.php';
require_once APCWM_PATH . 'includes/class-apcwm-tokens.php';
require_once APCWM_PATH . 'includes/class-apcwm-files.php';
require_once APCWM_PATH . 'includes/class-apcwm-intake.php';
require_once APCWM_PATH . 'includes/class-apcwm-privacy.php';
require_once APCWM_PATH . 'admin/class-apcwm-admin.php';
require_once APCWM_PATH . 'public/class-apcwm-microsite.php';
// Freemius: product 35006 in the AncestorPress store (15032). The public key
// is public by design; the product's secret key lives in the dashboard only.
// The SDK is the suite's patched 2.13.5 (vendor/freemius/BWD-PATCH-NOTES.md).
// If another copy of this plugin is already loaded (both editions installed),
// let the SDK hand over to it.
if ( function_exists( 'apcwm_fs' ) ) {
    apcwm_fs()->set_basename( false, __FILE__ );
} else {
    if ( !function_exists( 'apcwm_fs' ) ) {
        /**
         * The plugin's Freemius instance.
         *
         * @return Freemius
         */
        function apcwm_fs() {
            global $apcwm_fs;
            if ( !isset( $apcwm_fs ) ) {
                require_once APCWM_PATH . 'vendor/freemius/start.php';
                $apcwm_fs = fs_dynamic_init( array(
                    'id'               => '35006',
                    'slug'             => 'ap-casework-manager',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_005367305f88130c76c09ab4f76a1',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'slug'    => 'apcwm',
                        'support' => true,
                        'contact' => false,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $apcwm_fs;
        }

        apcwm_fs();
        // The SDK hardcodes the Support Forum link to WordPress.org and
        // never reads the plan's support fields, so route it here.
        apcwm_fs()->add_filter( 'support_forum_url', function ( $url ) {
            // Everyone is sent to the AncestorPress support desk page,
            // where every support request for this plugin is answered.
            unset($url);
            return 'https://bwtlsupport.com/ancestorpress-casework-manager/';
        } );
        do_action( 'apcwm_fs_loaded' );
    }
    /**
     * Keep Freemius screens within the plugin's own top-level page.
     *
     * @return string
     */
    function apcwm_fs_settings_url() {
        return admin_url( 'admin.php?page=apcwm' );
    }

    apcwm_fs()->add_filter( 'connect_url', 'apcwm_fs_settings_url' );
    apcwm_fs()->add_filter( 'after_skip_url', 'apcwm_fs_settings_url' );
    apcwm_fs()->add_filter( 'after_connect_url', 'apcwm_fs_settings_url' );
    apcwm_fs()->add_filter( 'after_pending_connect_url', 'apcwm_fs_settings_url' );
    // Uninstall cleanup goes through the Freemius hook: Freemius rejects a zip
    // that contains uninstall.php. Settings go; casework data goes only when
    // the practitioner has asked for it (spec-08 Section 14).
    apcwm_fs()->add_action( 'after_uninstall', array('APCWM_Deactivator', 'uninstall') );
    // The review prompt's first-seen record and this plugin's own stored answers.
    apcwm_fs()->add_action( 'after_uninstall', array('APCWM_Review_Prompt_Boot', 'uninstall') );
}
register_activation_hook( __FILE__, array('APCWM_Activator', 'activate') );
register_deactivation_hook( __FILE__, array('APCWM_Deactivator', 'deactivate') );
// Self-heal: an upgrade that lands by file copy never fires the activation
// hook, so the schema check runs on every admin load and re-installs when the
// stored revision is behind.
add_action( 'plugins_loaded', array('APCWM_Activator', 'maybe_install') );
add_action( 'admin_notices', array('APCWM_Activator', 'schema_error_notice') );
APCWM_Admin::init();
APCWM_Privacy::init();
APCWM_Microsite::init();
// The AncestorPress Support Copilot (the shared BWD module, vendored in
// includes/support-copilot/), in both editions, required here at file scope so it
// takes part in the module's newest-wins negotiation at plugins_loaded.
require_once APCWM_PATH . 'includes/class-apcwm-support-copilot-boot.php';
APCWM_Support_Copilot_Boot::register();
// WordPress.org review prompt (the shared BWD module, vendored in
// includes/review-prompt/), in both editions and identical in each, required here
// at file scope so it takes part in the module's newest-wins negotiation at
// plugins_loaded. It asks once the user has had a real success, and every answer
// is stored, so a dismissed ask never comes back.
require_once APCWM_PATH . 'includes/class-apcwm-review-prompt-boot.php';
APCWM_Review_Prompt_Boot::register();