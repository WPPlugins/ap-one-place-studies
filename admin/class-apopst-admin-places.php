<?php
/**
 * AP One-Place Studies - Places admin (the hierarchy manager).
 *
 * The study's place hierarchy: study place > street/area > property (OPS
 * spec 3.2). Places are CORE rows (Places_Table); buildings and
 * properties are place rows of type property - occupancy over time is a
 * query over occurrences at that place, not a subsystem. Verbatim occurrence
 * place strings are ASSIGNED to hierarchy rows (placeID) and never
 * rewritten.
 *
 * @package    APOPST_Place_Studies
 * @subpackage APOPST_Place_Studies/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Places screen renderer + form handlers.
 *
 * @since 0.1.0
 */
class APOPST_Admin_Places {

	/**
	 * Place types offered below the root (the root types live in
	 * APOPST_Admin::ROOT_PLACE_TYPES).
	 *
	 * @return string[]
	 */
	public static function child_place_types() {
		return array( 'street', 'area', 'property', 'institution', 'cemetery', 'church', 'school', 'inn', 'farm', 'mill', 'other' );
	}

	/**
	 * Render the Places screen.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	public static function render_page( $study ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view routing.
		$editing_id = isset( $_GET['place'] ) ? absint( $_GET['place'] ) : 0;
		$editing    = $editing_id ? \AncestorPress\Core\Places_Table::get( $editing_id ) : null;
		if ( $editing && $editing->gedcom !== $study->gedcom ) {
			$editing = null;
		}

		// Forms render only for users who may edit places; the hierarchy
		// itself is viewable read-only (surface 'places').
		$can_write = current_user_can( APOPST_Admin::cap( 'places_write' ) );
		if ( $can_write && $editing ) {
			self::render_edit_form( $study, $editing );
		} elseif ( $can_write ) {
			self::render_add_form( $study );
		} else {
			echo '<h2>' . esc_html__( 'Places', 'ap-one-place-studies' ) . '</h2>';
		}
		self::render_tree( $study );
		if ( $can_write ) {
			self::render_unassigned( $study );
		}
	}

	/**
	 * The place list as an indented hierarchy.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	private static function render_tree( $study ) {
		$places = \AncestorPress\Core\Places_Table::get_by_tree( $study->gedcom );
		if ( empty( $places ) ) {
			return;
		}

		// Index children by parent for a two-pass indented render (the
		// hierarchy is one root + up to two levels in practice).
		$by_parent = array();
		foreach ( $places as $p ) {
			$by_parent[ (int) $p->parent_id ][] = $p;
		}

		echo '<hr><h3>' . esc_html__( 'Place hierarchy', 'ap-one-place-studies' ) . '</h3>';
		echo '<table class="widefat striped apopst-table" style="max-width:900px"><thead><tr>';
		echo '<th>' . esc_html__( 'Place', 'ap-one-place-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Type', 'ap-one-place-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Records', 'ap-one-place-studies' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';
		self::render_branch( $study, $by_parent, 0, 0 );
		echo '</tbody></table>';
	}

	/**
	 * Render one level of the hierarchy (recursive, depth-capped).
	 *
	 * @param  object $study     Study row.
	 * @param  array  $by_parent Children indexed by parent id.
	 * @param  int    $parent_id Parent id (0 = roots).
	 * @param  int    $depth     Current depth.
	 * @return void
	 */
	private static function render_branch( $study, $by_parent, $parent_id, $depth ) {
		if ( $depth > 5 || empty( $by_parent[ $parent_id ] ) ) {
			return;
		}
		foreach ( $by_parent[ $parent_id ] as $p ) {
			$count = \AncestorPress\Core\Occurrences_Table::count_by_tree(
				$study->gedcom,
				array(
					'placeID'         => (string) $p->id,
					'include_private' => true,
				)
			);
			$edit  = admin_url( 'admin.php?page=apopst-places&place=' . (int) $p->id );
			echo '<tr>';
			echo '<td>' . esc_html( str_repeat( '— ', $depth ) ) . '<strong>' . esc_html( (string) $p->place ) . '</strong></td>';
			echo '<td>' . esc_html( (string) $p->place_type ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( $count ) ) . '</td>';
			echo '<td class="apopst-row-actions"><a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'ap-one-place-studies' ) . '</a></td>';
			echo '</tr>';
			self::render_branch( $study, $by_parent, (int) $p->id, $depth + 1 );
		}
	}

	/**
	 * Add-place form.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	private static function render_add_form( $study ) {
		echo '<h2>' . esc_html__( 'Places', 'ap-one-place-studies' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Build the study\'s place hierarchy: the study place at the top, streets and areas beneath it, individual properties beneath those. A building\'s history page is its occurrence listing - add the building here, assign its record strings below, and its occupancy over time follows automatically.', 'ap-one-place-studies' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="apopst-form">';
		wp_nonce_field( 'apopst_save_place' );
		echo '<input type="hidden" name="action" value="apopst_save_place">';
		echo '<input type="hidden" name="study_id" value="' . esc_attr( (string) $study->id ) . '">';

		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="apopst-place-name">' . esc_html__( 'Place name', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<input type="text" id="apopst-place-name" name="place" class="regular-text" required placeholder="' . esc_attr__( 'e.g. High Street, or The Old Rectory', 'ap-one-place-studies' ) . '"></td></tr>';

		echo '<tr><th scope="row"><label for="apopst-place-type">' . esc_html__( 'Type', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<select id="apopst-place-type" name="place_type">';
		foreach ( self::child_place_types() as $type ) {
			echo '<option value="' . esc_attr( $type ) . '">' . esc_html( ucfirst( $type ) ) . '</option>';
		}
		echo '</select></td></tr>';

		echo '<tr><th scope="row"><label for="apopst-place-parent">' . esc_html__( 'Within', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<select id="apopst-place-parent" name="parent_id">';
		foreach ( \AncestorPress\Core\Places_Table::get_by_tree( $study->gedcom ) as $p ) {
			$sel = ( (string) $p->id === (string) $study->placeID ) ? ' selected' : '';
			echo '<option value="' . esc_attr( (string) $p->id ) . '"' . esc_attr( $sel ) . '>' . esc_html( (string) $p->place ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '</table>';

		submit_button( __( 'Add place', 'ap-one-place-studies' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Edit-place form (meta reachable through the core 0.16.0 hierarchy API).
	 *
	 * @param  object $study Study row.
	 * @param  object $place Place row.
	 * @return void
	 */
	private static function render_edit_form( $study, $place ) {
		echo '<h2>' . sprintf(
			/* translators: %s: place name. */
			esc_html__( 'Edit place: %s', 'ap-one-place-studies' ),
			esc_html( (string) $place->place )
		) . '</h2>';
		echo '<p class="description">' . esc_html__( 'The place NAME is fixed (occurrence strings are assigned to it; renaming belongs to a future merge tool). Everything else here is editable.', 'ap-one-place-studies' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="apopst-form">';
		wp_nonce_field( 'apopst_save_place' );
		echo '<input type="hidden" name="action" value="apopst_save_place">';
		echo '<input type="hidden" name="study_id" value="' . esc_attr( (string) $study->id ) . '">';
		echo '<input type="hidden" name="place_id" value="' . esc_attr( (string) $place->id ) . '">';

		echo '<table class="form-table" role="presentation">';

		$is_root = ( (string) $place->id === (string) $study->placeID );
		echo '<tr><th scope="row"><label for="apopst-place-type">' . esc_html__( 'Type', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<select id="apopst-place-type" name="place_type">';
		$types = $is_root ? APOPST_Admin::ROOT_PLACE_TYPES : self::child_place_types();
		if ( $place->place_type && ! in_array( $place->place_type, $types, true ) ) {
			$types[] = $place->place_type;
		}
		foreach ( $types as $type ) {
			echo '<option value="' . esc_attr( $type ) . '"' . selected( (string) $place->place_type, $type, false ) . '>' . esc_html( ucfirst( $type ) ) . '</option>';
		}
		echo '</select></td></tr>';

		if ( ! $is_root ) {
			echo '<tr><th scope="row"><label for="apopst-place-parent">' . esc_html__( 'Within', 'ap-one-place-studies' ) . '</label></th><td>';
			echo '<select id="apopst-place-parent" name="parent_id">';
			foreach ( \AncestorPress\Core\Places_Table::get_by_tree( $study->gedcom ) as $p ) {
				if ( (int) $p->id === (int) $place->id ) {
					continue;
				}
				echo '<option value="' . esc_attr( (string) $p->id ) . '"' . selected( (int) $place->parent_id, (int) $p->id, false ) . '>' . esc_html( (string) $p->place ) . '</option>';
			}
			echo '</select></td></tr>';
		}

		echo '<tr><th scope="row"><label for="apopst-place-boundary">' . esc_html__( 'Boundary notes', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<textarea id="apopst-place-boundary" name="boundary_notes" class="large-text" rows="2">' . esc_textarea( (string) $place->boundary_notes ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Where this place starts and stops - parish boundary changes, renumbered streets, demolished rows.', 'ap-one-place-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="apopst-place-mapurl">' . esc_html__( 'External map link', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<input type="url" id="apopst-place-mapurl" name="external_map_url" class="regular-text" value="' . esc_attr( (string) $place->external_map_url ) . '" placeholder="https://">';
		echo '<p class="description">' . esc_html__( 'A Google My Maps, NLS historic layer or OpenStreetMap link for this place. Shown on its public page.', 'ap-one-place-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="apopst-place-notes">' . esc_html__( 'Notes', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<textarea id="apopst-place-notes" name="notes" class="large-text" rows="3">' . esc_textarea( (string) $place->notes ) . '</textarea></td></tr>';
		echo '</table>';

		submit_button( __( 'Save place', 'ap-one-place-studies' ), 'primary', 'submit', false );
		echo ' <a href="' . esc_url( admin_url( 'admin.php?page=apopst-places' ) ) . '" class="button">' . esc_html__( 'Back to places', 'ap-one-place-studies' ) . '</a>';
		echo '</form>';
	}

	/**
	 * Unassigned verbatim place strings, each assignable to a hierarchy row.
	 *
	 * Assignment sets ONLY placeID on the matching occurrences
	 * (\AncestorPress\Core\Occurrences_Table::assign_place) - the verbatim string is never
	 * touched.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	private static function render_unassigned( $study ) {
		$groups     = \AncestorPress\Core\Occurrences_Table::counts_by_place(
			$study->gedcom,
			array(
				'include_private' => true,
				'limit'           => 200,
			)
		);
		$unassigned = array();
		foreach ( $groups as $g ) {
			if ( '' === (string) $g->placeID && '' !== trim( (string) $g->place_recorded ) ) {
				$unassigned[] = $g;
			}
		}
		if ( empty( $unassigned ) ) {
			return;
		}

		$places = \AncestorPress\Core\Places_Table::get_by_tree( $study->gedcom );

		echo '<hr><h3>' . esc_html__( 'Place strings not yet assigned', 'ap-one-place-studies' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'These spellings appear in your records but are not yet pointed at a place in the hierarchy. Assigning never changes the recorded string - it only says which place the string refers to, so the place pages can list the right records.', 'ap-one-place-studies' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'apopst_assign_places' );
		echo '<input type="hidden" name="action" value="apopst_assign_places">';
		echo '<input type="hidden" name="study_id" value="' . esc_attr( (string) $study->id ) . '">';

		echo '<table class="widefat striped apopst-table" style="max-width:900px"><thead><tr>';
		echo '<th>' . esc_html__( 'As recorded', 'ap-one-place-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Records', 'ap-one-place-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Refers to', 'ap-one-place-studies' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $unassigned as $i => $g ) {
			echo '<tr>';
			echo '<td><strong>' . esc_html( (string) $g->place_recorded ) . '</strong>';
			echo '<input type="hidden" name="assign[' . esc_attr( (string) $i ) . '][string]" value="' . esc_attr( (string) $g->place_recorded ) . '"></td>';
			echo '<td>' . esc_html( number_format_i18n( (int) $g->total ) ) . '</td>';
			echo '<td><select name="assign[' . esc_attr( (string) $i ) . '][place]">';
			echo '<option value="">' . esc_html__( '— Leave for now —', 'ap-one-place-studies' ) . '</option>';
			foreach ( $places as $p ) {
				echo '<option value="' . esc_attr( (string) $p->id ) . '">' . esc_html( (string) $p->place ) . '</option>';
			}
			echo '</select></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		submit_button( __( 'Assign selected', 'ap-one-place-studies' ), 'secondary' );
		echo '</form>';
	}

	// ── Handlers (called from APOPST_Admin-registered admin-post actions) ──────

	/**
	 * Read the posted form and hand it to the single save path.
	 *
	 * Request handling only; every rule about a valid place lives in
	 * save_place(), which the Pro MCP write abilities also call.
	 *
	 * @return string Redirect msg key.
	 */
	public static function handle_save() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- capability + nonce verified by the calling admin-post handler.
		$study_id = isset( $_POST['study_id'] ) ? absint( $_POST['study_id'] ) : 0;
		$input    = array( 'place_id' => isset( $_POST['place_id'] ) ? absint( $_POST['place_id'] ) : 0 );

		if ( isset( $_POST['place'] ) ) {
			$input['place'] = sanitize_text_field( wp_unslash( $_POST['place'] ) );
		}
		if ( isset( $_POST['place_type'] ) ) {
			$input['place_type'] = sanitize_key( wp_unslash( $_POST['place_type'] ) );
		}
		if ( isset( $_POST['parent_id'] ) ) {
			$input['parent_id'] = absint( $_POST['parent_id'] );
		}
		if ( isset( $_POST['boundary_notes'] ) ) {
			$input['boundary_notes'] = sanitize_textarea_field( wp_unslash( $_POST['boundary_notes'] ) );
		}
		if ( isset( $_POST['external_map_url'] ) ) {
			$input['external_map_url'] = esc_url_raw( wp_unslash( $_POST['external_map_url'] ) );
		}
		if ( isset( $_POST['notes'] ) ) {
			$input['notes'] = sanitize_textarea_field( wp_unslash( $_POST['notes'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$study  = $study_id ? APOPST_Studies_Table::get( $study_id ) : null;
		$result = self::save_place( $input, $study );
		return is_wp_error( $result ) ? 'error' : 'place_saved';
	}

	/**
	 * Add a place, or save an existing place's meta. THE single write path
	 * for the place hierarchy, called by this screen's form handler and by
	 * the Pro MCP write abilities.
	 *
	 * Supplying `place_id` edits that place; omitting it creates a new
	 * hierarchy node (which needs `place`). Only the keys present in $input
	 * are written, so an amendment of one field leaves the rest alone.
	 *
	 * @since  1.2
	 * @param  array       $input place_id, place, place_type, parent_id,
	 *                            boundary_notes, external_map_url, notes.
	 * @param  object|null $study Study row.
	 * @return int|WP_Error The place row id, or the reason it failed.
	 */
	public static function save_place( $input, $study ) {
		$input = is_array( $input ) ? $input : array();
		if ( ! $study || empty( $study->gedcom ) ) {
			return new WP_Error( 'apopst_no_study', __( 'This site has no one-place study yet.', 'ap-one-place-studies' ) );
		}

		$place_id = isset( $input['place_id'] ) ? absint( $input['place_id'] ) : 0;

		$meta = array();
		foreach ( array( 'place_type', 'parent_id', 'boundary_notes', 'external_map_url', 'notes' ) as $field ) {
			if ( array_key_exists( $field, $input ) ) {
				$meta[ $field ] = $input[ $field ];
			}
		}
		if ( isset( $meta['place_type'] ) ) {
			$meta['place_type'] = sanitize_key( (string) $meta['place_type'] );
		}
		if ( isset( $meta['parent_id'] ) ) {
			$meta['parent_id'] = absint( $meta['parent_id'] );
		}

		if ( $place_id ) {
			$place = \AncestorPress\Core\Places_Table::get( $place_id );
			if ( ! $place || $place->gedcom !== $study->gedcom ) {
				return new WP_Error( 'apopst_not_found', __( 'No place with that id belongs to this study.', 'ap-one-place-studies' ) );
			}
		}

		// A proposed parent must be a place of THIS study, must not be the
		// place itself, and must not sit anywhere beneath it - otherwise the
		// hierarchy would loop (A > B > A) or leak across datasets.
		if ( isset( $meta['parent_id'] ) && $meta['parent_id'] > 0 ) {
			if ( ! self::valid_parent( $study->gedcom, $place_id, $meta['parent_id'] ) ) {
				return new WP_Error( 'apopst_bad_parent', __( 'That parent place is not part of this study, or putting the place beneath it would make the hierarchy loop back on itself.', 'ap-one-place-studies' ) );
			}
		}

		if ( ! $place_id ) {
			// A new hierarchy node is always a NEW row, even when a place
			// elsewhere in the study carries the same label ("The Cottage"
			// under two different streets are two places).
			$name = isset( $input['place'] ) ? sanitize_text_field( (string) $input['place'] ) : '';
			if ( '' === $name ) {
				return new WP_Error( 'apopst_no_place_name', __( 'A new place needs a name.', 'ap-one-place-studies' ) );
			}
			$place_id = \AncestorPress\Core\Places_Table::insert_node( $study->gedcom, $name, isset( $meta['parent_id'] ) ? (int) $meta['parent_id'] : 0 );
			if ( ! $place_id ) {
				return new WP_Error( 'apopst_save_failed', __( 'The place could not be saved.', 'ap-one-place-studies' ) );
			}
		}

		\AncestorPress\Core\Places_Table::update_meta( $place_id, $meta );
		return (int) $place_id;
	}

	/**
	 * Is $parent_id an acceptable parent for $place_id within $gedcom?
	 *
	 * @since  1.0
	 * @param  string $gedcom    Dataset.
	 * @param  int    $place_id  The place being saved (0 for a new node).
	 * @param  int    $parent_id Proposed parent.
	 * @return bool
	 */
	public static function valid_parent( $gedcom, $place_id, $parent_id ) {
		$parent = \AncestorPress\Core\Places_Table::get( $parent_id );
		if ( ! $parent || $parent->gedcom !== $gedcom ) {
			return false;
		}
		if ( $place_id && (int) $parent->id === (int) $place_id ) {
			return false;
		}
		// Walk up from the proposed parent; reaching the place itself would
		// close a loop. Bounded so a pre-existing bad chain cannot spin.
		$cursor = $parent;
		for ( $hops = 0; $hops < 64 && $cursor && ! empty( $cursor->parent_id ); $hops++ ) {
			if ( $place_id && (int) $cursor->parent_id === (int) $place_id ) {
				return false;
			}
			$cursor = \AncestorPress\Core\Places_Table::get( (int) $cursor->parent_id );
			if ( $cursor && $cursor->gedcom !== $gedcom ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Assign verbatim place strings to hierarchy rows.
	 *
	 * @return string Redirect msg key.
	 */
	public static function handle_assign() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- capability + nonce verified by the calling admin-post handler.
		$study_id = isset( $_POST['study_id'] ) ? absint( $_POST['study_id'] ) : 0;
		$study    = $study_id ? APOPST_Studies_Table::get( $study_id ) : null;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- an array of {string, place} rows; each element is validated and sanitised individually by assign_places() before use.
		$assign = isset( $_POST['assign'] ) && is_array( $_POST['assign'] ) ? wp_unslash( $_POST['assign'] ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$done = self::assign_places( $assign, $study );
		return $done ? 'places_assigned' : 'error';
	}

	/**
	 * Bind verbatim place strings to hierarchy rows. THE single write path
	 * for place assignment, shared with the Pro MCP write abilities.
	 *
	 * A row naming a place outside this study, or an empty string, is
	 * skipped rather than failing the batch - the count returned says how
	 * many were actually bound, so a caller can tell a partial run from a
	 * complete one.
	 *
	 * @since  1.2
	 * @param  array       $rows  List of { string, place } pairs.
	 * @param  object|null $study Study row.
	 * @return int Number of strings bound.
	 */
	public static function assign_places( $rows, $study ) {
		if ( ! $study || empty( $study->gedcom ) ) {
			return 0;
		}

		$done = 0;
		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) || empty( $row['place'] ) || ! isset( $row['string'] ) ) {
				continue;
			}
			$place_id = absint( $row['place'] );
			$string   = sanitize_text_field( (string) $row['string'] );
			$place    = $place_id ? \AncestorPress\Core\Places_Table::get( $place_id ) : null;
			if ( '' === $string || ! $place || $place->gedcom !== $study->gedcom ) {
				continue;
			}
			\AncestorPress\Core\Occurrences_Table::assign_place( $study->gedcom, $string, $place_id );
			++$done;
		}
		return $done;
	}
}
