<?php
/**
 * AP One-Place Studies - CSV importer with column-mapping (prebuilt FreeBMD,
 * census, parish register and MI/burial layouts, plus your own saveable
 * reusable templates - all free, suite decision July 2026; templates persist
 * in the core import_maps table).
 *
 * A column-MAPPING importer: upload a CSV, point each column at an occurrence
 * field, save the mapping as a named template, and re-import next quarter
 * without repeating the work. The four prebuilt templates are the domain's
 * only semi-standards (OPS spec 4.1).
 *
 * Mappings are keyed by header NAME (not position), so a template survives
 * column reordering between exports. Multiple columns may feed one field:
 * date parts join with a space ("Sep" + "1861" -> "Sep 1861"), citation parts
 * join with ", ". Rows import through the CORE occurrence API; as-recorded
 * values land verbatim (census facts - age, occupation, relation, condition,
 * birthplace - in their own structured columns), dates are additionally
 * parsed with a stored precision (Excel serials allowed here), and nothing is
 * ever overwritten - re-importing a file creates duplicates rather than
 * silently "merging", and the UI says so.
 *
 * Every import is a RECORD SET (core 0.12.0): the unit of inventory and of
 * reversal - an import can be undone as a whole from the Import screen.
 *
 * Large files import in chunks over admin-ajax so PHP time limits never
 * truncate a study.
 *
 * @package    APOPST_Place_Studies
 * @subpackage APOPST_Place_Studies/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Import screen + handlers.
 *
 * @since 0.1.0
 */
class APOPST_Admin_Import {

	/**
	 * Rows per AJAX chunk.
	 */
	const CHUNK_ROWS = 250;

	/**
	 * Mapping targets (field key => label). 'ignore' is implicit.
	 *
	 * @return array
	 */
	public static function targets() {
		return array(
			// The record's subject (unprefixed - the historical target names,
			// so saved templates from earlier versions keep working).
			'name_recorded'       => __( 'Full name', 'ap-one-place-studies' ),
			'forenames'           => __( 'Forenames', 'ap-one-place-studies' ),
			'surname_recorded'    => __( 'Surname', 'ap-one-place-studies' ),
			'eventdate'           => __( 'Date of the event', 'ap-one-place-studies' ),
			'eventdate_quarter'   => __( 'Date of the event - registration QUARTER (FreeBMD/GRO)', 'ap-one-place-studies' ),
			'recorddate'          => __( 'Date of the record (if different)', 'ap-one-place-studies' ),
			'place_recorded'      => __( 'Place / address', 'ap-one-place-studies' ),
			'recordtype'          => __( 'Record type (census, baptism…)', 'ap-one-place-studies' ),
			'role'                => __( 'Role (householder, witness…)', 'ap-one-place-studies' ),
			'age_recorded'        => __( 'Age (as recorded)', 'ap-one-place-studies' ),
			'occupation_recorded' => __( 'Occupation (as recorded)', 'ap-one-place-studies' ),
			'relation_recorded'   => __( 'Relation to head (as recorded)', 'ap-one-place-studies' ),
			'condition_recorded'  => __( 'Condition / marital status (as recorded)', 'ap-one-place-studies' ),
			'birthplace_recorded' => __( 'Birthplace (as recorded)', 'ap-one-place-studies' ),
			'household_ref'       => __( 'Household reference (schedule no.)', 'ap-one-place-studies' ),
			'schedule'            => __( 'Schedule number (groups the household AND cites the record)', 'ap-one-place-studies' ),
			'citetext'            => __( 'Source reference', 'ap-one-place-studies' ),
			'note'                => __( 'Notes', 'ap-one-place-studies' ),

			// OTHER PEOPLE named in the same record. Each of these makes its
			// own record for that person, with the role shown - a baptism
			// names three people, a marriage four or more, and every one of
			// them is somebody a researcher may be looking for.
			'father_name'         => __( 'Father: full name', 'ap-one-place-studies' ),
			'father_forenames'    => __( 'Father: forenames', 'ap-one-place-studies' ),
			'father_surname'      => __( 'Father: surname', 'ap-one-place-studies' ),
			'father_occupation'   => __( 'Father: occupation (as recorded)', 'ap-one-place-studies' ),
			'mother_name'         => __( 'Mother: full name', 'ap-one-place-studies' ),
			'mother_forenames'    => __( 'Mother: forenames', 'ap-one-place-studies' ),
			'mother_surname'      => __( 'Mother: surname (or maiden name)', 'ap-one-place-studies' ),
			'groom_name'          => __( 'Groom: full name', 'ap-one-place-studies' ),
			'groom_forenames'     => __( 'Groom: forenames', 'ap-one-place-studies' ),
			'groom_surname'       => __( 'Groom: surname', 'ap-one-place-studies' ),
			'groom_condition'     => __( 'Groom: condition (as recorded)', 'ap-one-place-studies' ),
			'groom_occupation'    => __( 'Groom: occupation (as recorded)', 'ap-one-place-studies' ),
			'bride_name'          => __( 'Bride: full name', 'ap-one-place-studies' ),
			'bride_forenames'     => __( 'Bride: forenames', 'ap-one-place-studies' ),
			'bride_surname'       => __( 'Bride: surname (or maiden name)', 'ap-one-place-studies' ),
			'bride_condition'     => __( 'Bride: condition (as recorded)', 'ap-one-place-studies' ),
			'spouse_name'         => __( 'Spouse: full name', 'ap-one-place-studies' ),
			'spouse_surname'      => __( 'Spouse: surname', 'ap-one-place-studies' ),
			'witness_name'        => __( 'Witness: full name (map each witness column here)', 'ap-one-place-studies' ),
			'informant_name'      => __( 'Informant: full name', 'ap-one-place-studies' ),
		);
	}

	/**
	 * The people a single record can name, and how each is stored.
	 *
	 * Keyed by slot. 'role' is written to the occurrence's role column;
	 * 'repeatable' slots emit ONE PERSON PER MAPPED COLUMN (two witness
	 * columns are two witnesses, never one fused string).
	 *
	 * The subject slot is deliberately absent: it is the unprefixed target
	 * set above and is handled directly.
	 *
	 * @since  0.2.0
	 * @return array
	 */
	public static function person_slots() {
		return array(
			'father'    => array(
				'role'       => 'father',
				'repeatable' => false,
			),
			'mother'    => array(
				'role'       => 'mother',
				'repeatable' => false,
			),
			'groom'     => array(
				'role'       => 'groom',
				'repeatable' => false,
			),
			'bride'     => array(
				'role'       => 'bride',
				'repeatable' => false,
			),
			'spouse'    => array(
				'role'       => 'spouse',
				'repeatable' => false,
			),
			'witness'   => array(
				'role'       => 'witness',
				'repeatable' => true,
			),
			'informant' => array(
				'role'       => 'informant',
				'repeatable' => true,
			),
		);
	}

	/**
	 * Prebuilt templates: header-substring rules (checked in order) plus
	 * fixed defaults. Keys are stable identifiers. The four layouts are the
	 * spec 4.1 set: FreeBMD (births incl. mother's maiden name post-1911,
	 * marriages incl. spouse surname post-1912), UK census conventions,
	 * generic parish register, MI/burial list.
	 *
	 * @return array
	 */
	public static function prebuilt_templates() {
		$freebmd_rules = array(
			'surname'       => 'surname_recorded',
			'given name'    => 'forenames',
			'first name'    => 'forenames',
			'forename'      => 'forenames',
			// A GRO quarter is a THREE-MONTH period named after its last
			// month, so "Dec 1845" means Oct-Dec 1845, not December. Marking
			// the column as a quarter is what lets the date be stored with
			// quarter precision instead of being read as a single month.
			'quarter'       => 'eventdate_quarter',
			'qtr'           => 'eventdate_quarter',
			'year'          => 'eventdate',
			'district'      => 'place_recorded',
			'county'        => 'note',
			'volume'        => 'citetext',
			'vol'           => 'citetext',
			'page'          => 'citetext',
			'type'          => 'recordtype',
			'mother maiden' => 'mother_surname',
			'mother_maiden' => 'mother_surname',
			'mother'        => 'mother_name',
			'spouse'        => 'spouse_surname',
			'age'           => 'age_recorded',
		);
		$census_rules  = array(
			'piece'      => 'citetext',
			'folio'      => 'citetext',
			// The schedule number both cites the record and identifies the
			// household - it is the household identifier on a real census
			// return, so it must do both jobs or no household ever forms.
			'schedule'   => 'schedule',
			'page'       => 'citetext',
			'reference'  => 'citetext',
			'household'  => 'household_ref',
			'birthplace' => 'birthplace_recorded',
			'where born' => 'birthplace_recorded',
			'born'       => 'birthplace_recorded',
			'surname'    => 'surname_recorded',
			'forename'   => 'forenames',
			'first name' => 'forenames',
			'given name' => 'forenames',
			'name'       => 'name_recorded',
			'year'       => 'eventdate',
			'date'       => 'eventdate',
			'address'    => 'place_recorded',
			'parish'     => 'place_recorded',
			'place'      => 'place_recorded',
			'district'   => 'place_recorded',
			'relation'   => 'relation_recorded',
			'condition'  => 'condition_recorded',
			'occupation' => 'occupation_recorded',
			'age'        => 'age_recorded',
		);
		// Parish registers name several people per entry. Every rule that
		// belongs to one of them is written out explicitly, because the
		// matcher takes the LONGEST matching rule: 'father_forename' must beat
		// 'forename', or one person's name is appended to another's.
		$parish_rules = array(
			'fathers occupation' => 'father_occupation',
			'fathers_occupation' => 'father_occupation',
			'father occupation'  => 'father_occupation',
			'father_occupation'  => 'father_occupation',
			'father forename'    => 'father_forenames',
			'father_forename'    => 'father_forenames',
			'fathers forename'   => 'father_forenames',
			'fathers_forename'   => 'father_forenames',
			'father surname'     => 'father_surname',
			'father_surname'     => 'father_surname',
			'father'             => 'father_name',
			'mother forename'    => 'mother_forenames',
			'mother_forename'    => 'mother_forenames',
			'mothers forename'   => 'mother_forenames',
			'mothers_forename'   => 'mother_forenames',
			'mother surname'     => 'mother_surname',
			'mother_surname'     => 'mother_surname',
			'mother maiden'      => 'mother_surname',
			'mother_maiden'      => 'mother_surname',
			'mother'             => 'mother_name',
			'groom forename'     => 'groom_forenames',
			'groom_forename'     => 'groom_forenames',
			'groom surname'      => 'groom_surname',
			'groom_surname'      => 'groom_surname',
			'groom condition'    => 'groom_condition',
			'groom_condition'    => 'groom_condition',
			'groom occupation'   => 'groom_occupation',
			'groom_occupation'   => 'groom_occupation',
			'groom'              => 'groom_name',
			'bride forename'     => 'bride_forenames',
			'bride_forename'     => 'bride_forenames',
			'bride surname'      => 'bride_surname',
			'bride_surname'      => 'bride_surname',
			'bride condition'    => 'bride_condition',
			'bride_condition'    => 'bride_condition',
			'bride'              => 'bride_name',
			'witness'            => 'witness_name',
			'informant'          => 'informant_name',
			'spouse'             => 'spouse_name',
			'surname'            => 'surname_recorded',
			'forename'           => 'forenames',
			'first name'         => 'forenames',
			'given name'         => 'forenames',
			'christian'          => 'forenames',
			'name'               => 'name_recorded',
			'date'               => 'eventdate',
			'baptis'             => 'eventdate',
			'married'            => 'eventdate',
			'buried'             => 'eventdate',
			'abode'              => 'place_recorded',
			'residence'          => 'place_recorded',
			'address'            => 'place_recorded',
			'parish'             => 'place_recorded',
			'occupation'         => 'occupation_recorded',
			'condition'          => 'condition_recorded',
			'age'                => 'age_recorded',
			'register'           => 'citetext',
			'entry'              => 'citetext',
			'page'               => 'citetext',
			'type'               => 'recordtype',
		);
		$mi_rules     = array(
			'surname'     => 'surname_recorded',
			'forename'    => 'forenames',
			'first name'  => 'forenames',
			'given name'  => 'forenames',
			'name'        => 'name_recorded',
			'death'       => 'eventdate',
			'died'        => 'eventdate',
			'burial'      => 'eventdate',
			'buried'      => 'eventdate',
			'date'        => 'eventdate',
			'age'         => 'age_recorded',
			'inscription' => 'note',
			'memorial'    => 'citetext',
			'monument'    => 'citetext',
			'grave'       => 'citetext',
			'plot'        => 'citetext',
			'section'     => 'citetext',
			'cemetery'    => 'place_recorded',
			'churchyard'  => 'place_recorded',
			'location'    => 'place_recorded',
		);

		return array(
			'freebmd-births'    => array(
				'label'    => __( 'FreeBMD - births', 'ap-one-place-studies' ),
				'rules'    => $freebmd_rules,
				'defaults' => array( 'recordtype' => 'birth' ),
			),
			'freebmd-marriages' => array(
				'label'    => __( 'FreeBMD - marriages', 'ap-one-place-studies' ),
				'rules'    => $freebmd_rules,
				'defaults' => array( 'recordtype' => 'marriage' ),
			),
			'freebmd-deaths'    => array(
				'label'    => __( 'FreeBMD - deaths', 'ap-one-place-studies' ),
				'rules'    => $freebmd_rules,
				'defaults' => array( 'recordtype' => 'death' ),
			),
			'census'            => array(
				'label'    => __( 'Census transcription', 'ap-one-place-studies' ),
				'rules'    => $census_rules,
				'defaults' => array( 'recordtype' => 'census' ),
			),
			'parish-register'   => array(
				'label'    => __( 'Parish register (baptisms, marriages, burials)', 'ap-one-place-studies' ),
				'rules'    => $parish_rules,
				'defaults' => array( 'recordtype' => 'baptism' ),
			),
			'mi-burial'         => array(
				'label'    => __( 'Monumental inscriptions / burial list', 'ap-one-place-studies' ),
				'rules'    => $mi_rules,
				'defaults' => array( 'recordtype' => 'burial' ),
			),
		);
	}

	// ── Rendering ─────────────────────────────────────────────────────────────

	/**
	 * Render the Import screen: upload form, or the mapping screen when an
	 * uploaded job is waiting.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	public static function render_page( $study ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view routing.
		$job_id = isset( $_GET['job'] ) ? sanitize_key( $_GET['job'] ) : '';
		$job    = $job_id ? self::get_job( $job_id ) : null;

		if ( $job && (int) $job['study_id'] === (int) $study->id ) {
			self::render_mapping( $study, $job_id, $job );
			return;
		}

		self::render_upload( $study );
	}

	/**
	 * Step 1: upload form.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	private static function render_upload( $study ) {
		echo '<h2>' . esc_html__( 'Import records from CSV', 'ap-one-place-studies' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Bring your existing study data in from a spreadsheet: upload a CSV and match its columns to record fields on the next screen. FreeBMD, census, parish register and memorial inscription layouts are recognised automatically. Values are stored exactly as they appear in your file. Importing the same file twice creates duplicate entries - this importer never merges or overwrites.', 'ap-one-place-studies' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data" class="apopst-form">';
		wp_nonce_field( 'apopst_import_upload' );
		echo '<input type="hidden" name="action" value="apopst_import_upload">';
		echo '<input type="hidden" name="study_id" value="' . esc_attr( (string) $study->id ) . '">';
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="apopst-import-file">' . esc_html__( 'CSV file', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<input type="file" id="apopst-import-file" name="import_file" accept=".csv,.txt,text/csv" required>';
		echo '<p class="description">' . esc_html__( 'Comma, semicolon or tab separated; the first row must be column headings. Save as "CSV" from Excel or LibreOffice.', 'ap-one-place-studies' ) . '</p></td></tr>';
		echo '</table>';
		submit_button( __( 'Upload and match columns', 'ap-one-place-studies' ) );
		echo '</form>';

		/**
		 * Fires after the CSV upload form on the Import screen. An extension
		 * point for additional import sources. Nothing is registered by
		 * default.
		 *
		 * @since 0.2.0
		 * @param object $study Study row.
		 */
		do_action( 'apopst_import_sources', $study );

		self::render_record_sets( $study );
	}

	/**
	 * Past imports as record sets, each undoable as a unit.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	private static function render_record_sets( $study ) {
		$sets = \AncestorPress\Core\Record_Sets_Table::get_by_tree( $study->gedcom );
		if ( empty( $sets ) ) {
			return;
		}

		echo '<hr><h3>' . esc_html__( 'Imports and record sets', 'ap-one-place-studies' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Every import is kept as a record set, so a wrong file or a wrong matching can be undone as a whole - the listed rows are removed, nothing else is touched. "Manual entries" holds hand-entered records and cannot be undone here.', 'ap-one-place-studies' ) . '</p>';

		echo '<table class="widefat striped apopst-table" style="max-width:900px"><thead><tr>';
		echo '<th>' . esc_html__( 'Record set', 'ap-one-place-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Record type', 'ap-one-place-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Imported', 'ap-one-place-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Rows', 'ap-one-place-studies' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';

		foreach ( $sets as $set ) {
			$is_manual = ( \AncestorPress\Core\Record_Sets_Table::MANUAL_REF === $set->recordsetID );
			$rows      = \AncestorPress\Core\Occurrences_Table::count_by_tree(
				$study->gedcom,
				array(
					'recordsetID'     => $set->recordsetID,
					'include_private' => true,
				)
			);
			echo '<tr>';
			echo '<td><strong>' . esc_html( $is_manual ? __( 'Manual entries', 'ap-one-place-studies' ) : (string) $set->name ) . '</strong></td>';
			echo '<td>' . esc_html( (string) $set->recordtype ) . '</td>';
			echo '<td>' . esc_html( $set->import_date ? mysql2date( get_option( 'date_format' ), $set->import_date ) : '—' ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( $rows ) ) . '</td>';
			echo '<td class="apopst-row-actions">';
			if ( ! $is_manual ) {
				$undo_url = wp_nonce_url(
					admin_url( 'admin-post.php?action=apopst_undo_import&study_id=' . (int) $study->id . '&recordset=' . rawurlencode( $set->recordsetID ) ),
					'apopst_undo_import_' . $set->recordsetID
				);
				echo '<a href="' . esc_url( $undo_url ) . '" class="apopst-delete-link" onclick="return confirm(\'' . esc_js( __( 'Undo this import? Every record it brought in will be permanently removed.', 'ap-one-place-studies' ) ) . '\');">' . esc_html__( 'Undo import', 'ap-one-place-studies' ) . '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Undo an import: delete the record set's occurrences, then the set.
	 *
	 * Caller has checked capability + nonce.
	 *
	 * @param  int    $study_id    Study row id.
	 * @param  string $recordsetID Record-set key.
	 * @return string Redirect msg key.
	 */
	public static function handle_undo( $study_id, $recordsetID ) {
		$study = $study_id ? APOPST_Studies_Table::get( $study_id ) : null;
		if ( ! $study || '' === $recordsetID || \AncestorPress\Core\Record_Sets_Table::MANUAL_REF === $recordsetID ) {
			return 'error';
		}
		if ( ! \AncestorPress\Core\Record_Sets_Table::get_by_ref( $study->gedcom, $recordsetID ) ) {
			return 'error';
		}
		\AncestorPress\Core\Occurrences_Table::delete_by_record_set( $study->gedcom, $recordsetID );
		\AncestorPress\Core\Record_Sets_Table::delete_by_ref( $study->gedcom, $recordsetID );
		return 'import_undone';
	}

	/**
	 * Step 2: mapping screen for an uploaded file.
	 *
	 * @param  object $study  Study row.
	 * @param  string $job_id Job key.
	 * @param  array  $job    Job record.
	 * @return void
	 */
	private static function render_mapping( $study, $job_id, $job ) {
		$headers  = $job['headers'];
		$preview  = $job['preview'];
		$targets  = self::targets();
		$prebuilt = self::prebuilt_templates();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- template pre-selection only changes which defaults render.
		$applied = isset( $_GET['template'] ) ? sanitize_text_field( wp_unslash( $_GET['template'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$mapping  = self::auto_map( $headers, $applied );
		$defaults = self::template_defaults( $applied );

		echo '<h2>' . esc_html__( 'Match columns', 'ap-one-place-studies' ) . '</h2>';
		echo '<p class="description">' . sprintf(
			/* translators: 1: file name, 2: row count */
			esc_html__( 'Your file %1$s has %2$s rows of data. For each of its columns, choose which study field that information belongs in - or leave it on "Ignore" to skip it. There\'s a short guide at the bottom of this page if anything is unclear.', 'ap-one-place-studies' ),
			'<code>' . esc_html( $job['filename'] ) . '</code>',
			esc_html( number_format_i18n( $job['total_rows'] ) )
		) . '</p>';

		// Template pre-select (re-renders the mapping with a template applied).
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="apopst-filters">';
		echo '<input type="hidden" name="page" value="apopst-import">';
		echo '<input type="hidden" name="job" value="' . esc_attr( $job_id ) . '">';
		echo '<label for="apopst-template-select">' . esc_html__( 'Start from a template:', 'ap-one-place-studies' ) . '</label> ';
		echo '<select name="template" id="apopst-template-select">';
		echo '<option value="">' . esc_html__( 'Auto-detect from headings', 'ap-one-place-studies' ) . '</option>';
		foreach ( $prebuilt as $key => $t ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $applied, $key, false ) . '>' . esc_html( $t['label'] ) . '</option>';
		}
		// Your own saved templates (free, stored in the core import_maps table).
		foreach ( \AncestorPress\Core\Import_Maps_Table::get_all( $study->gedcom ) as $name => $t ) {
			$saved_val = 'saved:' . $name;
			echo '<option value="' . esc_attr( $saved_val ) . '"' . selected( $applied, $saved_val, false ) . '>' . esc_html( $name ) . ' (' . esc_html__( 'saved', 'ap-one-place-studies' ) . ')</option>';
		}
		echo '</select> ';
		submit_button( __( 'Apply', 'ap-one-place-studies' ), 'secondary', '', false );
		echo '</form>';

		/**
		 * Fires between the template picker and the mapping table. An
		 * extension point for additional column-matching tools. Nothing is
		 * registered by default.
		 *
		 * @since 0.2.0
		 * @param object $study  Study row.
		 * @param string $job_id Import job key.
		 * @param array  $job    Import job record (headers, preview rows).
		 */
		do_action( 'apopst_import_mapping_tools', $study, $job_id, $job );

		// The mapping + run form.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="apopst-import-map-form">';
		wp_nonce_field( 'apopst_import_start' );
		echo '<input type="hidden" name="action" value="apopst_import_start">';
		echo '<input type="hidden" name="study_id" value="' . esc_attr( (string) $study->id ) . '">';
		echo '<input type="hidden" name="job" value="' . esc_attr( $job_id ) . '">';

		echo '<table class="widefat striped apopst-table apopst-map-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Your column', 'ap-one-place-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Sample values', 'ap-one-place-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Imports as', 'ap-one-place-studies' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $headers as $i => $header ) {
			$samples = array();
			foreach ( $preview as $row ) {
				if ( isset( $row[ $i ] ) && '' !== trim( (string) $row[ $i ] ) ) {
					$samples[] = $row[ $i ];
				}
				if ( count( $samples ) >= 3 ) {
					break;
				}
			}
			echo '<tr>';
			echo '<td><strong>' . esc_html( $header ) . '</strong></td>';
			echo '<td class="apopst-samples">' . esc_html( wp_html_excerpt( implode( ' · ', $samples ), 60, '…' ) ) . '</td>';
			echo '<td><select name="map[' . esc_attr( (string) $i ) . ']">';
			echo '<option value="">' . esc_html__( '— Ignore —', 'ap-one-place-studies' ) . '</option>';
			$current = isset( $mapping[ $i ] ) ? $mapping[ $i ] : '';
			foreach ( $targets as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $current, $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		echo '<p class="description">' . esc_html__( 'Tip: two columns may share one field. Point Quarter AND Year at "Date of the event" and they are read together ("Sep" + "1861" = Sep 1861); point Piece, Folio and Page at "Source reference" and they combine too ("RG12/1234, 56, 7").', 'ap-one-place-studies' ) . '</p>';

		echo '<h3>' . esc_html__( 'Import settings', 'ap-one-place-studies' ) . '</h3>';
		echo '<table class="form-table" role="presentation">';

		echo '<tr><th scope="row"><label for="apopst-import-name">' . esc_html__( 'Name this import', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<input type="text" id="apopst-import-name" name="recordset_name" class="regular-text" value="' . esc_attr( $job['filename'] ) . '">';
		echo '<p class="description">' . esc_html__( 'Shown in the record inventory on your public study page, e.g. "1881 census, Elmswell".', 'ap-one-place-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="apopst-import-coverage">' . esc_html__( 'Coverage', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<input type="text" id="apopst-import-coverage" name="recordset_coverage" class="regular-text" placeholder="' . esc_attr__( 'e.g. Whole parish, all schedules', 'ap-one-place-studies' ) . '">';
		echo '<p class="description">' . esc_html__( 'Optional. What this set covers and what it leaves out - shown in the record inventory.', 'ap-one-place-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="apopst-default-recordtype">' . esc_html__( 'Record type if not in a column', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<input type="text" id="apopst-default-recordtype" name="default_recordtype" list="apopst-recordtypes" value="' . esc_attr( isset( $defaults['recordtype'] ) ? $defaults['recordtype'] : '' ) . '">';
		echo '<datalist id="apopst-recordtypes">';
		foreach ( APOPST_Admin_Occurrences::record_types() as $t ) {
			echo '<option value="' . esc_attr( $t ) . '"></option>';
		}
		echo '</datalist>';
		echo '<p class="description">' . esc_html__( 'Applied to every row unless a column is matched to "Record type".', 'ap-one-place-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="apopst-default-eventdate">' . esc_html__( 'Date all rows as', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<input type="text" id="apopst-default-eventdate" name="default_eventdate" value="' . esc_attr( isset( $defaults['eventdate'] ) ? $defaults['eventdate'] : '' ) . '" placeholder="' . esc_attr__( 'e.g. 1861', 'ap-one-place-studies' ) . '">';
		echo '<p class="description">' . esc_html__( 'Optional - for sources whose date is not in any column, like a census year. Rows with their own date column keep it. Records with no date at all are kept private automatically, so a census imported without a date will not appear on your public pages until dated.', 'ap-one-place-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Excel date numbers', 'ap-one-place-studies' ) . '</th><td>';
		echo '<label><input type="checkbox" name="excel_serials" value="1" checked> ' . esc_html__( 'Read bare numbers like 20000 in date columns as Excel dates', 'ap-one-place-studies' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Excel sometimes exports dates as day-counts. Untick if your date columns contain plain numbers that are NOT dates.', 'ap-one-place-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="apopst-save-template">' . esc_html__( 'Save this matching as a template', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<input type="text" id="apopst-save-template" name="save_template_as" placeholder="' . esc_attr__( 'e.g. My census transcription layout', 'ap-one-place-studies' ) . '">';
		echo '<p class="description">' . esc_html__( 'Optional. Named templates appear in the template list for one-click re-imports; matching is remembered by column heading, so column order can change.', 'ap-one-place-studies' ) . '</p>';
		echo '</td></tr>';

		echo '</table>';

		submit_button( __( 'Import now', 'ap-one-place-studies' ), 'primary', 'submit', false );
		$cancel = wp_nonce_url(
			admin_url( 'admin-post.php?action=apopst_import_cancel&study_id=' . (int) $study->id . '&job=' . rawurlencode( $job_id ) ),
			'apopst_import_cancel_' . $job_id
		);
		echo ' <a href="' . esc_url( $cancel ) . '" class="button">' . esc_html__( 'Cancel and delete uploaded file', 'ap-one-place-studies' ) . '</a>';
		echo '</form>';

		// Progress UI driven by apopst-admin.js once the run starts.
		echo '<div id="apopst-import-progress" class="hidden" data-ajax="' . esc_attr( admin_url( 'admin-ajax.php' ) ) . '" data-job="' . esc_attr( $job_id ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'apopst_import_chunk_' . $job_id ) ) . '">';
		echo '<h3>' . esc_html__( 'Importing…', 'ap-one-place-studies' ) . '</h3>';
		echo '<p><progress id="apopst-import-bar" max="100" value="0"></progress> <span id="apopst-import-status"></span></p>';
		echo '</div>';

		self::render_guide();
	}

	/**
	 * The plain-English matching guide, shown at the bottom of the mapping
	 * screen. Written for a reader who has never met the word "field": the
	 * study owner's spreadsheet is decades of careful work and this screen is
	 * where they trust it to the plugin, so the guide errs on the side of
	 * saying the obvious.
	 *
	 * @return void
	 */
	private static function render_guide() {
		echo '<div class="apopst-tips-card" style="max-width:900px">';
		echo '<div class="apopst-tips-card-header">';
		echo '<span class="apopst-tips-circle-i">i</span>';
		echo '<span class="apopst-tips-card-title">' . esc_html__( 'How column matching works - a two-minute guide', 'ap-one-place-studies' ) . '</span>';
		echo '</div>';

		echo '<ol class="apopst-guide-steps">';

		echo '<li><strong>' . esc_html__( 'The left column is your spreadsheet; the right is your study.', 'ap-one-place-studies' ) . '</strong> '
			. esc_html__( 'Each row above is one column heading from your file, with a few sample values so you can see what is actually in it. Choose where each one belongs.', 'ap-one-place-studies' ) . '</li>';

		echo '<li><strong>' . esc_html__( '"Ignore" is a safe choice.', 'ap-one-place-studies' ) . '</strong> '
			. esc_html__( 'Ignored columns are simply not brought in. Nothing is removed from your file - it is never altered - so you can re-import later with different choices.', 'ap-one-place-studies' ) . '</li>';

		echo '<li><strong>' . esc_html__( 'Two columns can feed one field.', 'ap-one-place-studies' ) . '</strong> '
			. esc_html__( 'A census export keeps piece, folio and page apart, so point them ALL at "Source reference" and they combine ("RG12/1234, 56, 7"). Quarter and Year both go to "Date of the event" and are read together as Sep 1861 - and if your quarter column already says "Sep 1861", the separate year is not added twice.', 'ap-one-place-studies' ) . '</li>';

		echo '<li><strong>' . esc_html__( 'A record usually names more than one person - bring them all in.', 'ap-one-place-studies' ) . '</strong> '
			. esc_html__( 'A baptism names the child and both parents; a marriage names the couple and their witnesses. Point each person\'s columns at their own entries ("Father: forenames", "Witness: full name") and each becomes a record in their own right, findable by anyone searching for them, sharing the entry\'s date, place and source. Map every witness column to "Witness: full name" - each one is counted as a separate person, never run together.', 'ap-one-place-studies' ) . '</li>';

		echo '<li><strong>' . esc_html__( 'Dates can look like the records they came from.', 'ap-one-place-studies' ) . '</strong> '
			. esc_html__( '"Q3 1861", "4 Mar 1851", "abt 1790", "1751/52" are all understood. A date that cannot be read is still imported exactly as written - it just sits out of date sorting and the period analysis until you tidy it, and the import report tells you how many did.', 'ap-one-place-studies' ) . '</li>';

		echo '<li><strong>' . esc_html__( 'Nothing is merged or overwritten. Ever.', 'ap-one-place-studies' ) . '</strong> '
			. esc_html__( 'Every value is stored exactly as it appears in your file, and importing never changes entries already in the study. That also means importing the same file twice creates duplicates - so import each file once.', 'ap-one-place-studies' ) . '</li>';

		echo '<li><strong>' . esc_html__( 'Doing this again next quarter? Save a template.', 'ap-one-place-studies' ) . '</strong> '
			. esc_html__( 'Give this matching a name in "Save this matching as a template" and next time it is one click. Templates remember your column HEADINGS, not their positions, so it still works if the columns move around.', 'ap-one-place-studies' ) . '</li>';

		echo '</ol>';
		echo '</div>';
	}

	// ── Auto-mapping ──────────────────────────────────────────────────────────

	/**
	 * Propose a mapping for a header row.
	 *
	 * @param  string[] $headers  CSV headers.
	 * @param  string   $template ''=generic auto, prebuilt key, or 'saved:Name'.
	 * @return array    column index => target key.
	 */
	private static function auto_map( $headers, $template = '' ) {
		// Saved template (free, core import_maps): exact header-name matching.
		if ( 0 === strpos( $template, 'saved:' ) ) {
			$saved = \AncestorPress\Core\Import_Maps_Table::get_by_name( substr( $template, 6 ) );
			if ( ! empty( $saved['mapping'] ) ) {
				$map = array();
				foreach ( $headers as $i => $h ) {
					$key = self::norm_header( $h );
					if ( isset( $saved['mapping'][ $key ] ) ) {
						$map[ $i ] = $saved['mapping'][ $key ];
					}
				}
				return $map;
			}
		}

		// Prebuilt (or generic) substring rules.
		$prebuilt = self::prebuilt_templates();
		$rules    = isset( $prebuilt[ $template ] )
			? $prebuilt[ $template ]['rules']
			: array_merge( $prebuilt['census']['rules'], $prebuilt['freebmd-births']['rules'] );

		// MOST SPECIFIC RULE WINS. Rules match as substrings, so a heading
		// like "father_forename" satisfies both 'father_forename' and the
		// generic 'forename'. Sorting by rule length puts the longest - the
		// most specific - first, which is what stops one person's name being
		// appended to another's. Ordering the array by hand would work until
		// the next rule was added in the wrong place; sorting cannot rot.
		uksort(
			$rules,
			function ( $a, $b ) {
				$d = strlen( (string) $b ) - strlen( (string) $a );
				return 0 !== $d ? $d : strcmp( (string) $a, (string) $b );
			}
		);

		$map = array();
		foreach ( $headers as $i => $h ) {
			$hl = strtolower( trim( $h ) );
			foreach ( $rules as $needle => $target ) {
				if ( false !== strpos( $hl, $needle ) ) {
					$map[ $i ] = $target;
					break;
				}
			}
		}
		return $map;
	}

	/**
	 * Fixed defaults carried by a template selection.
	 *
	 * @param  string $template Template key.
	 * @return array
	 */
	private static function template_defaults( $template ) {
		if ( 0 === strpos( $template, 'saved:' ) ) {
			$saved = \AncestorPress\Core\Import_Maps_Table::get_by_name( substr( $template, 6 ) );
			return isset( $saved['defaults'] ) ? $saved['defaults'] : array();
		}
		$prebuilt = self::prebuilt_templates();
		return isset( $prebuilt[ $template ]['defaults'] ) ? $prebuilt[ $template ]['defaults'] : array();
	}

	/**
	 * Normalised header key for template matching.
	 *
	 * @param  string $header Raw header.
	 * @return string
	 */
	private static function norm_header( $header ) {
		return strtolower( trim( preg_replace( '/\s+/', ' ', (string) $header ) ) );
	}

	// ── Handlers ──────────────────────────────────────────────────────────────

	/**
	 * Handle the upload: stash the file privately, read headers + preview,
	 * create the job.
	 *
	 * Caller has checked capability + nonce.
	 *
	 * @return array { study_id: int, job: string, msg: string }
	 */
	public static function handle_upload() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- capability + nonce verified by the calling admin-post handler.
		$study_id = isset( $_POST['study_id'] ) ? absint( $_POST['study_id'] ) : 0;
		$study    = $study_id ? APOPST_Studies_Table::get( $study_id ) : null;
		if ( ! $study || empty( $_FILES['import_file'] ) ) {
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'error',
			);
		}

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- $_FILES fields are validated piecemeal below.
		$file = $_FILES['import_file'];
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput
		if ( ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'import_upload_failed',
			);
		}
		$ext = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'csv', 'txt' ), true ) ) {
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'import_not_csv',
			);
		}

		$dir = self::import_dir();
		if ( ! $dir ) {
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'error',
			);
		}

		$job_id = strtolower( wp_generate_password( 12, false, false ) );
		$dest   = $dir . '/' . $job_id . '.csv';
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		if ( ! $wp_filesystem || ! $wp_filesystem->move( $file['tmp_name'], $dest, true ) ) {
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'error',
			);
		}

		// Sniff delimiter + read headers and a preview.
		$delimiter = self::sniff_delimiter( $dest );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a staged CSV.
		$fh = fopen( $dest, 'r' );
		if ( ! $fh ) {
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'error',
			);
		}
		$headers = fgetcsv( $fh, 0, $delimiter, '"', '\\' );
		if ( ! is_array( $headers ) || count( array_filter( $headers, 'strlen' ) ) < 1 ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $fh );
			wp_delete_file( $dest );
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'import_no_header',
			);
		}
		// Strip UTF-8 BOM from the first header.
		$headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $headers[0] );
		$headers    = array_map( array( __CLASS__, 'to_utf8' ), $headers );

		$preview    = array();
		$total_rows = 0;
		// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- standard fgetcsv idiom.
		while ( ( $row = fgetcsv( $fh, 0, $delimiter, '"', '\\' ) ) !== false ) {
			if ( 1 === count( $row ) && null === $row[0] ) {
				continue; // Blank line.
			}
			++$total_rows;
			if ( count( $preview ) < 5 ) {
				$preview[] = array_map( array( __CLASS__, 'to_utf8' ), $row );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $fh );

		if ( 0 === $total_rows ) {
			wp_delete_file( $dest );
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'import_empty',
			);
		}

		// phpcs:enable WordPress.Security.NonceVerification.Missing
		self::save_job(
			$job_id,
			array(
				'study_id'   => $study_id,
				'file'       => $dest,
				'filename'   => sanitize_file_name( (string) $file['name'] ),
				'delimiter'  => $delimiter,
				'headers'    => $headers,
				'preview'    => $preview,
				'total_rows' => $total_rows,
				'status'     => 'mapping',
				'created'    => time(),
				'offset'     => 0,
				'imported'   => 0,
				'skipped'    => 0,
				'date_warns' => 0,
			)
		);

		return array(
			'study_id' => $study_id,
			'job'      => $job_id,
			'msg'      => '',
		);
	}

	/**
	 * Handle "Import now": store the mapping + settings on the job, mark it
	 * runnable, optionally save the template. The actual rows import over
	 * AJAX chunks.
	 *
	 * Caller has checked capability + nonce.
	 *
	 * @return array { study_id: int, job: string, msg: string }
	 */
	public static function handle_start() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- capability + nonce verified by the calling admin-post handler.
		$study_id = isset( $_POST['study_id'] ) ? absint( $_POST['study_id'] ) : 0;
		$job_id   = isset( $_POST['job'] ) ? sanitize_key( $_POST['job'] ) : '';
		$job      = $job_id ? self::get_job( $job_id ) : null;
		if ( ! $job || (int) $job['study_id'] !== $study_id ) {
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'error',
			);
		}

		$raw_map = isset( $_POST['map'] ) && is_array( $_POST['map'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['map'] ) ) : array();
		$targets = self::targets();
		$mapping = array();
		foreach ( $raw_map as $col => $target ) {
			$col    = (int) $col;
			$target = sanitize_key( $target );
			if ( isset( $targets[ $target ] ) && isset( $job['headers'][ $col ] ) ) {
				$mapping[ $col ] = $target;
			}
		}

		// A usable name source is required: a full-name column, or a
		// forenames/surname column.
		$mapped_targets = array_values( $mapping );
		if ( ! array_intersect( array( 'name_recorded', 'surname_recorded', 'forenames' ), $mapped_targets ) ) {
			return array(
				'study_id' => $study_id,
				'job'      => $job_id,
				'msg'      => 'import_no_name_column',
			);
		}

		$job['mapping']  = $mapping;
		$job['defaults'] = array(
			'recordtype'    => isset( $_POST['default_recordtype'] ) ? sanitize_text_field( wp_unslash( $_POST['default_recordtype'] ) ) : '',
			'eventdate'     => isset( $_POST['default_eventdate'] ) ? sanitize_text_field( wp_unslash( $_POST['default_eventdate'] ) ) : '',
			'excel_serials' => ! empty( $_POST['excel_serials'] ),
		);

		// Every import is a record set - the unit of inventory and reversal
		// (core 0.12.0). Created up front so each imported row files under it.
		$study    = APOPST_Studies_Table::get( $study_id );
		$set_name = isset( $_POST['recordset_name'] ) ? sanitize_text_field( wp_unslash( $_POST['recordset_name'] ) ) : '';
		$coverage = isset( $_POST['recordset_coverage'] ) ? sanitize_text_field( wp_unslash( $_POST['recordset_coverage'] ) ) : '';

		$job['recordsetID'] = \AncestorPress\Core\Record_Sets_Table::insert(
			array(
				'gedcom'      => $study->gedcom,
				'name'        => ( '' !== $set_name ) ? $set_name : $job['filename'],
				'recordtype'  => $job['defaults']['recordtype'],
				'coverage'    => $coverage,
				'import_date' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		if ( empty( $job['recordsetID'] ) ) {
			return array(
				'study_id' => $study_id,
				'job'      => $job_id,
				'msg'      => 'import_no_set',
			);
		}
		$job['status']  = 'running';
		$job['created'] = time();
		self::save_job( $job_id, $job );

		// Persist as a named template (free - stored in the core import_maps
		// table, keyed by column heading so the workbook can reorder columns).
		$template_name = isset( $_POST['save_template_as'] ) ? sanitize_text_field( wp_unslash( $_POST['save_template_as'] ) ) : '';
		if ( '' !== $template_name ) {
			$columns = array();
			foreach ( $mapping as $col => $target ) {
				if ( isset( $job['headers'][ $col ] ) ) {
					$columns[ self::norm_header( $job['headers'][ $col ] ) ] = $target;
				}
			}
			\AncestorPress\Core\Import_Maps_Table::save(
				$template_name,
				$columns,
				array(
					'recordtype' => $job['defaults']['recordtype'],
					'eventdate'  => $job['defaults']['eventdate'],
				)
			);
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return array(
			'study_id' => $study_id,
			'job'      => $job_id,
			'msg'      => '',
		);
	}

	/**
	 * AJAX: import the next chunk of rows.
	 *
	 * Nonce + capability checked by the registered ajax handler wrapper.
	 *
	 * @param  string $job_id Job key.
	 * @return array  Progress payload for the JS loop.
	 */
	public static function process_chunk( $job_id ) {
		$job = self::get_job( $job_id );
		if ( ! $job || 'running' !== $job['status'] ) {
			return array( 'error' => __( 'Import job not found or not running.', 'ap-one-place-studies' ) );
		}
		$study = APOPST_Studies_Table::get( (int) $job['study_id'] );
		if ( ! $study ) {
			return array( 'error' => __( 'Study no longer exists.', 'ap-one-place-studies' ) );
		}

		if ( empty( $job['recordsetID'] ) ) {
			return array( 'error' => __( 'This import has no record set to file rows under - start it again.', 'ap-one-place-studies' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a staged CSV.
		$fh = fopen( $job['file'], 'r' );
		if ( ! $fh ) {
			return array( 'error' => __( 'Uploaded file has gone missing - upload it again.', 'ap-one-place-studies' ) );
		}

		fgetcsv( $fh, 0, $job['delimiter'], '"', '\\' ); // Skip header row.
		// Skip already-imported rows. 'offset' counts DATA rows (blank lines are
		// never counted, here or in the processing loop below), so the two
		// definitions agree and a blank line can never shift the resume point.
		$skipped = 0;
		while ( $skipped < $job['offset'] ) {
			$row = fgetcsv( $fh, 0, $job['delimiter'], '"', '\\' );
			if ( false === $row ) {
				break;
			}
			if ( 1 === count( $row ) && null === $row[0] ) {
				continue;
			}
			++$skipped;
		}

		$processed = 0;
		// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- standard fgetcsv idiom.
		while ( $processed < self::CHUNK_ROWS && ( $row = fgetcsv( $fh, 0, $job['delimiter'], '"', '\\' ) ) !== false ) {
			if ( 1 === count( $row ) && null === $row[0] ) {
				continue; // Blank line - not counted as a data row at upload either.
			}
			++$processed;
			$row    = array_map( array( __CLASS__, 'to_utf8' ), $row );
			$result = self::import_row( $study, $job, $row );
			// A row can name several people, so 'imported' counts PEOPLE while
			// 'skipped' counts rows that named nobody.
			if ( $result['created'] > 0 ) {
				$job['imported'] += $result['created'];
				if ( $result['warn'] ) {
					++$job['date_warns'];
				}
			} else {
				++$job['skipped'];
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $fh );

		$job['offset'] += $processed;
		$done           = ( $job['offset'] >= $job['total_rows'] ) || 0 === $processed;

		if ( $done ) {
			$job['status'] = 'done';
			wp_delete_file( $job['file'] );
			self::delete_job( $job_id );
			// Stamp the record set's row-count snapshot now the batch is in.
			if ( ! empty( $job['recordsetID'] ) ) {
				\AncestorPress\Core\Record_Sets_Table::refresh_row_count( $study->gedcom, $job['recordsetID'] );
			}
		} else {
			self::save_job( $job_id, $job );
		}

		return array(
			'done'       => $done,
			'offset'     => $job['offset'],
			'total'      => $job['total_rows'],
			'imported'   => $job['imported'],
			'skipped'    => $job['skipped'],
			'date_warns' => $job['date_warns'],
		);
	}

	/**
	 * Cancel a job: delete the staged file + job record.
	 *
	 * @param  string $job_id Job key.
	 * @return void
	 */
	public static function handle_cancel( $job_id ) {
		$job = self::get_job( $job_id );
		if ( $job && ! empty( $job['file'] ) ) {
			wp_delete_file( $job['file'] );
		}
		self::delete_job( $job_id );
	}

	/**
	 * Import one CSV row through the core occurrence API.
	 *
	 * A record names everyone it names: a baptism entry is the child AND the
	 * parents, a marriage the couple AND the witnesses. Each becomes its own
	 * occurrence carrying its own role, sharing the record's date, place and
	 * citation. They are never merged into one another's name.
	 *
	 * @param  object $study Study row.
	 * @param  array  $job   Job record (mapping + defaults).
	 * @param  array  $row   CSV row values.
	 * @return array{created:int,warn:bool} People created from this row.
	 */
	private static function import_row( $study, $job, $row ) {
		$fields = array();
		foreach ( $job['mapping'] as $col => $target ) {
			$value = isset( $row[ $col ] ) ? trim( (string) $row[ $col ] ) : '';
			if ( '' === $value ) {
				continue;
			}
			$fields[ $target ][] = $value;
		}

		$joined = array();
		foreach ( $fields as $target => $parts ) {
			if ( 'citetext' === $target ) {
				$joined[ $target ] = implode( ', ', $parts );
			} elseif ( 'note' === $target ) {
				$joined[ $target ] = implode( '; ', $parts );
			} elseif ( 'eventdate' === $target || 'recorddate' === $target ) {
				$joined[ $target ] = self::join_date_parts( $parts );
			} else {
				$joined[ $target ] = implode( ' ', $parts );
			}
		}

		// The schedule number does two jobs: it identifies the household and
		// it forms part of the citation.
		if ( isset( $joined['schedule'] ) ) {
			if ( ! isset( $joined['household_ref'] ) ) {
				$joined['household_ref'] = $joined['schedule'];
			}
			$joined['citetext'] = trim(
				( isset( $joined['citetext'] ) ? $joined['citetext'] . ', ' : '' ) . 'sch. ' . $joined['schedule']
			);
		}

		$excel = ! empty( $job['defaults']['excel_serials'] );

		// A quarter column and a year column describe ONE date between them,
		// so their parts are joined before parsing. The stored eventdate stays
		// exactly as the file had it; only the value handed to the parser is
		// rephrased, so that "Dec 1845" is understood as the Oct-Dec quarter
		// rather than the month of December.
		$is_quarter = isset( $joined['eventdate_quarter'] );
		if ( $is_quarter ) {
			$eventdate = self::join_date_parts(
				array_merge(
					isset( $fields['eventdate_quarter'] ) ? $fields['eventdate_quarter'] : array(),
					isset( $fields['eventdate'] ) ? $fields['eventdate'] : array()
				)
			);
		} else {
			$eventdate = isset( $joined['eventdate'] ) ? $joined['eventdate'] : '';
		}
		$recorddate = isset( $joined['recorddate'] ) ? $joined['recorddate'] : '';

		// The source-level date: a census enumeration or an index volume has
		// ONE date for the whole source rather than a date column per row.
		// When a row brings no date of its own the import default applies -
		// stored verbatim like any other as-recorded value. Without any date
		// a record stays off public pages (the privacy rule errs on the side
		// of hiding), which is exactly why this default exists.
		if ( '' === $eventdate && ! empty( $job['defaults']['eventdate'] ) ) {
			$eventdate = (string) $job['defaults']['eventdate'];
		}

		$to_parse = $eventdate;
		if ( $is_quarter ) {
			$hint = self::quarter_hint( $eventdate );
			if ( '' !== $hint ) {
				$to_parse = $hint;
			}
		}
		$event  = \AncestorPress\Core\Dates::analyse( $to_parse, $excel );
		$record = \AncestorPress\Core\Dates::analyse( $recorddate, $excel );

		// Everything below belongs to the RECORD, so every person named in it
		// carries the same values.
		$shared = array(
			'gedcom'               => $study->gedcom,
			'recordsetID'          => $job['recordsetID'],
			'recordtype'           => isset( $joined['recordtype'] ) ? strtolower( $joined['recordtype'] ) : $job['defaults']['recordtype'],
			'eventdate'            => $eventdate,
			'eventdatetr'          => $event['date'],
			'eventdate_precision'  => $event['date'] ? $event['precision'] : null,
			'eventdate_confidence' => $event['date'] ? ( $event['qualified'] ? 'low' : 'high' ) : null,
			'recorddate'           => $recorddate,
			'recorddatetr'         => $record['date'],
			'recorddate_precision' => $record['date'] ? $record['precision'] : null,
			'place_recorded'       => isset( $joined['place_recorded'] ) ? $joined['place_recorded'] : '',
			'household_ref'        => isset( $joined['household_ref'] ) ? $joined['household_ref'] : null,
			'citetext'             => isset( $joined['citetext'] ) ? $joined['citetext'] : '',
			'note'                 => isset( $joined['note'] ) ? $joined['note'] : '',
		);

		$people = array();

		// 1. The subject of the record (the unprefixed name targets). Its own
		// structured as-recorded facts belong to it alone.
		$forenames     = isset( $joined['forenames'] ) ? $joined['forenames'] : '';
		$surname       = isset( $joined['surname_recorded'] ) ? $joined['surname_recorded'] : '';
		$name_recorded = isset( $joined['name_recorded'] ) ? $joined['name_recorded'] : trim( $forenames . ' ' . $surname );
		if ( '' !== $name_recorded ) {
			$people[] = array(
				'name_recorded'       => $name_recorded,
				'forenames'           => $forenames,
				'surname_recorded'    => $surname,
				'role'                => isset( $joined['role'] ) ? $joined['role'] : 'subject',
				'age_recorded'        => isset( $joined['age_recorded'] ) ? $joined['age_recorded'] : null,
				'occupation_recorded' => isset( $joined['occupation_recorded'] ) ? $joined['occupation_recorded'] : null,
				'relation_recorded'   => isset( $joined['relation_recorded'] ) ? $joined['relation_recorded'] : null,
				'condition_recorded'  => isset( $joined['condition_recorded'] ) ? $joined['condition_recorded'] : null,
				'birthplace_recorded' => isset( $joined['birthplace_recorded'] ) ? $joined['birthplace_recorded'] : null,
			);
		}

		// 2. Everyone else the record names.
		foreach ( self::person_slots() as $slot => $conf ) {
			$slot_forenames  = isset( $joined[ $slot . '_forenames' ] ) ? $joined[ $slot . '_forenames' ] : '';
			$slot_surname    = isset( $joined[ $slot . '_surname' ] ) ? $joined[ $slot . '_surname' ] : '';
			$slot_occupation = isset( $joined[ $slot . '_occupation' ] ) ? $joined[ $slot . '_occupation' ] : null;
			$slot_condition  = isset( $joined[ $slot . '_condition' ] ) ? $joined[ $slot . '_condition' ] : null;

			// A repeatable slot takes one person PER COLUMN: two witness
			// columns are two witnesses, never one fused string.
			$names = array();
			if ( ! empty( $conf['repeatable'] ) && isset( $fields[ $slot . '_name' ] ) ) {
				$names = $fields[ $slot . '_name' ];
			} elseif ( isset( $joined[ $slot . '_name' ] ) ) {
				$names = array( $joined[ $slot . '_name' ] );
			} elseif ( '' !== trim( $slot_forenames . ' ' . $slot_surname ) ) {
				$names = array( trim( $slot_forenames . ' ' . $slot_surname ) );
			}

			foreach ( $names as $n ) {
				$n = trim( (string) $n );
				if ( '' === $n ) {
					continue;
				}
				// When the slot supplied its parts, keep them; otherwise the
				// single name column is all we have and stands for both.
				$has_parts = ( '' !== trim( $slot_forenames . ' ' . $slot_surname ) ) && 1 === count( $names );
				$people[]  = array(
					'name_recorded'       => $n,
					'forenames'           => $has_parts ? $slot_forenames : '',
					'surname_recorded'    => $has_parts ? $slot_surname : '',
					'role'                => $conf['role'],
					'age_recorded'        => null,
					'occupation_recorded' => $slot_occupation,
					'relation_recorded'   => null,
					'condition_recorded'  => $slot_condition,
					'birthplace_recorded' => null,
				);
			}
		}

		if ( ! $people ) {
			return array(
				'created' => 0,
				'warn'    => false,
			);
		}

		$created = 0;
		foreach ( $people as $person ) {
			// Spreadsheet names are usually already standardised; when only a
			// single name column exists it serves as both forms.
			$name_std = trim( $person['forenames'] . ' ' . $person['surname_recorded'] );
			if ( '' === $name_std ) {
				$name_std = $person['name_recorded'];
			}
			$data              = array_merge( $shared, $person );
			$data['name_std']  = $name_std;
			$data['metaphone'] = metaphone( $name_std );

			if ( \AncestorPress\Core\Occurrences_Table::insert( $data ) ) {
				++$created;
			}
		}

		$warn = ( '' !== $eventdate && null === $event['date'] )
			|| ( '' !== $recorddate && null === $record['date'] );

		return array(
			'created' => $created,
			'warn'    => $warn,
		);
	}

	/**
	 * Join the parts of a date that arrived in separate columns.
	 *
	 * FreeBMD-style exports split a quarter across two columns ("Sep" +
	 * "1861"), so the parts must be joined. But plenty of transcriptions carry
	 * a quarter column that ALREADY holds the year ("Sep 1861") alongside a
	 * separate year column - joining those blindly produces "Sep 1861 1861",
	 * which is not a date at all and silently loses the record's date. A part
	 * whose year is already present is therefore dropped.
	 *
	 * @since  0.2.0
	 * @param  string[] $parts Column values, in file order.
	 * @return string
	 */
	/**
	 * Rephrase a GRO quarter so the shared date service reads it as a quarter.
	 *
	 * Registration quarters are named after their closing month - "Dec 1845"
	 * is the October-to-December quarter, not December - so the bare string
	 * would otherwise be understood as a single month. This produces the
	 * "Q4 1845" form for the PARSER only; the verbatim value the file supplied
	 * is what gets stored.
	 *
	 * @since  0.2.0
	 * @param  string $value Verbatim quarter value.
	 * @return string Parser-friendly form, or '' when it is not recognisable.
	 */
	private static function quarter_hint( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		// Already an explicit quarter ("Q3 1861", "3Q 1861").
		if ( preg_match( '/\bq\s*[1-4]\b|\b[1-4]\s*q\b/i', $value ) ) {
			return $value;
		}
		$quarters = array(
			'mar' => 'Q1',
			'jun' => 'Q2',
			'sep' => 'Q3',
			'dec' => 'Q4',
		);
		if ( ! preg_match( '/(mar|jun|sep|dec)[a-z]*/i', $value, $m ) ) {
			return '';
		}
		if ( ! preg_match( '/\b(\d{4})\b/', $value, $y ) ) {
			return '';
		}
		return $quarters[ strtolower( $m[1] ) ] . ' ' . $y[1];
	}

	/**
	 * Join the parts of a date that arrived in separate columns.
	 *
	 * FreeBMD-style exports split a quarter across two columns ("Sep" +
	 * "1861"), so the parts must be joined. But plenty of transcriptions carry
	 * a quarter column that ALREADY holds the year ("Sep 1861") alongside a
	 * separate year column - joining those blindly produces "Sep 1861 1861",
	 * which is not a date at all and silently loses the record's date. A part
	 * whose year is already present is therefore dropped.
	 *
	 * @since  0.2.0
	 * @param  string[] $parts Column values, in file order.
	 * @return string
	 */
	private static function join_date_parts( $parts ) {
		$out = '';
		foreach ( $parts as $part ) {
			$part = trim( (string) $part );
			if ( '' === $part ) {
				continue;
			}
			if ( '' === $out ) {
				$out = $part;
				continue;
			}
			// A bare year already accounted for adds nothing.
			if ( preg_match( '/^\d{4}$/', $part ) && false !== strpos( $out, $part ) ) {
				continue;
			}
			$out .= ' ' . $part;
		}
		return $out;
	}

	// ── Job + file plumbing ───────────────────────────────────────────────────

	/**
	 * Private staging directory for uploads, created with its web-access
	 * guards (an index.php so the folder cannot be listed and a .htaccess
	 * denying direct fetches). Every code path that stages an uploaded file
	 * MUST obtain the directory here rather than calling wp_mkdir_p itself,
	 * so the guards can never be skipped by a path that happens to run first.
	 *
	 * @return string|false
	 */
	public static function import_dir() {
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return false;
		}
		$dir = $uploads['basedir'] . '/apopst-imports';
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-time guard file.
			file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-time guard file.
			file_put_contents( $dir . '/.htaccess', "Deny from all\n" );
		}
		return $dir;
	}

	/**
	 * Sniff the delimiter from the first line (comma / semicolon / tab).
	 *
	 * @param  string $file Path.
	 * @return string
	 */
	private static function sniff_delimiter( $file ) {
		$line = '';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- sniffing a staged CSV.
		$fh = fopen( $file, 'r' );
		if ( $fh ) {
			$line = (string) fgets( $fh, 8192 );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $fh );
		}
		$counts = array(
			','  => substr_count( $line, ',' ),
			';'  => substr_count( $line, ';' ),
			"\t" => substr_count( $line, "\t" ),
		);
		arsort( $counts );
		$best = key( $counts );
		return ( $counts[ $best ] > 0 ) ? $best : ',';
	}

	/**
	 * Best-effort UTF-8: leave valid UTF-8 alone, treat anything else as
	 * Windows-1252 (the overwhelmingly common non-UTF-8 spreadsheet export).
	 *
	 * @param  string|null $value Raw value.
	 * @return string
	 */
	public static function to_utf8( $value ) {
		$value = (string) $value;
		if ( '' === $value || 1 === preg_match( '//u', $value ) ) {
			return $value;
		}
		if ( function_exists( 'mb_convert_encoding' ) ) {
			return mb_convert_encoding( $value, 'UTF-8', 'Windows-1252' );
		}
		return wp_check_invalid_utf8( $value, true );
	}

	/**
	 * Job storage (options, non-autoloaded).
	 *
	 * @param  string $job_id Job key.
	 * @return array|null
	 */
	private static function get_job( $job_id ) {
		$job = get_option( 'apopst_import_job_' . $job_id );
		return is_array( $job ) ? $job : null;
	}

	/**
	 * Persist a job record.
	 *
	 * @param  string $job_id Job key.
	 * @param  array  $job    Job record.
	 * @return void
	 */
	private static function save_job( $job_id, $job ) {
		update_option( 'apopst_import_job_' . $job_id, $job, false );
	}

	/**
	 * Remove a job record.
	 *
	 * @param  string $job_id Job key.
	 * @return void
	 */
	private static function delete_job( $job_id ) {
		delete_option( 'apopst_import_job_' . $job_id );
	}
}
