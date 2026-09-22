<?php
/**
 * AP One-Place Studies - Studies table data access.
 *
 * The study registry: the studied place and its public profile settings. Each
 * study designates a core dataset (gedcom = 'ops-<slug>') that its
 * occurrences, places and record sets live in; those entities are core rows
 * reached via the core data-access API, never via this class.
 *
 * @package    APOPST_Place_Studies
 * @subpackage APOPST_Place_Studies/includes/db
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Studies table CRUD.
 *
 * @since 0.1.0
 */
class APOPST_Studies_Table {

	/**
	 * Fully-qualified table name.
	 *
	 * @return string
	 */
	public static function table() {
		return APOPST_DB::studies();
	}

	/**
	 * Fetch one study by row id.
	 *
	 * @param  int $id Row id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier bound as %i.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), absint( $id ) ) );
	}

	/**
	 * Fetch one study by its string key.
	 *
	 * @param  string $studyID Study string key.
	 * @return object|null
	 */
	public static function get_by_ref( $studyID ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier bound as %i.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE studyID = %s LIMIT 1', self::table(), $studyID ) );
	}

	/**
	 * Fetch one study by its public slug.
	 *
	 * @param  string $slug Public URL slug.
	 * @return object|null
	 */
	public static function get_by_slug( $slug ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier bound as %i.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE slug = %s LIMIT 1', self::table(), $slug ) );
	}

	/**
	 * The site's study - the earliest registry row, or null before first-run
	 * setup has created it. Reading the earliest row keeps behaviour
	 * deterministic on any historic install whose registry ever held more
	 * than one row.
	 *
	 * @return object|null
	 */
	public static function get_primary() {
		global $wpdb;
		// ORDER BY is a fixed literal in the query text; only the identifier is bound.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier bound as %i.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC LIMIT 1', self::table() ) );
	}

	/**
	 * Count registry rows.
	 *
	 * @return int
	 */
	public static function count() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier bound as %i.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) );
	}

	/**
	 * Create the site's study registry row (first-run setup, or an archive
	 * restore supplying its own preserved studyID). The reference defaults
	 * to the fixed 'S1'.
	 *
	 * @param  array $data Field => value pairs (incl. gedcom, study_name).
	 * @return int|false   New row id, or false.
	 */
	public static function create_primary( $data ) {
		global $wpdb;

		if ( empty( $data['gedcom'] ) || empty( $data['study_name'] ) ) {
			return false;
		}
		if ( empty( $data['studyID'] ) ) {
			$data['studyID'] = 'S1';
		}

		$now  = APOPST_DB::now();
		$data = array_merge(
			array(
				'created_by_user_id' => get_current_user_id(),
				'created_at'         => $now,
				'updated_at'         => $now,
			),
			$data
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$result = $wpdb->insert( self::table(), $data );
		return $result ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Update a study.
	 *
	 * @param  int   $id   Row id.
	 * @param  array $data Field => value pairs.
	 * @return int|false
	 */
	public static function update( $id, $data ) {
		global $wpdb;
		$data['updated_at'] = APOPST_DB::now();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->update( self::table(), $data, array( 'id' => absint( $id ) ) );
	}

	/**
	 * Delete a study registry row.
	 *
	 * Deletes the REGISTRY ROW ONLY - never core occurrences, places or record
	 * sets (core data is collectively owned by the suite, spec-00 Section 8).
	 * Callers wanting core data gone must do so explicitly through the core
	 * API with their own confirmation flow.
	 *
	 * @param  int $id Row id.
	 * @return int|false
	 */
	public static function delete( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->delete( self::table(), array( 'id' => absint( $id ) ) );
	}
}
