<?php
/**
 * Plugin Name:       Directorist - Listing Importer
 * Plugin URI:        https://directorist.com/
 * Description:       Bulk import listings from Google Business Profile data and legal RSS/feed sources.
 * Version:           1.1.2
 * Author:            wpwax
 * Author URI:        https://wpwax.com/
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       directorist-listing-importer
 * Domain Path:       /languages
 * Requires at least: 5.8
 * Requires PHP:      7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ── Constants ────────────────────────────────────────────────────────────────
define( 'DLI_VERSION',   '1.1.2' );
define( 'DLI_FILE',      __FILE__ );
define( 'DLI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'DLI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'DLI_TEXT_DOMAIN', 'directorist-listing-importer' );
define( 'DLI_PAGE_SLUG', 'directorist-listing-import' );
define( 'DLI_OPTION_FEEDS', 'directorist_listing_import_feeds' );
define( 'DLI_OPTION_LOGS',  'directorist_listing_import_logs' );
define( 'DLI_OPTION_SETTINGS', 'directorist_listing_import_settings' );
define( 'DLI_LEGACY_OPTION_FEEDS', 'directorsync_feeds' );
define( 'DLI_LEGACY_OPTION_LOGS', 'directorsync_logs' );
define( 'DLI_LEGACY_OPTION_SETTINGS', 'directorsync_settings' );
define( 'DLI_CRON_HOOK', 'directorist_listing_import_run_feeds' );
define( 'DLI_LEGACY_CRON_HOOK', 'directorsync_run_feeds' );
define( 'DLI_AUTHOR_URL', 'https://directorist.com' );
define( 'DLI_ITEM_ID', 370853 );

define( 'DLIG_VERSION', DLI_VERSION );
define( 'DLIG_FILE', DLI_FILE );
define( 'DLIG_DIR', DLI_PLUGIN_DIR . 'google/' );
define( 'DLIG_URL', DLI_PLUGIN_URL . 'google/' );
define( 'DLIG_TEXT_DOMAIN', DLI_TEXT_DOMAIN );

// ── Autoload classes ──────────────────────────────────────────────────────────
require_once DLI_PLUGIN_DIR . 'includes/class-feed-manager.php';
require_once DLI_PLUGIN_DIR . 'includes/class-feed-discovery.php';
require_once DLI_PLUGIN_DIR . 'includes/class-importer.php';
require_once DLI_PLUGIN_DIR . 'includes/class-scheduler.php';
require_once DLI_PLUGIN_DIR . 'admin/class-admin-page.php';

require_once DLIG_DIR . 'includes/class-settings.php';
require_once DLIG_DIR . 'includes/class-field-mapping.php';
require_once DLIG_DIR . 'includes/class-installer.php';
require_once DLIG_DIR . 'includes/class-google-places-client.php';
require_once DLIG_DIR . 'includes/class-review-mapper.php';
require_once DLIG_DIR . 'includes/class-importer.php';
require_once DLIG_DIR . 'includes/class-admin-page.php';
require_once DLIG_DIR . 'includes/class-ajax-import.php';
require_once DLIG_DIR . 'includes/class-plugin.php';

require_once DLI_PLUGIN_DIR . 'includes/mcp/class-compatibility.php';
add_action( 'admin_notices', [ 'DLI_MCP_Compatibility', 'admin_notice' ] );

// Registration is independent of the current actor and never upgrades storage.
require_once DLI_PLUGIN_DIR . 'includes/mcp/class-store.php';
require_once DLI_PLUGIN_DIR . 'includes/mcp/class-source.php';
require_once DLI_PLUGIN_DIR . 'includes/mcp/class-listing-writer.php';
require_once DLI_PLUGIN_DIR . 'includes/mcp/class-configuration.php';
require_once DLI_PLUGIN_DIR . 'includes/mcp/class-sync.php';
require_once DLI_PLUGIN_DIR . 'includes/mcp/class-google.php';
require_once DLI_PLUGIN_DIR . 'includes/mcp/class-service.php';
require_once DLI_PLUGIN_DIR . 'includes/mcp/class-schema.php';
require_once DLI_PLUGIN_DIR . 'includes/mcp/class-integration.php';
add_action( 'admin_init', [ 'DLI_MCP_Store', 'upgrade' ] );
add_action( 'directorist_mcp_register', [ 'DLI_MCP_Integration', 'register' ] );
add_action( 'dli_mcp_worker', [ 'DLI_MCP_Service', 'work' ] );
add_action( 'dli_mcp_sync_feed', [ 'DLI_MCP_Sync', 'tick' ] );

// ── Bootstrap ────────────────────────────────────────────────────────────────
add_action( 'plugins_loaded', 'directorist_listing_import_init' );
add_action( 'admin_init', 'directorist_listing_import_update_controller' );

function directorist_listing_import_update_controller(): void {
    if ( ! class_exists( 'EDD_SL_Plugin_Updater' ) ) {
        require_once DLI_PLUGIN_DIR . 'includes/EDD_SL_Plugin_Updater.php';
    }

    $subscription_data = get_user_meta( get_current_user_id(), '_plugins_available_in_subscriptions', true );
    $subscription_data = is_array( $subscription_data ) ? $subscription_data : [];
    $license_item      = $subscription_data['directorist-listing-importer'] ?? [];
    $license_key       = $license_item['license'] ?? '';
    if ( '' === $license_key ) {
        $license_key = $subscription_data['directorist-listing-import']['license'] ?? '';
    }

    new EDD_SL_Plugin_Updater( DLI_AUTHOR_URL, DLI_FILE, [
        'version' => DLI_VERSION,
        'license' => $license_key,
        'item_id' => DLI_ITEM_ID,
        'author'  => 'AazzTech',
        'url'     => home_url(),
        'beta'    => false,
    ] );
}

function directorist_listing_import_init() {
    load_plugin_textdomain(
        DLI_TEXT_DOMAIN,
        false,
        dirname( plugin_basename( DLI_FILE ) ) . '/languages'
    );

    if ( ! defined( 'ATBDP_VERSION' ) ) {
        add_action( 'admin_notices', function () {
            echo '<div class="notice notice-error"><p>';
            echo esc_html__( 'Listing Importer requires Directorist to be installed and activated.', 'directorist-listing-importer' );
            echo '</p></div>';
        } );
        return;
    }

    directorist_listing_import_migrate_legacy_options();
    \DLIG\Plugin::instance();
    Directorist_Listing_Import_Scheduler::init();
    Directorist_Listing_Import_Admin_Page::init();
}

function directorist_listing_import_migrate_legacy_options(): void {
    $option_pairs = [
        DLI_LEGACY_OPTION_SETTINGS => DLI_OPTION_SETTINGS,
        DLI_LEGACY_OPTION_FEEDS    => DLI_OPTION_FEEDS,
        DLI_LEGACY_OPTION_LOGS     => DLI_OPTION_LOGS,
    ];

    foreach ( $option_pairs as $legacy_option => $new_option ) {
        if ( false !== get_option( $new_option, false ) ) {
            continue;
        }

        $legacy_value = get_option( $legacy_option, false );
        if ( false !== $legacy_value ) {
            update_option( $new_option, $legacy_value );
        }
    }
}

// ── Activation ───────────────────────────────────────────────────────────────
register_activation_hook( DLI_FILE, 'directorist_listing_import_activate' );
function directorist_listing_import_activate() {
    directorist_listing_import_migrate_legacy_options();
    DLI_MCP_Store::upgrade();

    if ( class_exists( '\DLIG\Installer' ) ) {
        \DLIG\Installer::activate();
    }

    foreach ( Directorist_Listing_Import_Feed_Manager::get_feeds() as $feed ) { if ( ! empty( $feed['mcp_actor'] ) ) { DLI_MCP_Sync::reschedule( $feed['id'] ); } }
    if ( '' === DLI_MCP_Compatibility::reason() && DLI_MCP_Store::ready() ) { foreach ( DLI_MCP_Store::rows( 'job', 'admin' ) as $job ) { if ( in_array( $job['status'], [ 'queued', 'running', 'stop-requested' ], true ) && ! wp_next_scheduled( 'dli_mcp_worker', [ $job['job_id'] ] ) ) { wp_schedule_single_event( time() + 1, 'dli_mcp_worker', [ $job['job_id'] ] ); } } }

    // Seed default settings
    if ( ! get_option( DLI_OPTION_SETTINGS ) ) {
        update_option( DLI_OPTION_SETTINGS, [
            'default_status'   => 'pending',   // pending | publish
            'batch_size'       => 25,
            'default_interval' => 'daily',
        ] );
    }

    // Seed empty feeds list
    if ( ! get_option( DLI_OPTION_FEEDS ) ) {
        update_option( DLI_OPTION_FEEDS, [] );
    }

    // Seed empty log
    if ( ! get_option( DLI_OPTION_LOGS ) ) {
        update_option( DLI_OPTION_LOGS, [] );
    }

    // Schedule the cron event
    $legacy_timestamp = wp_next_scheduled( DLI_LEGACY_CRON_HOOK );
    if ( $legacy_timestamp ) {
        wp_unschedule_event( $legacy_timestamp, DLI_LEGACY_CRON_HOOK );
    }

    if ( ! wp_next_scheduled( DLI_CRON_HOOK ) ) {
        wp_schedule_event( time(), 'hourly', DLI_CRON_HOOK );
    }
}

// ── Deactivation ─────────────────────────────────────────────────────────────
register_deactivation_hook( DLI_FILE, 'directorist_listing_import_deactivate' );
function directorist_listing_import_deactivate() {
    wp_unschedule_hook( 'dli_mcp_sync_feed' );
    wp_unschedule_hook( 'dli_mcp_worker' );
    foreach ( [ DLI_CRON_HOOK, DLI_LEGACY_CRON_HOOK ] as $hook ) {
        $timestamp = wp_next_scheduled( $hook );
        if ( $timestamp ) {
            wp_unschedule_event( $timestamp, $hook );
        }
    }
}
