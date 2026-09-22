<?php
/**
 * AP One-Place Studies - Page helpers
 *
 * Helpers shared by the admin and public layers: the study profile CPT name,
 * generated-page bookkeeping and the living-person suppression gate. The
 * suppression gate is THE privacy chokepoint - every public rendering path
 * must pass rows through it, and it fails closed (no study, no cutoff, no
 * output).
 *
 * @package    APOPST_Place_Studies
 * @subpackage APOPST_Place_Studies/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page + privacy helpers.
 *
 * @since 0.1.0
 */
class APOPST_Pages {

	/**
	 * The study profile custom post type name.
	 *
	 * CPTs are used ONLY for published page-like things (spec 2.3); the study
	 * profile is one. Record data never touches postmeta.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const CPT_STUDY = 'apopst_study';

	/**
	 * The site's study, or null before first-run setup.
	 *
	 * @since  0.1.0
	 * @return object|null
	 */
	public static function current_study() {
		return APOPST_Studies_Table::get_primary();
	}

	/**
	 * The living-person suppression cutoff for a study, in years.
	 *
	 * @since  0.1.0
	 * @param  object|null $study Study row (or null to fail closed).
	 * @return int Years; 0 means "no study - suppress everything".
	 */
	public static function privacy_cutoff( $study ) {
		if ( ! $study ) {
			return 0;
		}
		$years = isset( $study->privacy_cutoff ) ? (int) $study->privacy_cutoff : 100;
		return max( 1, $years );
	}

	/**
	 * The ONE definition of the publicly visible occurrence population, as
	 * query args for every core read a public page makes - listings, totals,
	 * pagination, the surname index, the household inventory, record-type
	 * counts. It is the same rule is_suppressed() applies per row (private
	 * rows out; a linked person must exist and not be living; dated rows at
	 * or before the boundary year; undated rows only when linked), pushed
	 * into the query so an aggregate cannot disagree with the rows it
	 * summarises. A row-level gate alone let a living person's name reach the
	 * household inventory as its head (audit finding, 2026-09-10).
	 *
	 * @since  1.0
	 * @param  object|null $study Study row.
	 * @param  array       $args  Additional filters.
	 * @return array
	 */
	public static function public_query_args( $study, $args = array() ) {
		$boundary = $study ? (int) gmdate( 'Y' ) - self::privacy_cutoff( $study ) : 0;
		if ( isset( $args['year_to'] ) && (int) $args['year_to'] > 0 ) {
			$args['year_to'] = min( (int) $args['year_to'], $boundary );
		}
		$args['public_before_year'] = $boundary;
		unset( $args['include_private'] );
		return $args;
	}

	/**
	 * Whether an occurrence row must be suppressed from public output.
	 *
	 * Fails CLOSED (spec 4.3): private rows are always suppressed; rows whose
	 * event date falls inside the cutoff window are suppressed; rows linked to
	 * a core person flagged living are suppressed. An undated row is only
	 * shown when its record set is wholly outside the window is unknowable -
	 * so undated PUBLIC visibility is decided by the strictest available
	 * signal: no date + no person link = suppressed.
	 *
	 * @since  0.1.0
	 * @param  object      $row   Occurrence row (core shape).
	 * @param  object|null $study Study row.
	 * @return bool True to suppress.
	 */
	public static function is_suppressed( $row, $study ) {
		$cutoff_years = self::privacy_cutoff( $study );
		if ( $cutoff_years <= 0 ) {
			return true;
		}
		if ( ! empty( $row->private ) ) {
			return true;
		}

		// A row linked to a person carries that person's living status as an
		// INDEPENDENT veto, checked before any date: a living person's old
		// dated record (a 1925 baptism against a 100-year cutoff) must still
		// be suppressed. An unresolvable link fails closed.
		if ( ! empty( $row->personID ) && ! empty( $row->gedcom ) ) {
			$living = self::person_living( $row->gedcom, $row->personID );
			if ( true === $living ) {
				return true;
			}
			if ( null === $living ) {
				return true;
			}
		}

		$boundary = (int) gmdate( 'Y' ) - $cutoff_years;

		// Dated row: suppress when the event is inside the window.
		$year = 0;
		if ( ! empty( $row->eventdatetr ) && '0000-00-00' !== $row->eventdatetr ) {
			$year = (int) substr( $row->eventdatetr, 0, 4 );
		} elseif ( ! empty( $row->recorddatetr ) && '0000-00-00' !== $row->recorddatetr ) {
			$year = (int) substr( $row->recorddatetr, 0, 4 );
		}
		if ( $year > 0 ) {
			return ( $year > $boundary );
		}

		// Undated row linked to a person whose living flag is known false:
		// the flag is the only signal there is, so show.
		if ( ! empty( $row->personID ) && ! empty( $row->gedcom ) ) {
			return false;
		}

		// Undated, unlinked: fail closed.
		return true;
	}

	/**
	 * The core living flag for a linked person - true/false when it can be
	 * read, null when it cannot (missing person, no core people API).
	 * Memoised per request: listings call is_suppressed() once per row.
	 *
	 * @since  1.0
	 * @param  string $gedcom   Dataset.
	 * @param  string $personID Person key.
	 * @return bool|null
	 */
	private static function person_living( $gedcom, $personID ) {
		static $cache = array();
		$key          = $gedcom . '|' . $personID;
		if ( array_key_exists( $key, $cache ) ) {
			return $cache[ $key ];
		}
		$result = null;
		if ( class_exists( 'AncestorPress\Core\People_Table' ) ) {
			$person = \AncestorPress\Core\People_Table::get_by_ref( $gedcom, $personID );
			if ( $person && isset( $person->living ) ) {
				$result = ! empty( $person->living );
			}
		}
		$cache[ $key ] = $result;
		return $result;
	}

	/**
	 * Filter a list of occurrence rows down to publicly showable ones.
	 *
	 * @since  0.1.0
	 * @param  array       $rows  Occurrence rows.
	 * @param  object|null $study Study row.
	 * @return array
	 */
	public static function filter_public( $rows, $study ) {
		$out = array();
		foreach ( (array) $rows as $row ) {
			if ( ! self::is_suppressed( $row, $study ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}
}
