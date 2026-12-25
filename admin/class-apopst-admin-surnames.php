<?php
/**
 * AP One-Place Studies - Surnames admin (the spelling-grouping control).
 *
 * The public surname index groups spellings via the core name_group tag - a
 * semantically neutral mechanism whose meaning this plugin owns (here:
 * parish-level spelling grouping, nothing more). The control's language is
 * deliberately plain - "group these spellings" - and grouping is always
 * reversible (clearing the tag ungroups).
 *
 * Grouping writes go row-by-row through the core occurrence API against the
 * exact standardised surname, so nothing outside the chosen spellings is
 * ever touched.
 *
 * @package    APOPST_Place_Studies
 * @subpackage APOPST_Place_Studies/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Surnames screen renderer + form handler.
 *
 * @since 0.1.0
 */
class APOPST_Admin_Surnames {

	/**
	 * Update batch size when re-tagging a spelling's rows.
	 */
	const BATCH = 500;

	/**
	 * Render the Surnames screen.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	public static function render_page( $study ) {
		$groups = \AncestorPress\Core\Occurrences_Table::counts_by_name(
			$study->gedcom,
			array(
				'include_private' => true,
				'limit'           => 500,
			)
		);

		echo '<h2>' . esc_html__( 'Surnames', 'ap-one-place-studies' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'The public surname index lists every standardised surname in the study. Where one family\'s name was written several ways, group those spellings so the index shows them as one entry. Grouping never changes any record - it only tags them - and clearing the group name ungroups them again.', 'ap-one-place-studies' ) . '</p>';

		if ( empty( $groups ) ) {
			echo '<p>' . esc_html__( 'No records yet - the surname index builds itself as records arrive.', 'ap-one-place-studies' ) . '</p>';
			return;
		}

		// Distinct spellings across all rows (grouped ones show their tag).
		$spellings = array();
		foreach ( $groups as $g ) {
			foreach ( array_filter( explode( '|', (string) $g->spellings ) ) as $s ) {
				$spellings[ $s ] = (string) $g->name_group;
			}
		}
		ksort( $spellings, SORT_FLAG_CASE | SORT_STRING );

		// The grouping control renders only for users who may edit surnames;
		// the index itself is viewable read-only (surface 'surnames').
		if ( ! current_user_can( APOPST_Admin::cap( 'surnames_write' ) ) ) {
			echo '<table class="widefat striped apopst-table" style="max-width:700px"><thead><tr>';
			echo '<th>' . esc_html__( 'Spelling', 'ap-one-place-studies' ) . '</th>';
			echo '<th>' . esc_html__( 'Grouped as', 'ap-one-place-studies' ) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ( $spellings as $spelling => $tag ) {
				echo '<tr><td><strong>' . esc_html( $spelling ) . '</strong></td><td>' . esc_html( $tag ) . '</td></tr>';
			}
			echo '</tbody></table>';
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'apopst_group_spellings' );
		echo '<input type="hidden" name="action" value="apopst_group_spellings">';
		echo '<input type="hidden" name="study_id" value="' . esc_attr( (string) $study->id ) . '">';

		echo '<table class="widefat striped apopst-table" style="max-width:700px"><thead><tr>';
		echo '<th class="check-column"></th>';
		echo '<th>' . esc_html__( 'Spelling', 'ap-one-place-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Grouped as', 'ap-one-place-studies' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $spellings as $spelling => $tag ) {
			echo '<tr>';
			echo '<td class="check-column"><input type="checkbox" name="spellings[]" value="' . esc_attr( $spelling ) . '"></td>';
			echo '<td><strong>' . esc_html( $spelling ) . '</strong></td>';
			echo '<td>' . esc_html( $tag ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		echo '<p><label for="apopst-group-tag">' . esc_html__( 'Group these spellings as:', 'ap-one-place-studies' ) . '</label> ';
		echo '<input type="text" id="apopst-group-tag" name="group_tag" placeholder="' . esc_attr__( 'e.g. Smith', 'ap-one-place-studies' ) . '"> ';
		submit_button( __( 'Group', 'ap-one-place-studies' ), 'secondary', 'submit', false );
		echo '</p>';
		echo '<p class="description">' . esc_html__( 'Tick the spellings that belong together, give the group a name (usually the commonest spelling), and press Group. To ungroup, tick the spellings and press Group with the name left empty.', 'ap-one-place-studies' ) . '</p>';
		echo '</form>';
	}

	// ── Handler (called from the APOPST_Admin-registered admin-post action) ────

	/**
	 * Tag every occurrence bearing one of the chosen standardised surnames
	 * with the group name (or clear it when the name is empty).
	 *
	 * @return string Redirect msg key.
	 */
	public static function handle_group() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- capability + nonce verified by the calling admin-post handler.
		$study_id  = isset( $_POST['study_id'] ) ? absint( $_POST['study_id'] ) : 0;
		$study     = $study_id ? APOPST_Studies_Table::get( $study_id ) : null;
		$tag       = isset( $_POST['group_tag'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['group_tag'] ) ), 0, 50 ) : '';
		$spellings = isset( $_POST['spellings'] ) && is_array( $_POST['spellings'] )
			? array_map( 'sanitize_text_field', wp_unslash( $_POST['spellings'] ) )
			: array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$result = self::group_spellings( $tag, $spellings, $study );
		return is_wp_error( $result ) ? 'error' : $result;
	}

	/**
	 * Group (or ungroup) a set of surname spellings under one tag. THE
	 * single write path for spelling grouping, shared with the Pro MCP write
	 * abilities.
	 *
	 * An empty tag ungroups the spellings given. Every matching record in
	 * the study is rewritten, private rows included, because grouping is a
	 * filing decision about the index rather than a published view.
	 *
	 * @since  1.2
	 * @param  string      $tag       Group tag, or '' to ungroup.
	 * @param  array       $spellings Surname spellings to file under it.
	 * @param  object|null $study     Study row.
	 * @return string|WP_Error Redirect msg key, or the reason it failed.
	 */
	public static function group_spellings( $tag, $spellings, $study ) {
		$tag       = substr( sanitize_text_field( (string) $tag ), 0, 50 );
		$spellings = array_filter( array_map( 'sanitize_text_field', (array) $spellings ) );

		if ( ! $study || empty( $study->gedcom ) ) {
			return new WP_Error( 'apopst_no_study', __( 'This site has no one-place study yet.', 'ap-one-place-studies' ) );
		}
		if ( empty( $spellings ) ) {
			return new WP_Error( 'apopst_no_spellings', __( 'Name at least one spelling to group.', 'ap-one-place-studies' ) );
		}

		foreach ( $spellings as $spelling ) {
			if ( '' === $spelling ) {
				continue;
			}
			$offset = 0;
			do {
				$rows = \AncestorPress\Core\Occurrences_Table::get_by_tree(
					$study->gedcom,
					array(
						'surname'         => $spelling,
						'include_private' => true,
						'orderby'         => 'id',
						'limit'           => self::BATCH,
						'offset'          => $offset,
					)
				);
				foreach ( $rows as $row ) {
					\AncestorPress\Core\Occurrences_Table::update( (int) $row->id, array( 'name_group' => $tag ) );
				}
				$offset    += self::BATCH;
				$batch_size = count( $rows );
			} while ( self::BATCH === $batch_size );
		}

		return '' === $tag ? 'spellings_ungrouped' : 'spellings_grouped';
	}
}
