<?php
/**
 * AP One-Place Studies - Occurrences admin (entry + listing).
 *
 * Keyboard-first single-record entry: the form autofocuses the name field,
 * Enter submits, and "sticky" context fields (record type, dates, place,
 * source, household...) carry over to the next entry so a run of entries
 * from one register page needs only the changing fields typed. This is
 * deliberately NOT a bulk grid - Excel/Custodian own bulk entry (spec
 * non-goals); bulk arrival is the CSV importer's job.
 *
 * Every read/write goes through the CORE occurrence API
 * (Occurrences_Table). Verbatim fields are stored as typed and never
 * derived; parsed dates and metaphone are standardised values stored
 * alongside (spec 2.4).
 *
 * @package    APOPST_Place_Studies
 * @subpackage APOPST_Place_Studies/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Occurrences screen renderer + form handlers.
 *
 * @since 0.1.0
 */
class APOPST_Admin_Occurrences {

	/**
	 * Rows per page in the admin listing.
	 */
	const PER_PAGE = 50;

	/**
	 * Suggested record types (datalist - free text remains allowed; the
	 * domain always has one more record type than any fixed list).
	 *
	 * @return string[]
	 */
	public static function record_types() {
		return array(
			'baptism',
			'birth',
			'marriage',
			'death',
			'burial',
			'census',
			'parish register',
			'monumental inscription',
			'probate',
			'will',
			'directory',
			'electoral roll',
			'school',
			'poor law',
			'manorial',
			'tithe',
			'land tax',
			'military',
			'newspaper',
			'court',
			'apprenticeship',
			'other',
		);
	}

	/**
	 * Suggested roles (datalist). Includes the OPS spec 3.1 value-set
	 * extension: householder, member-of-household, witness, informant,
	 * beneficiary.
	 *
	 * @return string[]
	 */
	public static function roles() {
		return array( 'subject', 'householder', 'member-of-household', 'spouse', 'parent', 'child', 'witness', 'informant', 'beneficiary', 'other' );
	}

	/**
	 * Render the Occurrences screen for a study.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	public static function render_page( $study ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only listing filters; mutations go through nonce-checked admin-post handlers.
		$occ_id = isset( $_GET['occ'] ) ? absint( $_GET['occ'] ) : 0;
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;

		$filters = array(
			'search'     => isset( $_GET['occ_s'] ) ? sanitize_text_field( wp_unslash( $_GET['occ_s'] ) ) : '',
			'recordtype' => isset( $_GET['occ_type'] ) ? sanitize_text_field( wp_unslash( $_GET['occ_type'] ) ) : '',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$editing = null;
		if ( $occ_id ) {
			$editing = \AncestorPress\Core\Occurrences_Table::get( $occ_id );
			if ( $editing && $editing->gedcom !== $study->gedcom ) {
				$editing = null; // Not this study's row - never edit across datasets.
			}
		}

		// The entry form renders only for users who may write records; the
		// screen itself is viewable read-only (surface 'records').
		if ( $editing && ! current_user_can( APOPST_Admin::cap( 'records_edit' ) ) ) {
			$editing = null; // May submit new records, may not amend existing ones.
		}
		if ( current_user_can( APOPST_Admin::cap( 'records_write' ) ) ) {
			self::render_entry_form( $study, $editing );
		}
		self::render_list( $study, $filters, $paged );
	}

	/**
	 * The entry/edit form.
	 *
	 * @param  object      $study   Study row.
	 * @param  object|null $editing Occurrence being edited, or null for add.
	 * @return void
	 */
	private static function render_entry_form( $study, $editing ) {
		$is_edit = (bool) $editing;
		$sticky  = $is_edit ? array() : self::get_sticky( $study->id );

		$val = function ( $field, $fallback = '' ) use ( $editing, $sticky ) {
			if ( $editing && isset( $editing->{$field} ) && null !== $editing->{$field} ) {
				return (string) $editing->{$field};
			}
			return isset( $sticky[ $field ] ) ? (string) $sticky[ $field ] : $fallback;
		};

		echo '<h2>' . esc_html( $is_edit ? __( 'Edit record', 'ap-one-place-studies' ) : __( 'Add a record', 'ap-one-place-studies' ) ) . '</h2>';
		if ( ! $is_edit ) {
			echo '<p class="description">' . esc_html__( 'Built for a run of entries from one source: context fields (type, dates, place, source, household) keep their values after each save, the cursor returns to the name field, and Enter saves. Record names, dates and places exactly as written - the original is never altered; sorting and analysis use separately-stored standardised values.', 'ap-one-place-studies' ) . '</p>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="apopst-form apopst-occ-form" id="apopst-occ-form">';
		wp_nonce_field( 'apopst_save_occurrence' );
		echo '<input type="hidden" name="action" value="apopst_save_occurrence">';
		echo '<input type="hidden" name="study_id" value="' . esc_attr( (string) $study->id ) . '">';
		if ( $is_edit ) {
			echo '<input type="hidden" name="occ_id" value="' . esc_attr( (string) $editing->id ) . '">';
		}

		echo '<div class="apopst-occ-grid">';

		// Row 1: the person as recorded.
		echo '<p class="apopst-field apopst-w2"><label for="apopst-occ-name">' . esc_html__( 'Name as recorded *', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-name" name="name_recorded" required value="' . esc_attr( $is_edit ? (string) $editing->name_recorded : '' ) . '">';
		echo '<span class="description">' . esc_html__( 'Exactly as it appears in the source, warts and all.', 'ap-one-place-studies' ) . '</span></p>';

		echo '<p class="apopst-field"><label for="apopst-occ-forenames">' . esc_html__( 'Forenames (standardised)', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-forenames" name="forenames" value="' . esc_attr( $is_edit ? (string) $editing->forenames : '' ) . '"></p>';

		echo '<p class="apopst-field"><label for="apopst-occ-surname">' . esc_html__( 'Surname (standardised)', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-surname" name="surname_recorded" value="' . esc_attr( $val( 'surname_recorded' ) ) . '">';
		echo '<span class="description">' . esc_html__( 'The spelling you file this under.', 'ap-one-place-studies' ) . '</span></p>';

		echo '<p class="apopst-field"><label for="apopst-occ-name-std">' . esc_html__( 'Standardised name', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-name-std" name="name_std" value="' . esc_attr( $is_edit ? (string) $editing->name_std : '' ) . '">';
		echo '<span class="description">' . esc_html__( 'Auto-filled from forenames + surname; edit if needed. Drives sorting and search.', 'ap-one-place-studies' ) . '</span></p>';

		echo '<p class="apopst-field"><label for="apopst-occ-role">' . esc_html__( 'Role', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-role" name="role" list="apopst-roles" value="' . esc_attr( $val( 'role', 'subject' ) ) . '">';
		echo '<datalist id="apopst-roles">';
		foreach ( self::roles() as $r ) {
			echo '<option value="' . esc_attr( $r ) . '"></option>';
		}
		echo '</datalist>';
		echo '<span class="description">' . esc_html__( 'Witnesses and informants are people too - capture them.', 'ap-one-place-studies' ) . '</span></p>';

		// Row 2: the record.
		echo '<p class="apopst-field"><label for="apopst-occ-type">' . esc_html__( 'Record type', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-type" name="recordtype" list="apopst-recordtypes" value="' . esc_attr( $val( 'recordtype' ) ) . '">';
		echo '<datalist id="apopst-recordtypes">';
		foreach ( self::record_types() as $t ) {
			echo '<option value="' . esc_attr( $t ) . '"></option>';
		}
		echo '</datalist></p>';

		echo '<p class="apopst-field"><label for="apopst-occ-eventdate">' . esc_html__( 'Event date (as recorded)', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-eventdate" name="eventdate" value="' . esc_attr( $val( 'eventdate' ) ) . '" placeholder="' . esc_attr__( 'e.g. 4 Mar 1851, Q3 1861, abt 1790', 'ap-one-place-studies' ) . '">';
		echo '<span class="description">' . esc_html__( 'When the event happened. Stored as written; also parsed for sorting where possible.', 'ap-one-place-studies' ) . '</span></p>';

		echo '<p class="apopst-field"><label for="apopst-occ-recorddate">' . esc_html__( 'Record date (as recorded)', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-recorddate" name="recorddate" value="' . esc_attr( $val( 'recorddate' ) ) . '">';
		echo '<span class="description">' . esc_html__( 'When the record was made, if different - a burial register entry vs the death, a census night vs enumeration.', 'ap-one-place-studies' ) . '</span></p>';

		echo '<p class="apopst-field apopst-w2"><label for="apopst-occ-place">' . esc_html__( 'Place as recorded', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-place" name="place_recorded" value="' . esc_attr( $val( 'place_recorded' ) ) . '">';
		echo '<span class="description">' . esc_html__( 'Exactly as written ("High St." stays "High St."). Matching spellings group together; assigning strings to your place hierarchy happens on the Places screen and never rewrites this.', 'ap-one-place-studies' ) . '</span></p>';

		echo '<p class="apopst-field apopst-w2"><label for="apopst-occ-citetext">' . esc_html__( 'Source / citation', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-citetext" name="citetext" value="' . esc_attr( $val( 'citetext' ) ) . '" placeholder="' . esc_attr__( 'e.g. RG12/1234 f.56 p.7 sch.42', 'ap-one-place-studies' ) . '">';
		echo '<span class="description">' . esc_html__( 'Where this was found - enough for someone else to find it again.', 'ap-one-place-studies' ) . '</span></p>';

		echo '<p class="apopst-field"><label for="apopst-occ-quay">' . esc_html__( 'Confidence', 'ap-one-place-studies' ) . '</label>';
		echo '<select id="apopst-occ-quay" name="quay">';
		$quay_labels  = array(
			''  => __( '(unset)', 'ap-one-place-studies' ),
			'0' => __( '0 - unreliable / estimated', 'ap-one-place-studies' ),
			'1' => __( '1 - questionable', 'ap-one-place-studies' ),
			'2' => __( '2 - secondary evidence', 'ap-one-place-studies' ),
			'3' => __( '3 - primary evidence', 'ap-one-place-studies' ),
		);
		$quay_current = $is_edit ? ( null === $editing->quay ? '' : (string) $editing->quay ) : $val( 'quay' );
		foreach ( $quay_labels as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $quay_current, (string) $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';

		// Row 3: what the record says about the person (census and similar).
		// All as-recorded verbatim; each has its own column so it stays
		// queryable (core 0.12.0).
		echo '<p class="apopst-field"><label for="apopst-occ-age">' . esc_html__( 'Age (as recorded)', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-age" name="age_recorded" value="' . esc_attr( $is_edit ? (string) $editing->age_recorded : '' ) . '"></p>';

		echo '<p class="apopst-field"><label for="apopst-occ-occupation">' . esc_html__( 'Occupation (as recorded)', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-occupation" name="occupation_recorded" value="' . esc_attr( $is_edit ? (string) $editing->occupation_recorded : '' ) . '"></p>';

		echo '<p class="apopst-field"><label for="apopst-occ-relation">' . esc_html__( 'Relation to head (as recorded)', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-relation" name="relation_recorded" value="' . esc_attr( $is_edit ? (string) $editing->relation_recorded : '' ) . '"></p>';

		echo '<p class="apopst-field"><label for="apopst-occ-condition">' . esc_html__( 'Condition (as recorded)', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-condition" name="condition_recorded" value="' . esc_attr( $is_edit ? (string) $editing->condition_recorded : '' ) . '" placeholder="' . esc_attr__( 'e.g. Mar, Unm, Widow', 'ap-one-place-studies' ) . '"></p>';

		echo '<p class="apopst-field"><label for="apopst-occ-birthplace">' . esc_html__( 'Birthplace (as recorded)', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-birthplace" name="birthplace_recorded" value="' . esc_attr( $is_edit ? (string) $editing->birthplace_recorded : '' ) . '"></p>';

		echo '<p class="apopst-field"><label for="apopst-occ-household">' . esc_html__( 'Household reference', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-household" name="household_ref" value="' . esc_attr( $val( 'household_ref' ) ) . '" placeholder="' . esc_attr__( 'e.g. schedule 42', 'ap-one-place-studies' ) . '">';
		echo '<span class="description">' . esc_html__( 'The same reference on each member groups a census household. Sticks between entries while you work through one household.', 'ap-one-place-studies' ) . '</span></p>';

		echo '<p class="apopst-field"><label for="apopst-occ-note">' . esc_html__( 'Note', 'ap-one-place-studies' ) . '</label>';
		echo '<input type="text" id="apopst-occ-note" name="note" value="' . esc_attr( $is_edit ? (string) $editing->note : '' ) . '"></p>';

		echo '<p class="apopst-field"><label><input type="checkbox" name="private" value="1"' . checked( $is_edit ? (int) $editing->private : 0, 1, false ) . '> ' . esc_html__( 'Private (never shown on public pages)', 'ap-one-place-studies' ) . '</label></p>';

		echo '</div>';

		submit_button( $is_edit ? __( 'Save record', 'ap-one-place-studies' ) : __( 'Add record (Enter)', 'ap-one-place-studies' ), 'primary', 'submit', false );
		if ( $is_edit ) {
			$cancel = admin_url( 'admin.php?page=apopst-occurrences' );
			echo ' <a href="' . esc_url( $cancel ) . '" class="button">' . esc_html__( 'Cancel edit', 'ap-one-place-studies' ) . '</a>';
		}
		echo '</form>';
	}

	/**
	 * The paginated listing with filters.
	 *
	 * @param  object $study   Study row.
	 * @param  array  $filters search/recordtype.
	 * @param  int    $paged   Page number (1-based).
	 * @return void
	 */
	private static function render_list( $study, $filters, $paged ) {
		$args = array( 'include_private' => true );
		if ( '' !== $filters['search'] ) {
			$args['search'] = $filters['search'];
		}
		if ( '' !== $filters['recordtype'] ) {
			$args['recordtype'] = $filters['recordtype'];
		}

		$total = \AncestorPress\Core\Occurrences_Table::count_by_tree( $study->gedcom, $args );
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$paged = min( $paged, $pages );

		$rows = \AncestorPress\Core\Occurrences_Table::get_by_tree(
			$study->gedcom,
			$args + array(
				'orderby' => 'id',
				'order'   => 'DESC',
				'limit'   => self::PER_PAGE,
				'offset'  => ( $paged - 1 ) * self::PER_PAGE,
			)
		);

		echo '<hr><h2>' . esc_html__( 'Records', 'ap-one-place-studies' ) . ' <span class="apopst-count">(' . esc_html( number_format_i18n( $total ) ) . ')</span></h2>';

		// Filter bar (GET back to the same screen).
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="apopst-filters">';
		echo '<input type="hidden" name="page" value="apopst-occurrences">';
		echo '<input type="search" name="occ_s" placeholder="' . esc_attr__( 'Search names...', 'ap-one-place-studies' ) . '" value="' . esc_attr( $filters['search'] ) . '"> ';
		echo '<select name="occ_type"><option value="">' . esc_html__( 'All record types', 'ap-one-place-studies' ) . '</option>';
		foreach ( \AncestorPress\Core\Occurrences_Table::record_types( $study->gedcom ) as $t ) {
			echo '<option value="' . esc_attr( $t ) . '"' . selected( $filters['recordtype'], $t, false ) . '>' . esc_html( $t ) . '</option>';
		}
		echo '</select> ';
		submit_button( __( 'Filter', 'ap-one-place-studies' ), 'secondary', '', false );
		echo '</form>';

		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'No records yet. Add the first one above, or bring a spreadsheet in via the Import screen.', 'ap-one-place-studies' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped apopst-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Name as recorded', 'ap-one-place-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Standardised', 'ap-one-place-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Type', 'ap-one-place-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Event date', 'ap-one-place-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Place as recorded', 'ap-one-place-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Role', 'ap-one-place-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Source', 'ap-one-place-studies' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';

		$base       = admin_url( 'admin.php?page=apopst-occurrences' );
		$can_write  = current_user_can( APOPST_Admin::cap( 'records_write' ) );
		$can_delete = current_user_can( APOPST_Admin::cap( 'records_delete' ) );
		foreach ( $rows as $o ) {
			$edit_url   = $base . '&occ=' . (int) $o->id;
			$delete_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=apopst_delete_occurrence&occ_id=' . (int) $o->id . '&study_id=' . (int) $study->id ),
				'apopst_delete_occurrence_' . (int) $o->id
			);
			echo '<tr>';
			echo '<td><strong>' . esc_html( $o->name_recorded ) . '</strong>' . ( $o->private ? ' <span class="apopst-badge">' . esc_html__( 'private', 'ap-one-place-studies' ) . '</span>' : '' ) . '</td>';
			echo '<td>' . esc_html( (string) $o->name_std ) . '</td>';
			echo '<td>' . esc_html( (string) $o->recordtype ) . '</td>';
			echo '<td title="' . esc_attr( (string) $o->eventdatetr ) . '">' . esc_html( (string) $o->eventdate ) . '</td>';
			echo '<td>' . esc_html( (string) $o->place_recorded ) . '</td>';
			echo '<td>' . esc_html( (string) $o->role ) . '</td>';
			echo '<td>' . esc_html( wp_html_excerpt( (string) $o->citetext, 40, '…' ) ) . '</td>';
			echo '<td class="apopst-row-actions">';
			if ( $can_write ) {
				echo '<a href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'ap-one-place-studies' ) . '</a>';
			}
			if ( $can_delete ) {
				echo ( $can_write ? ' | ' : '' ) . '<a href="' . esc_url( $delete_url ) . '" class="apopst-delete-link" onclick="return confirm(\'' . esc_js( __( 'Delete this record permanently?', 'ap-one-place-studies' ) ) . '\');">' . esc_html__( 'Delete', 'ap-one-place-studies' ) . '</a>';
			}
			echo '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		// Pagination.
		if ( $pages > 1 ) {
			$filter_qs = http_build_query(
				array_filter(
					array(
						'occ_s'    => $filters['search'],
						'occ_type' => $filters['recordtype'],
					)
				)
			);
			echo '<div class="tablenav"><div class="tablenav-pages"><span class="pagination-links">';
			for ( $p = 1; $p <= $pages; $p++ ) {
				$url = $base . '&paged=' . $p . ( $filter_qs ? '&' . $filter_qs : '' );
				if ( $p === $paged ) {
					echo '<span class="tablenav-pages-navspan button disabled">' . esc_html( (string) $p ) . '</span> ';
				} elseif ( $p <= 2 || $p > $pages - 2 || abs( $p - $paged ) <= 2 ) {
					echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html( (string) $p ) . '</a> ';
				} elseif ( 3 === $p || $p === $pages - 2 ) {
					echo '<span class="tablenav-pages-navspan">…</span> ';
				}
			}
			echo '</span></div></div>';
		}
	}

	// ── Handlers (called from APOPST_Admin-registered admin-post actions) ──────

	/**
	 * The occurrence fields this screen accepts, all free text.
	 *
	 * Shared by the form reader and save_occurrence()'s input contract, so
	 * the screen and the MCP write abilities can never drift apart over
	 * which fields are editable.
	 *
	 * @since 1.2
	 * @var string[]
	 */
	const INPUT_FIELDS = array(
		'name_recorded',
		'forenames',
		'surname_recorded',
		'name_std',
		'recordtype',
		'role',
		'eventdate',
		'recorddate',
		'place_recorded',
		'household_ref',
		'age_recorded',
		'occupation_recorded',
		'relation_recorded',
		'condition_recorded',
		'birthplace_recorded',
		'citetext',
		'quay',
		'note',
	);

	/**
	 * Read the posted form and hand it to the single save path.
	 *
	 * This method owns the REQUEST only. Every rule about what a valid
	 * occurrence is lives in save_occurrence(), which the MCP write
	 * abilities also call - so a record added by the owner's AI gets the
	 * identical validation, date analysis, record-set filing and
	 * presave/saved filters as one typed into this screen. There is
	 * deliberately no second write path.
	 *
	 * @return array { study_id: int, msg: string } redirect hints.
	 */
	public static function handle_save() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- capability + nonce verified by the calling admin-post handler.
		$study_id = isset( $_POST['study_id'] ) ? absint( $_POST['study_id'] ) : 0;
		$input    = array( 'occ_id' => isset( $_POST['occ_id'] ) ? absint( $_POST['occ_id'] ) : 0 );
		foreach ( self::INPUT_FIELDS as $field ) {
			if ( isset( $_POST[ $field ] ) ) {
				$input[ $field ] = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
			}
		}
		// A checkbox absent from the post is an unticked box on this screen,
		// so the flag is always sent - never left to the save path's default.
		$input['private'] = empty( $_POST['private'] ) ? 0 : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$study = $study_id ? APOPST_Studies_Table::get( $study_id ) : null;
		if ( ! $study ) {
			return array(
				'study_id' => 0,
				'msg'      => 'error',
			);
		}

		$result = self::save_occurrence( $input, $study );

		return array(
			'study_id' => $study_id,
			// The screen reports one generic failure; save_occurrence()'s
			// WP_Error carries the reason for callers that can show it.
			'msg'      => is_wp_error( $result ) ? 'error' : $result['msg'],
		);
	}

	/**
	 * Insert or update an occurrence via the core API. THE single write path
	 * for a hand-entered record, called by this screen's form handler and by
	 * the Pro MCP write abilities.
	 *
	 * Supplying `occ_id` amends that record; omitting it creates a new one
	 * filed under the dataset's manual record set. Only the keys present in
	 * $input are read, so a caller amending one field need not resend the
	 * rest - EXCEPT that a new record always needs `name_recorded`, and an
	 * amendment rewrites every field from the values given (the screen posts
	 * the whole form, which is what that behaviour is built for).
	 *
	 * @since  1.2
	 * @param  array  $input Field => value, keys from INPUT_FIELDS plus
	 *                       `occ_id` (int) and `private` (0|1).
	 * @param  object $study Study row, already resolved by the caller.
	 * @return array|WP_Error { msg, row_id, data, inserted } or the reason.
	 */
	public static function save_occurrence( $input, $study ) {
		$input = is_array( $input ) ? $input : array();
		if ( ! $study || empty( $study->gedcom ) ) {
			return new WP_Error( 'apopst_no_study', __( 'This site has no one-place study yet.', 'ap-one-place-studies' ) );
		}

		$occ_id = isset( $input['occ_id'] ) ? absint( $input['occ_id'] ) : 0;
		$text   = static function ( $key ) use ( $input ) {
			return isset( $input[ $key ] ) ? sanitize_text_field( (string) $input[ $key ] ) : '';
		};

		$name_recorded = $text( 'name_recorded' );
		if ( '' === $name_recorded ) {
			return new WP_Error( 'apopst_no_name', __( 'A record needs the name exactly as it is written in the source.', 'ap-one-place-studies' ) );
		}

		$forenames = $text( 'forenames' );
		$surname   = $text( 'surname_recorded' );
		$name_std  = $text( 'name_std' );
		if ( '' === $name_std ) {
			$name_std = trim( $forenames . ' ' . $surname );
		}

		$eventdate  = $text( 'eventdate' );
		$recorddate = $text( 'recorddate' );
		$quay_raw   = $text( 'quay' );
		$event      = \AncestorPress\Core\Dates::analyse( $eventdate );
		$record     = \AncestorPress\Core\Dates::analyse( $recorddate );

		$data = array(
			'name_recorded'        => $name_recorded,
			'name_std'             => $name_std,
			'surname_recorded'     => $surname,
			'forenames'            => $forenames,
			'recordtype'           => $text( 'recordtype' ),
			'role'                 => $text( 'role' ) ? $text( 'role' ) : 'subject',
			'eventdate'            => $eventdate,
			'eventdatetr'          => $event['date'],
			'eventdate_precision'  => $event['date'] ? $event['precision'] : null,
			'eventdate_confidence' => $event['date'] ? ( $event['qualified'] ? 'low' : 'high' ) : null,
			'recorddate'           => $recorddate,
			'recorddatetr'         => $record['date'],
			'recorddate_precision' => $record['date'] ? $record['precision'] : null,
			'place_recorded'       => $text( 'place_recorded' ),
			'household_ref'        => $text( 'household_ref' ),
			'age_recorded'         => $text( 'age_recorded' ),
			'occupation_recorded'  => $text( 'occupation_recorded' ),
			'relation_recorded'    => $text( 'relation_recorded' ),
			'condition_recorded'   => $text( 'condition_recorded' ),
			'birthplace_recorded'  => $text( 'birthplace_recorded' ),
			'citetext'             => $text( 'citetext' ),
			'quay'                 => ( '' === $quay_raw ) ? null : max( 0, min( 3, (int) $quay_raw ) ),
			'private'              => empty( $input['private'] ) ? 0 : 1,
			'note'                 => $text( 'note' ),
			'metaphone'            => $name_std ? metaphone( $name_std ) : '',
		);

		if ( $occ_id ) {
			// Amending an existing record is a separate permission from
			// submitting a new one (surface 'records_edit').
			if ( ! current_user_can( APOPST_Admin::cap( 'records_edit' ) ) ) {
				return new WP_Error( 'apopst_cannot_edit', __( 'You do not have permission to amend an existing record in this study.', 'ap-one-place-studies' ) );
			}
			$existing = \AncestorPress\Core\Occurrences_Table::get( $occ_id );
			if ( ! $existing || $existing->gedcom !== $study->gedcom ) {
				return new WP_Error( 'apopst_not_found', __( 'No record with that id belongs to this study.', 'ap-one-place-studies' ) );
			}
			$ok       = \AncestorPress\Core\Occurrences_Table::update( $occ_id, $data );
			$inserted = false;
			$row_id   = $occ_id;
		} else {
			// Hand-entered rows file under the dataset's manual record set. No
			// set, no row: a record is never filed against a key to nothing.
			$manual = \AncestorPress\Core\Record_Sets_Table::ensure_manual( $study->gedcom );
			if ( false === $manual ) {
				return new WP_Error( 'apopst_no_record_set', __( 'The manual record set could not be prepared, so nothing was saved.', 'ap-one-place-studies' ) );
			}
			$data['gedcom']      = $study->gedcom;
			$data['recordsetID'] = $manual;

			/**
			 * Filters a hand-entered occurrence before it is inserted.
			 *
			 * An extension point for editorial workflows. Unfiltered, the data
			 * passes through unchanged.
			 *
			 * @since 0.2.0
			 * @param array  $data  Occurrence data about to be inserted.
			 * @param object $study Study row.
			 */
			$data = apply_filters( 'apopst_occurrence_presave', $data, $study );

			$ok = \AncestorPress\Core\Occurrences_Table::insert( $data );
			self::set_sticky( $study->id, $data );
			$inserted = true;
			$row_id   = (int) $ok;
			if ( false !== $ok ) {
				\AncestorPress\Core\Record_Sets_Table::refresh_row_count( $study->gedcom, $data['recordsetID'] );

				/**
				 * Fires after a hand-entered occurrence is inserted.
				 *
				 * @since 0.2.0
				 * @param int    $ok    New occurrence row id.
				 * @param array  $data  The inserted data.
				 * @param object $study Study row.
				 */
				do_action( 'apopst_occurrence_saved', (int) $ok, $data, $study );
			}
		}

		if ( false === $ok ) {
			return new WP_Error( 'apopst_save_failed', __( 'The record could not be saved.', 'ap-one-place-studies' ) );
		}

		// Warn (not fail) when a non-empty date couldn't be indexed.
		$date_warn = ( '' !== $eventdate && null === $data['eventdatetr'] )
			|| ( '' !== $recorddate && null === $data['recorddatetr'] );

		return array(
			'msg'      => $date_warn ? 'occ_saved_date_warn' : 'occ_saved',
			'row_id'   => $row_id,
			'data'     => $data,
			'inserted' => $inserted,
		);
	}

	/**
	 * Delete an occurrence (scoped to the study's dataset).
	 *
	 * @param  int $occ_id   Occurrence row id.
	 * @param  int $study_id Study row id.
	 * @return string Redirect msg key.
	 */
	public static function handle_delete( $occ_id, $study_id ) {
		$study = $study_id ? APOPST_Studies_Table::get( $study_id ) : null;
		$occ   = $occ_id ? \AncestorPress\Core\Occurrences_Table::get( $occ_id ) : null;
		if ( ! $study || ! $occ || $occ->gedcom !== $study->gedcom ) {
			return 'error';
		}
		if ( false === \AncestorPress\Core\Occurrences_Table::delete( $occ_id ) ) {
			return 'error';
		}
		if ( ! empty( $occ->recordsetID ) ) {
			\AncestorPress\Core\Record_Sets_Table::refresh_row_count( $study->gedcom, $occ->recordsetID );
		}

		/**
		 * Fires after an occurrence has been deleted from the study.
		 *
		 * @since 1.0
		 * @param object $occ   The deleted occurrence row (as it was).
		 * @param object $study Study row.
		 */
		do_action( 'apopst_occurrence_deleted', $occ, $study );
		return 'occ_deleted';
	}

	// ── Sticky context fields (per user, per study) ──────────────────────────

	/**
	 * Fields carried over to the next entry.
	 *
	 * @var string[]
	 */
	const STICKY_FIELDS = array( 'surname_recorded', 'recordtype', 'role', 'eventdate', 'recorddate', 'place_recorded', 'household_ref', 'citetext', 'quay' );

	/**
	 * Read the current user's sticky values for a study.
	 *
	 * @param  int $study_id Study row id.
	 * @return array
	 */
	private static function get_sticky( $study_id ) {
		$all = get_user_meta( get_current_user_id(), 'apopst_sticky_entry', true );
		return ( is_array( $all ) && isset( $all[ $study_id ] ) && is_array( $all[ $study_id ] ) ) ? $all[ $study_id ] : array();
	}

	/**
	 * Store sticky values after an insert.
	 *
	 * @param  int   $study_id Study row id.
	 * @param  array $data     Saved occurrence data.
	 * @return void
	 */
	private static function set_sticky( $study_id, $data ) {
		$all = get_user_meta( get_current_user_id(), 'apopst_sticky_entry', true );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		$sticky = array();
		foreach ( self::STICKY_FIELDS as $f ) {
			if ( isset( $data[ $f ] ) && null !== $data[ $f ] ) {
				$sticky[ $f ] = (string) $data[ $f ];
			}
		}
		$all[ $study_id ] = $sticky;
		update_user_meta( get_current_user_id(), 'apopst_sticky_entry', $all );
	}
}
