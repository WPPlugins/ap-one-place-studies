<?php
/**
 * AP One-Place Studies - Database Layer Base
 *
 * Central point for the PLUGIN-OWNED table names and their schema. This plugin
 * owns exactly ONE table: the study registry. Everything record-scale - the
 * occurrences, places, record sets, import maps, people, sources - is a CORE
 * entity (OPS spec v0.2 Sections 2.3 and 3) reached via the core data-access
 * API, deliberately NOT defined here and never will be.
 *
 * Table prefix: {wp_prefix}apopst_ (estate-unique, frozen once released).
 *
 * @package    APOPST_Place_Studies
 * @subpackage APOPST_Place_Studies/includes/db
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database base class for the apopst_ tables.
 *
 * @since 0.1.0
 */
class APOPST_DB {

	/**
	 * Plugin table name prefix (appended to the WordPress prefix).
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const PLUGIN_PREFIX = 'apopst_';

	/**
	 * Option key storing the installed DB version.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const DB_VERSION_OPTION = 'apopst_db_version';

	/**
	 * Plugin-table schema revision. Bump on ANY apopst_ table change so the
	 * plugins_loaded self-heal reruns dbDelta - independent of the plugin
	 * version (which changes only on releases).
	 *
	 * @since 0.1.0
	 * @var int
	 */
	const SCHEMA_REV = 1;

	/**
	 * Option key storing the installed schema revision.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const SCHEMA_REV_OPTION = 'apopst_db_rev';

	// ── Table name accessors ──────────────────────────────────────────────────

	/**
	 * Return the fully qualified studies table name.
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public static function studies() {
		global $wpdb;
		return $wpdb->prefix . self::PLUGIN_PREFIX . 'studies';
	}

	// ── Schema ────────────────────────────────────────────────────────────────

	/**
	 * Create/upgrade the plugin-owned tables via dbDelta.
	 *
	 * Follows the core conventions (spec-00 Section 3): gedcom tenancy key,
	 * string entity keys scoped by gedcom, standard created/updated columns.
	 * primary_place is stored as entered (the as-recorded discipline) with
	 * placeID pointing at the study's ROOT row in the core place authority
	 * (the top of the study place > street > property hierarchy).
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cc = $wpdb->get_charset_collate();

		$studies = self::studies();

		$sqls = array(
			// Study registry. A study designates the core dataset (gedcom) its
			// occurrences live in, exactly as an ONS study does. privacy_cutoff
			// is the living-person suppression window in years (default 100 on
			// birth; spec 4.3) - public output FAILS CLOSED on it.
			"CREATE TABLE {$studies} (
				id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				studyID varchar(50) NOT NULL DEFAULT '',
				gedcom varchar(191) NOT NULL DEFAULT '',
				study_name varchar(255) DEFAULT NULL,
				primary_place varchar(255) DEFAULT NULL,
				placeID varchar(50) DEFAULT NULL,
				slug varchar(191) DEFAULT NULL,
				scope_statement text DEFAULT NULL,
				timeframe varchar(100) DEFAULT NULL,
				description text DEFAULT NULL,
				contact_email varchar(191) DEFAULT NULL,
				is_public tinyint(1) NOT NULL DEFAULT 0,
				privacy_cutoff smallint(5) UNSIGNED NOT NULL DEFAULT 100,
				profile_post_id bigint(20) UNSIGNED DEFAULT NULL,
				created_by_user_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,
				created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
				updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
				PRIMARY KEY (id),
				KEY gedcom (gedcom),
				KEY study_ref (gedcom, studyID),
				KEY slug (slug)
			) $cc;",
		);

		foreach ( $sqls as $sql ) {
			dbDelta( $sql );
		}

		update_option( self::SCHEMA_REV_OPTION, self::SCHEMA_REV );
	}

	// ── Utility methods ───────────────────────────────────────────────────────

	/**
	 * Return the current UTC datetime string for created_at / updated_at.
	 *
	 * @since  0.1.0
	 * @return string MySQL DATETIME string.
	 */
	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}
}
