<?php

/**
 * The plugin bootstrap file
 *
 * @link              https://ancestorpress.com/
 * @since             0.1.0
 * @package           APOPST_Place_Studies
 *
 * @wordpress-plugin
 * Plugin Name:       AP One-Place Studies
 * Plugin URI:        https://ancestorpress.com/ap-one-place-studies-wordpress-plugin/
 * Description:       Publish, analyse and preserve your one-place study on your own WordPress site: a searchable occurrence index, place and household pages, CSV import and full export - your data in your own database.
 * Version:           1.2
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            AncestorPress
 * Author URI:        https://ancestorpress.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Copyright:         Copyright (c) 2026 Symposium Group Ltd
 * Text Domain:       ap-one-place-studies
 * Domain Path:       /languages
 */
// If this file is called directly, abort.
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Current plugin version.
 */
define( 'APOPST_VERSION', '1.2' );
/**
 * Plugin directory path and URL constants.
 */
define( 'APOPST_PATH', plugin_dir_path( __FILE__ ) );
define( 'APOPST_DIR', plugin_dir_path( __FILE__ ) );
define( 'APOPST_FILE', __FILE__ );
define( 'APOPST_URL', plugin_dir_url( __FILE__ ) );
// ── Sibling-plugin compatibility guard ────────────────────────────────────────
// This plugin's bundled AncestorPress library uses the AncestorPress\Core
// namespace throughout. AP Family Trees 1.2 does too, but earlier Family
// Trees versions bundle an older edition of the library and call its old
// global names - running both at once would put two incompatible library
// editions on one database. The check is LOAD-ORDER INDEPENDENT: if Family
// Trees has already loaded its version constant is used; otherwise the
// active-plugin lists (site AND network) are consulted and the version is
// read from the Family Trees plugin header directly, so an incompatible
// sibling is caught even when it loads after this plugin. The threshold
// '1.2-dev' admits every 1.2 form - the released '1.2' and 1.2 dev builds -
// and rejects 1.1 and below (PHP treats '1.2-dev' < '1.2' < '1.2.0').
$apopst_trees_version = null;
if ( defined( 'APFT_VERSION' ) ) {
    $apopst_trees_version = APFT_VERSION;
} else {
    $apopst_active_plugins = (array) get_option( 'active_plugins', array() );
    if ( is_multisite() ) {
        $apopst_active_plugins = array_merge( $apopst_active_plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
    }
    if ( in_array( 'ap-family-trees/ap-family-trees.php', $apopst_active_plugins, true ) ) {
        $apopst_trees_main = WP_PLUGIN_DIR . '/ap-family-trees/ap-family-trees.php';
        if ( is_readable( $apopst_trees_main ) ) {
            $apopst_trees_data = get_file_data( $apopst_trees_main, array(
                'Version' => 'Version',
            ) );
            $apopst_trees_version = ( !empty( $apopst_trees_data['Version'] ) ? $apopst_trees_data['Version'] : '0' );
        }
    }
    unset($apopst_active_plugins, $apopst_trees_main, $apopst_trees_data);
}
if ( null !== $apopst_trees_version && version_compare( $apopst_trees_version, '1.2-dev', '<' ) ) {
    unset($apopst_trees_version);
    add_action( 'admin_notices', function () {
        echo '<div class="notice notice-error"><p>';
        echo esc_html__( 'AP One-Place Studies needs AP Family Trees 1.2 or newer to run alongside it. Please update AP Family Trees, then reload this page - AP One-Place Studies will start automatically.', 'ap-one-place-studies' );
        echo '</p></div>';
    } );
    return;
}
unset($apopst_trees_version);
// ── AncestorPress Core Library ────────────────────────────────────────────────
// Embedded, versioned core bundled with this plugin (Freemius SDK pattern).
// Requiring the entry registers this bundle with the shared loader; the loader
// boots the newest registered version on plugins_loaded (priority 1). The core
// owns the shared ancp_ schema INCLUDING the occurrences table - this plugin
// never creates or renames core tables and never edits ancp-core/ in place
// (canonical source: ..\ancp-core, synced by its sync-core.ps1).
require_once APOPST_PATH . 'ancp-core/ancp-core.php';
// ── Freemius SDK integration ──────────────────────────────────────────────────
// Product 34970 (store 15032 - AncestorPress). This package is a complete
// one-place study tool: study setup, record entry, CSV import with saveable
// mapping templates, the occurrence index and all public pages, the surname
// and place indexes, household views, full CSV export and the
// archive/handover ZIP export. A paid edition with additional functionality
// is distributed separately from ancestorpress.com and installed in place of
// this one. Same integration pattern as ap-one-name-studies.
// The public key is not a secret - it ships in every Freemius-integrated
// plugin by design.
define( 'APOPST_FS_ID', '34970' );
define( 'APOPST_FS_PUBLIC_KEY', 'pk_68a00aaf3b889833305a769e3ea02' );
// Free-to-premium auto-deactivation.
if ( function_exists( 'apopst_fs' ) ) {
    apopst_fs()->set_basename( false, __FILE__ );
} else {
    if ( !function_exists( 'apopst_fs' ) ) {
        /**
         * The plugin's Freemius instance.
         *
         * @return Freemius
         */
        function apopst_fs() {
            global $apopst_fs;
            if ( !isset( $apopst_fs ) ) {
                // Activate multisite network integration.
                if ( !defined( 'WP_FS__PRODUCT_' . APOPST_FS_ID . '_MULTISITE' ) ) {
                    define( 'WP_FS__PRODUCT_' . APOPST_FS_ID . '_MULTISITE', true );
                }
                require_once APOPST_DIR . 'vendor/freemius/start.php';
                $apopst_fs = fs_dynamic_init( array(
                    'id'               => APOPST_FS_ID,
                    'slug'             => 'ap-one-place-studies',
                    'type'             => 'plugin',
                    'public_key'       => APOPST_FS_PUBLIC_KEY,
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'slug'    => 'apopst',
                        'support' => true,
                        'contact' => false,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $apopst_fs;
        }

        apopst_fs();
        // The SDK hardcodes the Support Forum link to WordPress.org and
        // never reads the plan's support fields, so route it here.
        apopst_fs()->add_filter( 'support_forum_url', function ( $url ) {
            // Paying customers get the support desk; everyone else gets
            // the WordPress.org forum URL this filter is handed by default.
            return ( apopst_fs()->is_paying() ? 'https://bwtlsupport.com/ancestorpress-one-place-studies/' : $url );
        } );
        do_action( 'apopst_fs_loaded' );
    }
    /**
     * Keep Freemius screens within the plugin page.
     *
     * @return string
     */
    function apopst_fs_settings_url() {
        return admin_url( 'admin.php?page=apopst' );
    }

    apopst_fs()->add_filter( 'connect_url', 'apopst_fs_settings_url' );
    apopst_fs()->add_filter( 'after_skip_url', 'apopst_fs_settings_url' );
    apopst_fs()->add_filter( 'after_connect_url', 'apopst_fs_settings_url' );
    apopst_fs()->add_filter( 'after_pending_connect_url', 'apopst_fs_settings_url' );
}
/**
 * Cleanup on uninstall via the Freemius hook (replaces uninstall.php - the
 * SDK owns the uninstall flow). Options always go; the plugin-owned apopst_
 * table goes only when the site owner opted in. Core (ancp_) tables are NEVER
 * touched here - core data is collectively owned by the suite (spec-00 s8).
 *
 * @return void
 */
function apopst_fs_uninstall_cleanup() {
    // The review prompt's first-seen record and this plugin's own stored answers.
    APOPST_Review_Prompt_Boot::uninstall();
    global $wpdb;
    $opted_in = get_option( 'apopst_delete_data_on_uninstall' );
    // Remove every option this plugin created, matched by prefix rather than
    // by an enumerated list: staged job records carry generated suffixes, and
    // a prefix sweep also clears anything an earlier build of the plugin left
    // behind. $wpdb->options is a fixed WordPress core table; the LIKE pattern
    // is built with esc_like() and bound as a parameter.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off uninstall sweep of this plugin's own options.
    $apopst_option_names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'apopst_' ) . '%' ) );
    foreach ( (array) $apopst_option_names as $apopst_option_name ) {
        delete_option( $apopst_option_name );
    }
    // Remove any role this plugin registered, matched by prefix so the list
    // never has to be restated here; a no-op where none exist.
    foreach ( array_keys( wp_roles()->roles ) as $apopst_role_key ) {
        if ( 0 === strpos( (string) $apopst_role_key, 'apopst_' ) ) {
            remove_role( $apopst_role_key );
        }
    }
    wp_clear_scheduled_hook( 'apopst_purge_stale' );
    // Staged uploads (imports, archive restores) are this plugin's own working
    // files and hold personal data - remove them whatever the opt-in says.
    $apopst_uploads = wp_upload_dir();
    $apopst_staging = $apopst_uploads['basedir'] . '/apopst-imports';
    if ( is_dir( $apopst_staging ) ) {
        $apopst_it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($apopst_staging, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ( $apopst_it as $apopst_f ) {
            if ( $apopst_f->isDir() ) {
                if ( array() === glob( $apopst_f->getPathname() . '/*' ) ) {
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removing the plugin's own staging tree at uninstall.
                    rmdir( $apopst_f->getPathname() );
                }
            } else {
                wp_delete_file( $apopst_f->getPathname() );
            }
        }
        if ( array() === glob( $apopst_staging . '/*' ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removing the plugin's own staging tree at uninstall.
            rmdir( $apopst_staging );
        }
    }
    if ( !$opted_in ) {
        return;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- opt-in uninstall of own table; identifier bound as %i.
    $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'apopst_studies' ) );
}

apopst_fs()->add_action( 'after_uninstall', 'apopst_fs_uninstall_cleanup' );
// ── Activation / deactivation hooks ──────────────────────────────────────────
/**
 * Activate: boot the core, create/upgrade tables.
 *
 * @return void
 */
function apopst_activate() {
    // Boot the core explicitly: the activation hook can fire without a fresh
    // plugins_loaded for the activating plugin, so we cannot rely on the
    // plugins_loaded boot here. Idempotent - a no-op if already booted.
    if ( class_exists( 'AncestorPress\\Core\\Loader' ) ) {
        \AncestorPress\Core\Loader::boot();
    }
    require_once APOPST_PATH . 'includes/class-apopst-activator.php';
    APOPST_Activator::activate();
}

register_activation_hook( __FILE__, 'apopst_activate' );
/**
 * Deactivate (non-destructive - see the deactivator).
 *
 * @return void
 */
function apopst_deactivate() {
    require_once APOPST_PATH . 'includes/class-apopst-deactivator.php';
    APOPST_Deactivator::deactivate();
}

register_deactivation_hook( __FILE__, 'apopst_deactivate' );
// ── Load and run the plugin ───────────────────────────────────────────────────
require_once APOPST_PATH . 'includes/class-apopst.php';
require_once APOPST_PATH . 'includes/class-apopst-activator.php';
// The AncestorPress Support Copilot (the shared BWD module, vendored in
// includes/support-copilot/), in both editions, required here at file scope so it
// takes part in the module's newest-wins negotiation at plugins_loaded.
require_once APOPST_PATH . 'includes/class-apopst-support-copilot-boot.php';
APOPST_Support_Copilot_Boot::register();
// WordPress.org review prompt (the shared BWD module, vendored in
// includes/review-prompt/), in both editions and identical in each, required here
// at file scope so it takes part in the module's newest-wins negotiation at
// plugins_loaded. It asks once the user has had a real success, and every answer
// is stored, so a dismissed ask never comes back.
require_once APOPST_PATH . 'includes/class-apopst-review-prompt-boot.php';
APOPST_Review_Prompt_Boot::register();
/**
 * Run database table creation/update check on every admin load.
 *
 * The activation hook only fires on first activation. When the plugin is
 * updated via FTP or dashboard upload without deactivation, the hook does
 * not re-fire. This function ensures the plugin-owned tables are created or
 * updated whenever the stored DB version does not match the current version.
 * (Same self-heal pattern as AP Family Trees and AP One-Name Studies.)
 *
 * @return void
 */
function apopst_check_db_version() {
    // Admin-only: front-end loads must not pay for a SHOW TABLES probe.
    if ( !is_admin() ) {
        return;
    }
    global $wpdb;
    $stored_version = get_option( 'apopst_db_version' );
    // Rebuild when the plugin version OR the plugin-table schema revision
    // changed (the rev moves between releases when a table gains a column).
    $needs_tables = APOPST_VERSION !== $stored_version || APOPST_DB::SCHEMA_REV !== (int) get_option( APOPST_DB::SCHEMA_REV_OPTION );
    if ( !$needs_tables ) {
        // Cheap existence probe to catch a previous upgrade that silently
        // failed. apopst_ tables are plugin-owned, fixed prefix - no core map.
        $studies_table = $wpdb->prefix . 'apopst_studies';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema existence check; caching would mask a missing table after a failed upgrade.
        if ( !$wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $studies_table ) ) ) {
            $needs_tables = true;
        }
    }
    if ( $needs_tables ) {
        APOPST_Activator::create_tables();
        update_option( 'apopst_db_version', APOPST_VERSION );
    }
}

add_action( 'plugins_loaded', 'apopst_check_db_version' );
/**
 * Boot the plugin orchestrator.
 *
 * @return void
 */
function apopst_run() {
    $plugin = new APOPST();
    $plugin->run();
}

apopst_run();