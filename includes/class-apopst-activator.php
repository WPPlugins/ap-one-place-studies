<?php
/**
 * AP One-Place Studies - Activator
 *
 * Creates the plugin-owned table (apopst_studies). Core tables - INCLUDING the
 * shared occurrences, places, record_sets and import_maps tables - are owned
 * by the ANCP Core Library (Schema); this activator delegates their
 * creation to the core and never defines core schema itself. Safe to call on
 * both fresh installs and upgrades.
 *
 * @package    APOPST_Place_Studies
 * @subpackage APOPST_Place_Studies/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activation routines.
 *
 * @since 0.1.0
 */
class APOPST_Activator {

	/**
	 * Create/upgrade tables and stamp versions.
	 *
	 * @return void
	 */
	public static function activate() {
		self::create_tables();
		update_option( 'apopst_db_version', APOPST_VERSION );
		update_option( 'apopst_version', APOPST_VERSION );
		if ( ! get_option( 'apopst_activation_time' ) ) {
			update_option( 'apopst_activation_time', time() );
		}
		// Daily sweep of abandoned import/restore staging files and job records.
		if ( ! wp_next_scheduled( 'apopst_purge_stale' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'apopst_purge_stale' );
		}
	}

	/**
	 * Create/upgrade all tables the plugin needs.
	 *
	 * Core tables (trees, places, occurrences, record sets, ...) are created
	 * by the ANCP Core Library. The plugin-owned table (studies) is created
	 * here. Both use dbDelta and are safe to re-run on upgrades. Called from
	 * the plugins_loaded self-heal check as well as activation, so the core
	 * boot is guarded rather than assumed. (Same pattern as AP Family Trees
	 * and AP One-Name Studies.)
	 *
	 * @return void
	 */
	public static function create_tables() {
		// Ensure the core is booted, then let it own the core-table schema.
		if ( class_exists( 'AncestorPress\Core\Loader' ) && ! \AncestorPress\Core\Loader::is_booted() ) {
			\AncestorPress\Core\Loader::boot();
		}
		// Run the apft_ -> ancp_ prefix migration first (guarded, idempotent,
		// abort-safe) so the schema install targets the correct names. On a
		// Place-Studies-first install this is a no-op that stamps the ancp_
		// prefix.
		if ( class_exists( 'AncestorPress\Core\Migrator' ) ) {
			\AncestorPress\Core\Migrator::maybe_migrate();
		}
		if ( class_exists( 'AncestorPress\Core\Schema' ) ) {
			\AncestorPress\Core\Schema::install();
		}

		// Plugin-owned table (not part of the shared core).
		if ( ! class_exists( 'APOPST_DB' ) ) {
			require_once APOPST_PATH . 'includes/db/class-apopst-db.php';
		}
		APOPST_DB::create_tables();
	}
}
