<?php
/**
 * AP One-Place Studies - clean, complete export.
 *
 * The anti-lock-in promise made loudly on the tin (OPS spec 4.5, free
 * deliberately): everything the study holds comes back out, complete, in
 * ordinary formats. Occurrences export as CSV - the full set and per record
 * type - with EVERY field including the verbatim originals and the
 * standardised values; the place hierarchy exports as CSV; the archive ZIP
 * is the preservation/handover bundle. If the study's dataset holds
 * reconstructed people, they export as GEDCOM via the core engine (basic
 * GEDCOM export is a free core service, estate decision 2026-07-14).
 *
 * Exports stream row-by-row so a 100k-occurrence study downloads without
 * memory or time trouble.
 *
 * @package    APOPST_Place_Studies
 * @subpackage APOPST_Place_Studies/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Export screen + download handlers.
 *
 * @since 0.1.0
 */
class APOPST_Admin_Export {

	/**
	 * Rows fetched per page while streaming.
	 */
	const PAGE = 500;

	/**
	 * Every occurrence column, in export order (core 0.12.0 schema - includes
	 * the record set, name_group, date precision/confidence, the structured
	 * as-recorded census fields and the extra JSON).
	 *
	 * @return string[]
	 */
	private static function occurrence_columns() {
		return array(
			'occurrenceID',
			'recordsetID',
			'name_recorded',
			'name_std',
			'surname_recorded',
			'forenames',
			'name_group',
			'eventdate',
			'eventdatetr',
			'eventdate_precision',
			'eventdate_confidence',
			'recorddate',
			'recorddatetr',
			'recorddate_precision',
			'place_recorded',
			'placeID',
			'place_confidence',
			'sourceID',
			'citetext',
			'recordtype',
			'personID',
			'familyID',
			'eventID',
			'role',
			'household_ref',
			'age_recorded',
			'occupation_recorded',
			'relation_recorded',
			'condition_recorded',
			'birthplace_recorded',
			'quay',
			'private',
			'extra',
			'note',
			'created_at',
			'updated_at',
		);
	}

	/**
	 * The place columns exported to places.csv.
	 *
	 * @return string[]
	 */
	private static function place_columns() {
		return array( 'id', 'place', 'place_type', 'parent_id', 'chapman', 'country', 'latitude', 'longitude', 'boundary_notes', 'external_map_url', 'notes' );
	}

	/**
	 * THE archive format 1.0: every CSV member and every column it carries,
	 * in order. The exporter writes exactly this and a restore requires
	 * exactly this - one definition, so the two can never drift apart and a
	 * damaged archive missing any column is refused rather than restored
	 * with that field silently lost.
	 *
	 * @since  1.0
	 * @return array<string, string[]> Member => columns.
	 */
	public static function archive_schema() {
		return array(
			'occurrences.csv' => self::occurrence_columns(),
			'places.csv'      => self::place_columns(),
			'record-sets.csv' => array( 'recordsetID', 'name', 'recordtype', 'coverage', 'import_date', 'row_count' ),
			'judgements.csv'  => array( 'candidateID', 'decision', 'canned_reason', 'reason_text', 'created_at' ),
		);
	}

	/**
	 * The study profile as study.json and manifest.json carry it under
	 * "study", format 1.0 - the ONE definition the writer and the restore's
	 * completeness check both derive from.
	 *
	 * @since  1.0
	 * @param  object|null $study Study row (null yields the empty profile).
	 * @return array<string, mixed>
	 */
	public static function study_profile( $study ) {
		$s = function ( $field ) use ( $study ) {
			return ( $study && isset( $study->{$field} ) ) ? (string) $study->{$field} : '';
		};
		return array(
			'study_name'      => $s( 'study_name' ),
			'study_type'      => 'one-place',
			'primary_place'   => $s( 'primary_place' ),
			'slug'            => $s( 'slug' ),
			'scope_statement' => $s( 'scope_statement' ),
			'timeframe'       => $s( 'timeframe' ),
			'description'     => $s( 'description' ),
			'privacy_cutoff'  => ( $study && isset( $study->privacy_cutoff ) ) ? (int) $study->privacy_cutoff : 100,
			'contact_email'   => $s( 'contact_email' ),
		);
	}

	/**
	 * The study profile field names, format 1.0 - derived from
	 * study_profile(), so they cannot drift from what is written.
	 *
	 * @since  1.0
	 * @return string[]
	 */
	public static function study_fields() {
		return array_keys( self::study_profile( null ) );
	}

	/**
	 * Render the Export screen.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	public static function render_page( $study ) {
		$occ_total = \AncestorPress\Core\Occurrences_Table::count_by_tree( $study->gedcom, array( 'include_private' => true ) );
		$people    = class_exists( 'AncestorPress\Core\People_Table' ) ? \AncestorPress\Core\People_Table::count_by_tree( $study->gedcom ) : 0;

		echo '<h2>' . esc_html__( 'Export', 'ap-one-place-studies' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Your study, complete, out of the database and into ordinary files - every field, including the as-recorded originals and the standardised values, private entries included. A study should outlive its author; keep copies.', 'ap-one-place-studies' ) . '</p>';

		echo '<table class="widefat striped apopst-table" style="max-width:800px"><tbody>';

		$occ_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=apopst_export_occurrences&study_id=' . (int) $study->id ),
			'apopst_export_occurrences_' . (int) $study->id
		);
		echo '<tr><td><strong>' . esc_html__( 'All records (CSV)', 'ap-one-place-studies' ) . '</strong><br>';
		echo '<span class="description">' . esc_html( sprintf( /* translators: %s: count */ __( '%s rows - every field of every record.', 'ap-one-place-studies' ), number_format_i18n( $occ_total ) ) ) . '</span></td>';
		echo '<td style="vertical-align:middle"><a href="' . esc_url( $occ_url ) . '" class="button button-primary">' . esc_html__( 'Download', 'ap-one-place-studies' ) . '</a></td></tr>';

		// One CSV per record type (spec 4.5).
		foreach ( \AncestorPress\Core\Occurrences_Table::record_types( $study->gedcom ) as $type ) {
			$count = \AncestorPress\Core\Occurrences_Table::count_by_tree(
				$study->gedcom,
				array(
					'recordtype'      => $type,
					'include_private' => true,
				)
			);
			$url   = wp_nonce_url(
				admin_url( 'admin-post.php?action=apopst_export_occurrences&study_id=' . (int) $study->id . '&recordtype=' . rawurlencode( $type ) ),
				'apopst_export_occurrences_' . (int) $study->id
			);
			echo '<tr><td><strong>' . esc_html( sprintf( /* translators: %s: record type */ __( '%s records (CSV)', 'ap-one-place-studies' ), ucfirst( $type ) ) ) . '</strong><br>';
			echo '<span class="description">' . esc_html( sprintf( /* translators: %s: count */ __( '%s rows.', 'ap-one-place-studies' ), number_format_i18n( $count ) ) ) . '</span></td>';
			echo '<td style="vertical-align:middle"><a href="' . esc_url( $url ) . '" class="button">' . esc_html__( 'Download', 'ap-one-place-studies' ) . '</a></td></tr>';
		}

		$places_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=apopst_export_places&study_id=' . (int) $study->id ),
			'apopst_export_places_' . (int) $study->id
		);
		echo '<tr><td><strong>' . esc_html__( 'Place hierarchy (CSV)', 'ap-one-place-studies' ) . '</strong><br>';
		echo '<span class="description">' . esc_html__( 'Every place in the study with its type and parent - the gazetteer as data.', 'ap-one-place-studies' ) . '</span></td>';
		echo '<td style="vertical-align:middle"><a href="' . esc_url( $places_url ) . '" class="button">' . esc_html__( 'Download', 'ap-one-place-studies' ) . '</a></td></tr>';

		if ( $people > 0 ) {
			// Basic GEDCOM export - the study's own reconstructed people at
			// full fidelity - is a free core service.
			$ged_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=apopst_export_gedcom&study_id=' . (int) $study->id ),
				'apopst_export_gedcom_' . (int) $study->id
			);
			echo '<tr><td><strong>' . esc_html__( 'Reconstructed people (GEDCOM)', 'ap-one-place-studies' ) . '</strong><br>';
			echo '<span class="description">' . esc_html( sprintf( /* translators: %s: count */ __( '%s people in this study\'s dataset, as a standard GEDCOM file - opens in any genealogy program.', 'ap-one-place-studies' ), number_format_i18n( $people ) ) ) . '</span></td>';
			echo '<td style="vertical-align:middle"><a href="' . esc_url( $ged_url ) . '" class="button">' . esc_html__( 'Download', 'ap-one-place-studies' ) . '</a></td></tr>';
		}

		// Archive/handover export (free - preservation is the trust position).
		if ( class_exists( 'ZipArchive' ) ) {
			$arc_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=apopst_export_archive&study_id=' . (int) $study->id ),
				'apopst_export_archive_' . (int) $study->id
			);
			echo '<tr><td><strong>' . esc_html__( 'Study archive (ZIP)', 'ap-one-place-studies' ) . '</strong><br>';
			echo '<span class="description">' . esc_html__( 'The whole study in one preservation bundle: documented JSON of every record, a CSV per record type, the place hierarchy, a media manifest and a plain-English README describing the contents. Built for handover and deposit - your study outlives you and your platform.', 'ap-one-place-studies' ) . '</span></td>';
			echo '<td style="vertical-align:middle"><a href="' . esc_url( $arc_url ) . '" class="button">' . esc_html__( 'Download', 'ap-one-place-studies' ) . '</a></td></tr>';
		}

		/**
		 * Fires inside the Export screen's downloads table, after the free
		 * rows. An extension point: anything hooked here may add its own rows.
		 * Nothing is registered by default.
		 *
		 * @since 0.2.0
		 * @param object $study Study row.
		 */
		do_action( 'apopst_export_rows', $study );

		echo '</tbody></table>';
	}

	/**
	 * Build and stream the archive/handover ZIP.
	 *
	 * Contents (OPS spec 4.5): (a) schema-version-stamped JSON of the full
	 * structured study, (b) flat CSVs per record type plus the full set and
	 * the place hierarchy, (c) a media manifest, (d) the judgement log
	 * (header-only until the research features exist - kept so the format is
	 * stable), (e) a human-readable README. Built in a temp file so a large
	 * study never has to fit in memory as one string.
	 *
	 * @param  object $study Study row.
	 * @return void Exits (or dies with a message on failure).
	 */
	public static function stream_archive( $study ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_die( esc_html__( 'The PHP zip extension is not available on this server, so the archive cannot be built. The individual CSV downloads above contain the same data.', 'ap-one-place-studies' ) );
		}

		$tmp = wp_tempnam( 'apopst-archive' );
		$zip = new ZipArchive();
		if ( ! $tmp || true !== $zip->open( $tmp, ZipArchive::OVERWRITE ) ) {
			wp_die( esc_html__( 'Could not create a temporary file for the archive.', 'ap-one-place-studies' ) );
		}

		$columns = self::occurrence_columns();
		$sets    = \AncestorPress\Core\Record_Sets_Table::get_by_tree( $study->gedcom );
		$places  = \AncestorPress\Core\Places_Table::get_by_tree( $study->gedcom );

		// (a) The documented JSON, streamed occurrence page by page.
		$json_path = $tmp . '.json';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- building a temp archive member.
		$jf   = fopen( $json_path, 'w' );
		$head = array(
			'format'          => 'ancestorpress-study-archive',
			'format_version'  => '1.0',
			'generated'       => gmdate( 'c' ),
			'plugin'          => 'ap-one-place-studies',
			'plugin_version'  => APOPST_VERSION,
			'core_db_version' => class_exists( 'AncestorPress\Core\Schema' ) ? \AncestorPress\Core\Schema::DB_VERSION : '',
			'study'           => self::study_profile( $study ),
			'places'          => array_map(
				function ( $p ) {
					return array(
						'id'               => (int) $p->id,
						'place'            => (string) $p->place,
						'place_type'       => (string) $p->place_type,
						'parent_id'        => null === $p->parent_id ? null : (int) $p->parent_id,
						'boundary_notes'   => (string) $p->boundary_notes,
						'external_map_url' => (string) $p->external_map_url,
						'notes'            => (string) $p->notes,
					);
				},
				$places
			),
			'record_sets'     => array_map(
				function ( $s ) {
					return array(
						'recordsetID' => $s->recordsetID,
						'name'        => (string) $s->name,
						'recordtype'  => (string) $s->recordtype,
						'coverage'    => (string) $s->coverage,
						'import_date' => (string) $s->import_date,
						'row_count'   => (int) $s->row_count,
					);
				},
				$sets
			),
		);
		$head = (string) wp_json_encode( $head, JSON_PRETTY_PRINT );
		// manifest.json: the declaration and profile WITHOUT the occurrence
		// array, so a restore can validate a large archive without decoding
		// the whole of study.json (which keeps every record for the reader).
		$zip->addFromString( 'manifest.json', $head );
		// Splice the streaming occurrences array in before the closing brace.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- streaming a large archive member to a temp file; WP_Filesystem has no append/stream API.
		fwrite( $jf, substr( $head, 0, -2 ) . ",\n  \"occurrences\": [\n" );

		$offset = 0;
		$first  = true;
		do {
			$rows = \AncestorPress\Core\Occurrences_Table::get_by_tree(
				$study->gedcom,
				array(
					'include_private' => true,
					'orderby'         => 'id',
					'limit'           => self::PAGE,
					'offset'          => $offset,
				)
			);
			foreach ( $rows as $r ) {
				$obj = array();
				foreach ( $columns as $col ) {
					$obj[ $col ] = isset( $r->{$col} ) ? $r->{$col} : null;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- streaming a large archive member to a temp file.
				fwrite( $jf, ( $first ? '' : ",\n" ) . '    ' . wp_json_encode( $obj ) );
				$first = false;
			}
			$offset    += self::PAGE;
			$batch_size = count( $rows );
		} while ( self::PAGE === $batch_size );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- closing the streamed archive member.
		fwrite( $jf, "\n  ]\n}\n" );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $jf );
		$zip->addFile( $json_path, 'study.json' );

		// (b) Flat CSVs: the full set, then one per record type.
		$tmp_csvs   = array();
		$tmp_csvs[] = self::add_occurrences_csv( $zip, $study, $tmp, '', 'occurrences.csv' );
		foreach ( \AncestorPress\Core\Occurrences_Table::record_types( $study->gedcom ) as $type ) {
			$slug       = sanitize_key( str_replace( ' ', '-', $type ) );
			$tmp_csvs[] = self::add_occurrences_csv( $zip, $study, $tmp . '.' . $slug, $type, 'occurrences-' . $slug . '.csv' );
		}

		$places_csv = implode( ',', self::place_columns() ) . "\n";
		foreach ( $places as $p ) {
			$line = array();
			foreach ( self::place_columns() as $col ) {
				$line[] = isset( $p->{$col} ) ? (string) $p->{$col} : '';
			}
			$places_csv .= self::csv_line( $line );
		}
		$zip->addFromString( 'places.csv', $places_csv );

		$schema   = self::archive_schema();
		$sets_csv = implode( ',', $schema['record-sets.csv'] ) . "\n";
		foreach ( $sets as $s ) {
			$sets_csv .= self::csv_line( array( $s->recordsetID, (string) $s->name, (string) $s->recordtype, (string) $s->coverage, (string) $s->import_date, (string) $s->row_count ) );
		}
		$zip->addFromString( 'record-sets.csv', $sets_csv );

		// (c) Media manifest - occurrences carry no media yet; the file
		// documents that explicitly rather than being silently absent.
		$zip->addFromString( 'media-manifest.csv', "file,linked_to,notes\n" );

		// (d) The judgement log. The header-only default is a neutral
		// extension point: layers that record research judgements filter the
		// full log in, so the archive carries the study's decision trail.
		$zip->addFromString( 'judgements.csv', apply_filters( 'apopst_archive_judgements', implode( ',', $schema['judgements.csv'] ) . "\n", $study ) );

		// (e) README.
		$zip->addFromString( 'README.txt', self::archive_readme( $study ) );

		$zip->close();

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $study->slug . '-archive-' . gmdate( 'Ymd' ) . '.zip' ) . '"' );
		header( 'Content-Length: ' . (string) filesize( $tmp ) );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a generated binary download.
		readfile( $tmp );
		wp_delete_file( $tmp );
		wp_delete_file( $json_path );
		foreach ( $tmp_csvs as $f ) {
			wp_delete_file( $f );
		}
		exit;
	}

	/**
	 * Stream one occurrences CSV (optionally filtered by record type) into a
	 * temp file and add it to the archive.
	 *
	 * @param  ZipArchive $zip     Open archive.
	 * @param  object     $study   Study row.
	 * @param  string     $tmp     Temp path base.
	 * @param  string     $type    Record type filter ('' = all).
	 * @param  string     $member  Archive member name.
	 * @return string     The temp file path (caller deletes after close).
	 */
	private static function add_occurrences_csv( $zip, $study, $tmp, $type, $member ) {
		$columns = self::occurrence_columns();
		$path    = $tmp . '.occ.csv';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- building a temp archive member.
		$cf = fopen( $path, 'w' );
		fputcsv( $cf, $columns, ',', '"', '\\' );
		$args = array(
			'include_private' => true,
			'orderby'         => 'id',
		);
		if ( '' !== $type ) {
			$args['recordtype'] = $type;
		}
		$offset = 0;
		do {
			$rows = \AncestorPress\Core\Occurrences_Table::get_by_tree(
				$study->gedcom,
				$args + array(
					'limit'  => self::PAGE,
					'offset' => $offset,
				)
			);
			foreach ( $rows as $r ) {
				$line = array();
				foreach ( $columns as $col ) {
					$line[] = isset( $r->{$col} ) ? (string) $r->{$col} : '';
				}
				fputcsv( $cf, $line, ',', '"', '\\' );
			}
			$offset    += self::PAGE;
			$batch_size = count( $rows );
		} while ( self::PAGE === $batch_size );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $cf );
		$zip->addFile( $path, $member );
		return $path;
	}

	/**
	 * One CSV line (RFC-4180 quoting), for the small in-memory members.
	 *
	 * @param  string[] $fields Field values.
	 * @return string
	 */
	private static function csv_line( $fields ) {
		$out = array();
		foreach ( $fields as $f ) {
			$out[] = '"' . str_replace( '"', '""', (string) $f ) . '"';
		}
		return implode( ',', $out ) . "\n";
	}

	/**
	 * The archive's human-readable README.
	 *
	 * @param  object $study Study row.
	 * @return string
	 */
	private static function archive_readme( $study ) {
		return "ANCESTORPRESS STUDY ARCHIVE\n"
			. "===========================\n\n"
			. 'Study:     ' . $study->study_name . "\n"
			. 'Place:     ' . (string) $study->primary_place . "\n"
			. 'Generated: ' . gmdate( 'Y-m-d H:i' ) . " UTC\n"
			. 'Source:    AP One-Place Studies ' . APOPST_VERSION . " (WordPress plugin)\n\n"
			. "This bundle is a complete, self-describing copy of the study, made for\n"
			. "preservation and handover. It is plain text throughout - no software is\n"
			. "needed to read it, today or in fifty years.\n\n"
			. "CONTENTS\n"
			. "--------\n"
			. "study.json          The full structured study in documented JSON. The\n"
			. "                    format and schema version are stamped in the file\n"
			. "                    header. Every field of every record, including the\n"
			. "                    as-recorded originals and the standardised values\n"
			. "                    with their precision and confidence flags.\n"
			. "manifest.json       The same declaration and study profile without the\n"
			. "                    records - a small file to read first.\n"
			. "occurrences.csv     Every record as a flat spreadsheet.\n"
			. "occurrences-*.csv   The same records, one file per record type.\n"
			. "places.csv          The place hierarchy: each place with its type and\n"
			. "                    parent (study place > street/area > property).\n"
			. "record-sets.csv     The record inventory: each import or entry batch,\n"
			. "                    its record type, coverage and row count.\n"
			. "media-manifest.csv  Media files referenced by the study (none are\n"
			. "                    bundled by this version - the column headings are\n"
			. "                    kept so the format is stable).\n"
			. "judgements.csv      The research judgement log (populated by versions\n"
			. "                    with the research features; kept for stability).\n\n"
			. "NOTES FOR A SUCCESSOR\n"
			. "---------------------\n"
			. "Fields ending _recorded hold values EXACTLY as they appear in the\n"
			. "original sources, never corrected or standardised. Fields ending _std\n"
			. "or tr hold separately-stored standardised values; the *_precision\n"
			. "columns state what a normalised date actually asserts (day, month,\n"
			. "quarter, year or range). The placeID column points at places.csv;\n"
			. "household_ref groups census rows into households within a record set.\n"
			. "Nothing in the original record was ever overwritten to produce this\n"
			. "archive.\n";
	}

	// ── Download handlers (caps + nonce checked by APOPST_Admin wrappers) ──────

	/**
	 * Stream the study's people as GEDCOM via the core engine. Basic GEDCOM
	 * export is a free core service (the user's own factual data).
	 *
	 * @param  object $study Study row.
	 * @return void Exits.
	 */
	public static function stream_gedcom( $study ) {
		$gedcom = \AncestorPress\Core\Gedcom_Exporter::export( $study->gedcom );
		if ( is_wp_error( $gedcom ) ) {
			wp_die( esc_html( $gedcom->get_error_message() ) );
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $study->slug . '-' . gmdate( 'Ymd' ) . '.ged' ) . '"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- GEDCOM file body, not HTML.
		echo $gedcom;
		exit;
	}

	/**
	 * Stream an occurrences CSV (all records, or one record type when
	 * $type is non-empty).
	 *
	 * @param  object $study Study row.
	 * @param  string $type  Record type filter ('' = all).
	 * @return void Exits.
	 */
	public static function stream_occurrences( $study, $type = '' ) {
		$columns = self::occurrence_columns();
		$suffix  = ( '' !== $type ) ? '-' . sanitize_key( str_replace( ' ', '-', $type ) ) : '';

		self::csv_headers( $study->slug . '-occurrences' . $suffix );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a download.
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, $columns, ',', '"', '\\' );

		$args = array(
			'include_private' => true,
			'orderby'         => 'id',
		);
		if ( '' !== $type ) {
			$args['recordtype'] = $type;
		}

		$offset = 0;
		do {
			$rows = \AncestorPress\Core\Occurrences_Table::get_by_tree(
				$study->gedcom,
				$args + array(
					'limit'  => self::PAGE,
					'offset' => $offset,
				)
			);
			foreach ( $rows as $r ) {
				$line = array();
				foreach ( $columns as $col ) {
					$line[] = isset( $r->{$col} ) ? (string) $r->{$col} : '';
				}
				fputcsv( $out, $line, ',', '"', '\\' );
			}
			$offset    += self::PAGE;
			$batch_size = count( $rows );
		} while ( self::PAGE === $batch_size );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out );
		exit;
	}

	/**
	 * Stream the places CSV.
	 *
	 * @param  object $study Study row.
	 * @return void Exits.
	 */
	public static function stream_places( $study ) {
		self::csv_headers( $study->slug . '-places' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a download.
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, self::place_columns(), ',', '"', '\\' );
		foreach ( \AncestorPress\Core\Places_Table::get_by_tree( $study->gedcom ) as $p ) {
			$line = array();
			foreach ( self::place_columns() as $col ) {
				$line[] = isset( $p->{$col} ) ? (string) $p->{$col} : '';
			}
			fputcsv( $out, $line, ',', '"', '\\' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out );
		exit;
	}

	/**
	 * Emit download headers for a CSV (UTF-8 BOM so Excel reads accents).
	 *
	 * @param  string $basename File base name.
	 * @return void
	 */
	private static function csv_headers( $basename ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $basename . '-' . gmdate( 'Ymd' ) . '.csv' ) . '"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- UTF-8 BOM bytes.
		echo "\xEF\xBB\xBF";
	}
}
