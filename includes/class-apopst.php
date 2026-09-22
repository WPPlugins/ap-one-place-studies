<?php

/**
 * AP One-Place Studies - Core Plugin Class
 *
 * Orchestrates all hooks. This plugin is a THIN publishing/analysis layer over
 * the shared ANCP Core (OPS spec v0.2): it owns only the study registry
 * (apopst_studies) plus the publishing surface. All record-scale data -
 * occurrences, places, record sets, import maps - lives in CORE tables and is
 * reached through the core API - never through plugin-owned
 * SQL.
 *
 * @package    APOPST_Place_Studies
 * @subpackage APOPST_Place_Studies/includes
 * @since      0.1.0
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Core plugin class.
 *
 * @since 0.1.0
 */
class APOPST {
    /**
     * Hook loader.
     *
     * @var APOPST_Loader
     */
    protected $loader;

    /**
     * Plugin slug.
     *
     * @var string
     */
    protected $plugin_name;

    /**
     * Plugin version.
     *
     * @var string
     */
    protected $version;

    /**
     * Constructor.
     *
     * @since 0.1.0
     */
    public function __construct() {
        $this->plugin_name = 'ap-one-place-studies';
        $this->version = ( defined( 'APOPST_VERSION' ) ? APOPST_VERSION : '0.1.0' );
        $this->load_dependencies();
        $this->define_admin_hooks();
        $this->define_public_hooks();
    }

    /**
     * Load all required files.
     *
     * The core data-access layer (Tables, Occurrences_Table, core table
     * classes) is loaded by the ANCP Core Library on boot (plugins_loaded
     * priority 1), so it is available to every hook callback. Only the
     * plugin-owned apopst_ layer is loaded here.
     *
     * Optional extension modules, when present in this build, are required
     * by the guarded block below.
     *
     * @since  0.1.0
     * @return void
     */
    private function load_dependencies() {
        require_once APOPST_DIR . 'includes/class-apopst-loader.php';
        require_once APOPST_DIR . 'includes/class-apopst-pages.php';
        require_once APOPST_DIR . 'includes/db/class-apopst-db.php';
        require_once APOPST_DIR . 'includes/db/class-apopst-studies-table.php';
        require_once APOPST_DIR . 'admin/class-apopst-admin.php';
        require_once APOPST_DIR . 'admin/class-apopst-admin-occurrences.php';
        require_once APOPST_DIR . 'admin/class-apopst-admin-import.php';
        require_once APOPST_DIR . 'admin/class-apopst-admin-places.php';
        require_once APOPST_DIR . 'admin/class-apopst-admin-surnames.php';
        require_once APOPST_DIR . 'admin/class-apopst-admin-export.php';
        require_once APOPST_DIR . 'public/class-apopst-public.php';
        $this->loader = new APOPST_Loader();
    }

    /**
     * Register all public-facing hooks.
     *
     * @since  0.1.0
     * @return void
     */
    private function define_public_hooks() {
        $plugin_public = new APOPST_Public();
        $this->loader->add_action( 'init', $plugin_public, 'register_shortcodes' );
        $this->loader->add_action( 'wp_enqueue_scripts', $plugin_public, 'enqueue_styles' );
        $this->loader->add_action( 'admin_post_apopst_contact', $plugin_public, 'handle_contact' );
        $this->loader->add_action( 'admin_post_nopriv_apopst_contact', $plugin_public, 'handle_contact' );
    }

    /**
     * Register all admin-facing hooks.
     *
     * @since  0.1.0
     * @return void
     */
    private function define_admin_hooks() {
        $plugin_admin = new APOPST_Admin($this->plugin_name, $this->version);
        $this->loader->add_action( 'init', $plugin_admin, 'register_cpt' );
        $this->loader->add_action( 'admin_menu', $plugin_admin, 'register_menu' );
        $this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_styles' );
        // Form handlers (admin-post endpoints; each checks capability + nonce).
        $this->loader->add_action( 'admin_post_apopst_save_study', $plugin_admin, 'handle_save_study' );
        $this->loader->add_action( 'apopst_purge_stale', $plugin_admin, 'purge_stale' );
        $this->loader->add_action( 'admin_post_apopst_delete_study', $plugin_admin, 'handle_delete_study' );
        $this->loader->add_action( 'admin_post_apopst_save_options', $plugin_admin, 'handle_save_options' );
        $this->loader->add_action( 'admin_post_apopst_save_occurrence', $plugin_admin, 'handle_save_occurrence' );
        $this->loader->add_action( 'admin_post_apopst_delete_occurrence', $plugin_admin, 'handle_delete_occurrence' );
        $this->loader->add_action( 'admin_post_apopst_import_upload', $plugin_admin, 'handle_import_upload' );
        $this->loader->add_action( 'admin_post_apopst_import_start', $plugin_admin, 'handle_import_start' );
        $this->loader->add_action( 'admin_post_apopst_import_cancel', $plugin_admin, 'handle_import_cancel' );
        $this->loader->add_action( 'admin_post_apopst_undo_import', $plugin_admin, 'handle_undo_import' );
        $this->loader->add_action( 'wp_ajax_apopst_import_chunk', $plugin_admin, 'ajax_import_chunk' );
        $this->loader->add_action( 'admin_post_apopst_save_place', $plugin_admin, 'handle_save_place' );
        $this->loader->add_action( 'admin_post_apopst_assign_places', $plugin_admin, 'handle_assign_places' );
        $this->loader->add_action( 'admin_post_apopst_group_spellings', $plugin_admin, 'handle_group_spellings' );
        $this->loader->add_action( 'admin_post_apopst_create_pages', $plugin_admin, 'handle_create_pages' );
        $this->loader->add_action( 'admin_post_apopst_export_occurrences', $plugin_admin, 'handle_export' );
        $this->loader->add_action( 'admin_post_apopst_export_places', $plugin_admin, 'handle_export' );
        $this->loader->add_action( 'admin_post_apopst_export_archive', $plugin_admin, 'handle_export' );
        // Basic GEDCOM export is a free core service (the study's own
        // reconstructed people, at full fidelity); registered unconditionally.
        $this->loader->add_action( 'admin_post_apopst_export_gedcom', $plugin_admin, 'handle_export_gedcom' );
    }

    /**
     * Run the loader to register all hooks with WordPress.
     *
     * @since  0.1.0
     * @return void
     */
    public function run() {
        $this->loader->run();
    }

}
