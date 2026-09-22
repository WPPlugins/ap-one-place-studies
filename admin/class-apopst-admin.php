<?php
/**
 * AP One-Place Studies - Admin
 *
 * The admin surface: menu registration, the study profile CPT and the Study
 * screen (create/edit the one site study). Every admin action checks
 * capability + nonce; all data access goes through APOPST_Studies_Table
 * (plugin registry) or the shared core API.
 *
 * @package    APOPST_Place_Studies
 * @subpackage APOPST_Place_Studies/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin controller.
 *
 * @since 0.1.0
 */
class APOPST_Admin {

	/**
	 * Capability required for ALL plugin admin surfaces (single constant so
	 * the whole admin gates identically - suite convention).
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const CAP = 'manage_options';

	/**
	 * The capability required for one admin surface.
	 *
	 * Every gate in the plugin routes through here. Unfiltered, every surface
	 * requires manage_options - the free tier's single-admin model, identical
	 * to the constant it replaces. A role-management extension may map the
	 * surfaces onto granular capabilities through the filter; nothing else may.
	 *
	 * Surfaces: menu, manage_study, records, records_write, records_edit,
	 * records_delete, research,
	 * places, places_write, surnames, surnames_write, import, export.
	 *
	 * @since  0.2.0
	 * @param  string $surface Surface key.
	 * @return string Capability name.
	 */
	public static function cap( $surface ) {
		/**
		 * Filters the capability required for a plugin admin surface.
		 *
		 * @since 0.2.0
		 * @param string $cap     Capability (default manage_options).
		 * @param string $surface Surface key.
		 */
		return (string) apply_filters( 'apopst_capability', self::CAP, (string) $surface );
	}


	/**
	 * Root place types offered at study creation (the top of the hierarchy;
	 * streets/properties are added beneath it on the Places screen).
	 *
	 * @since 0.1.0
	 * @var string[]
	 */
	const ROOT_PLACE_TYPES = array( 'parish', 'village', 'hamlet', 'town', 'township', 'townland', 'island', 'other' );

	/**
	 * Plugin slug.
	 *
	 * @var string
	 */
	private $plugin_name;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Menu page hook suffix.
	 *
	 * @var string
	 */
	private $page_hook = '';

	/**
	 * Constructor.
	 *
	 * @param string $plugin_name Plugin slug.
	 * @param string $version     Plugin version.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	// ── Registration ──────────────────────────────────────────────────────────

	/**
	 * Register the study profile custom post type.
	 *
	 * Public and page-like (spec 2.3): the study's landing page. Not shown in
	 * the admin menu (managed from the Study screen); no record data in
	 * postmeta, only the registry link (_apopst_study_id).
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public function register_cpt() {
		register_post_type(
			APOPST_Pages::CPT_STUDY,
			array(
				'labels'       => array(
					'name'          => __( 'Place Studies', 'ap-one-place-studies' ),
					'singular_name' => __( 'Place Study', 'ap-one-place-studies' ),
				),
				'public'       => true,
				'show_ui'      => true,
				'show_in_menu' => false,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'thumbnail' ),
				'has_archive'  => false,
				'rewrite'      => array(
					'slug'       => 'place-study',
					'with_front' => false,
				),
			)
		);
	}

	/**
	 * Register the admin menu.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public function register_menu() {
		// The official AP One-Place Studies glyph (finished suite artwork at
		// 20-AncestorPress\assets\svg\glyph-oneplace.svg): a person standing on
		// the place's horizon beneath a constellation of records. Strokes are
		// white for the dark sidebar; the halo circle keeps the plugin's brand
		// accent so each suite plugin is identifiable at a glance.
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encoding a static inline SVG as a data: URI for the admin menu icon (standard WordPress pattern).
		$svg_icon = 'data:image/svg+xml;base64,' . base64_encode(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256">'
			. '<line x1="40" y1="200" x2="216" y2="200" stroke="#fff" stroke-width="14" stroke-linecap="round"/>'
			. '<line x1="128" y1="148" x2="128" y2="200" stroke="#fff" stroke-width="14" stroke-linecap="round"/>'
			. '<circle cx="128" cy="122" r="19" fill="none" stroke="#C934B0" stroke-width="14"/>'
			. '<circle cx="70" cy="92" r="11" fill="#fff"/>'
			. '<circle cx="104" cy="56" r="9" fill="#fff"/>'
			. '<circle cx="156" cy="52" r="9" fill="#fff"/>'
			. '<circle cx="188" cy="90" r="11" fill="#fff"/>'
			. '<line x1="80" y1="98" x2="106" y2="112" stroke="#fff" stroke-width="8" stroke-linecap="round"/>'
			. '<line x1="108" y1="64" x2="120" y2="98" stroke="#fff" stroke-width="8" stroke-linecap="round"/>'
			. '<line x1="152" y1="60" x2="137" y2="98" stroke="#fff" stroke-width="8" stroke-linecap="round"/>'
			. '<line x1="178" y1="96" x2="150" y2="112" stroke="#fff" stroke-width="8" stroke-linecap="round"/>'
			. '</svg>'
		);

		// Position '30.2': under AP Family Trees (30) and AP One-Name Studies
		// ('30.1') so the suite bunches together in the sidebar.
		// Decimal-string positions cannot collide-and-overwrite the way
		// duplicate integers do.
		$this->page_hook = add_menu_page(
			__( 'AP One-Place Studies', 'ap-one-place-studies' ),
			__( 'AP One-Place Studies', 'ap-one-place-studies' ),
			self::cap( 'menu' ),
			'apopst',
			array( $this, 'render_study_page' ),
			$svg_icon,
			'30.2'
		);

		add_submenu_page( 'apopst', __( 'Study', 'ap-one-place-studies' ), __( 'Study', 'ap-one-place-studies' ), self::cap( 'manage_study' ), 'apopst', array( $this, 'render_study_page' ) );
		add_submenu_page( 'apopst', __( 'Records', 'ap-one-place-studies' ), __( 'Records', 'ap-one-place-studies' ), self::cap( 'records' ), 'apopst-occurrences', array( $this, 'render_occurrences_page' ) );
		add_submenu_page( 'apopst', __( 'Places', 'ap-one-place-studies' ), __( 'Places', 'ap-one-place-studies' ), self::cap( 'places' ), 'apopst-places', array( $this, 'render_places_page' ) );
		add_submenu_page( 'apopst', __( 'Surnames', 'ap-one-place-studies' ), __( 'Surnames', 'ap-one-place-studies' ), self::cap( 'surnames' ), 'apopst-surnames', array( $this, 'render_surnames_page' ) );
		add_submenu_page( 'apopst', __( 'Import', 'ap-one-place-studies' ), __( 'Import', 'ap-one-place-studies' ), self::cap( 'import' ), 'apopst-import', array( $this, 'render_import_page' ) );
		add_submenu_page( 'apopst', __( 'Export', 'ap-one-place-studies' ), __( 'Export', 'ap-one-place-studies' ), self::cap( 'export' ), 'apopst-export', array( $this, 'render_export_page' ) );
	}

	/**
	 * Render the Export screen.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public function render_export_page() {
		$study = $this->page_open( 'export' );
		if ( $study ) {
			APOPST_Admin_Export::render_page( $study );
		}
		echo '</div>';
	}

	/**
	 * Render the Places screen.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public function render_places_page() {
		$study = $this->page_open( 'places' );
		if ( $study ) {
			APOPST_Admin_Places::render_page( $study );
		}
		echo '</div>';
	}

	/**
	 * Render the Surnames screen.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public function render_surnames_page() {
		$study = $this->page_open( 'surnames' );
		if ( $study ) {
			APOPST_Admin_Surnames::render_page( $study );
		}
		echo '</div>';
	}

	/**
	 * Render the Records (occurrences) screen.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public function render_occurrences_page() {
		$study = $this->page_open( 'records' );
		if ( $study ) {
			APOPST_Admin_Occurrences::render_page( $study );
		}
		echo '</div>';
	}

	/**
	 * Render the Import screen.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public function render_import_page() {
		$study = $this->page_open( 'import' );
		if ( $study ) {
			APOPST_Admin_Import::render_page( $study );
		}
		echo '</div>';
	}

	/**
	 * Open a plugin admin page: capability gate, wrap + brand header +
	 * notices, and the study (or a create prompt when none exists yet).
	 *
	 * @since  0.1.0
	 * @param  string $surface Capability surface for the gate (see cap()).
	 * @return object|null The study, or null (prompt rendered).
	 */
	private function page_open( $surface ) {
		if ( ! current_user_can( self::cap( $surface ) ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ap-one-place-studies' ) );
		}
		echo '<div class="wrap apopst-admin">';
		require APOPST_DIR . 'admin/partials/apopst-admin-page-header.php';
		$this->render_notice();

		$study = APOPST_Pages::current_study();
		if ( ! $study ) {
			echo '<p>' . esc_html__( 'Create your place study first.', 'ap-one-place-studies' ) . ' ';
			echo '<a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=apopst' ) ) . '">' . esc_html__( 'Create study', 'ap-one-place-studies' ) . '</a></p>';
			return null;
		}
		return $study;
	}

	/**
	 * Enqueue admin styles on AP One-Place Studies screens.
	 *
	 * Cache-busted with filemtime so same-version rebuilds never serve stale
	 * assets (estate convention).
	 *
	 * @param  string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_styles( $hook ) {
		$is_ours = ( $hook === $this->page_hook ) || ( false !== strpos( (string) $hook, 'apopst' ) );
		if ( ! $is_ours ) {
			return;
		}
		// AncestorPress brand system (same treatment as the rest of the suite).
		// No webfont is requested: the brand stylesheet uses system font stacks,
		// so the admin screens make no external HTTP request of any kind.
		$brand = APOPST_DIR . 'admin/css/apopst-admin-brand.css';
		wp_enqueue_style(
			'apopst-admin-brand',
			APOPST_URL . 'admin/css/apopst-admin-brand.css',
			array(),
			file_exists( $brand ) ? (string) filemtime( $brand ) : $this->version
		);
		$css = APOPST_DIR . 'admin/css/apopst-admin.css';
		wp_enqueue_style(
			'apopst-admin',
			APOPST_URL . 'admin/css/apopst-admin.css',
			array( 'apopst-admin-brand' ),
			file_exists( $css ) ? (string) filemtime( $css ) : $this->version
		);
		$js = APOPST_DIR . 'admin/js/apopst-admin.js';
		if ( file_exists( $js ) ) {
			wp_enqueue_script(
				'apopst-admin',
				APOPST_URL . 'admin/js/apopst-admin.js',
				array(),
				(string) filemtime( $js ),
				true
			);
		}
	}

	// ── Notices ───────────────────────────────────────────────────────────────

	/**
	 * Render the notice matching the apopst_msg query key, if any.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	private function render_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice key set by our own redirects.
		$msg = isset( $_GET['apopst_msg'] ) ? sanitize_key( wp_unslash( $_GET['apopst_msg'] ) ) : '';
		if ( '' === $msg ) {
			return;
		}
		$map = array(
			'study_saved'           => array( 'success', __( 'Study saved.', 'ap-one-place-studies' ) ),
			'study_deleted'         => array( 'success', __( 'Study deleted. Imported records remain in the shared data core.', 'ap-one-place-studies' ) ),
			'options_saved'         => array( 'success', __( 'Options saved.', 'ap-one-place-studies' ) ),
			'occ_saved'             => array( 'success', __( 'Record saved.', 'ap-one-place-studies' ) ),
			'occ_saved_date_warn'   => array( 'warning', __( 'Record saved. Its date is stored exactly as written but could not be read for sorting - it sits out of date-ordered lists until tidied.', 'ap-one-place-studies' ) ),
			'occ_deleted'           => array( 'success', __( 'Record deleted.', 'ap-one-place-studies' ) ),
			'import_undone'         => array( 'success', __( 'Import undone - the record set and every row it brought in are gone.', 'ap-one-place-studies' ) ),
			'import_cancelled'      => array( 'success', __( 'Import cancelled and the uploaded file deleted.', 'ap-one-place-studies' ) ),
			'import_upload_failed'  => array( 'error', __( 'The upload failed - try again.', 'ap-one-place-studies' ) ),
			'import_not_csv'        => array( 'error', __( 'That is not a CSV file. Save your spreadsheet as CSV and upload that.', 'ap-one-place-studies' ) ),
			'import_no_header'      => array( 'error', __( 'The file has no readable heading row.', 'ap-one-place-studies' ) ),
			'import_empty'          => array( 'error', __( 'The file has headings but no data rows.', 'ap-one-place-studies' ) ),
			'import_no_name_column' => array( 'error', __( 'At least one column must be matched to a name field (Full name, Surname or Forenames).', 'ap-one-place-studies' ) ),
			'place_saved'           => array( 'success', __( 'Place saved.', 'ap-one-place-studies' ) ),
			'places_assigned'       => array( 'success', __( 'Place strings assigned. The recorded spellings are unchanged; the place pages now list their records.', 'ap-one-place-studies' ) ),
			'spellings_grouped'     => array( 'success', __( 'Spellings grouped. The surname index shows them as one entry.', 'ap-one-place-studies' ) ),
			'spellings_ungrouped'   => array( 'success', __( 'Spellings ungrouped.', 'ap-one-place-studies' ) ),
			'pages_created'         => array( 'success', __( 'Study pages created as drafts - review and publish them from Pages.', 'ap-one-place-studies' ) ),
			'pages_partial'         => array( 'warning', __( 'Some study pages could not be created - check Pages, then try again; existing pages are never duplicated.', 'ap-one-place-studies' ) ),
			'import_no_set'         => array( 'error', __( 'The import could not create its record set, so nothing was imported. Try again; if it persists, check the database.', 'ap-one-place-studies' ) ),
			'error'                 => array( 'error', __( 'Something went wrong - nothing was saved.', 'ap-one-place-studies' ) ),
		);

		/**
		 * Filters the admin notice map. An extension point for additional
		 * notice texts; unfiltered, the map is unchanged.
		 *
		 * @since 0.2.0
		 * @param array $map Notice key => array( level, text ).
		 */
		$map = apply_filters( 'apopst_admin_notices', $map );

		if ( ! isset( $map[ $msg ] ) ) {
			return;
		}
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $map[ $msg ][0] ),
			esc_html( $map[ $msg ][1] )
		);
	}

	// ── Screens ───────────────────────────────────────────────────────────────

	/**
	 * Render the Study screen: the create form when no study exists, the
	 * study overview + edit form otherwise.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public function render_study_page() {
		if ( ! current_user_can( self::cap( 'manage_study' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ap-one-place-studies' ) );
		}

		echo '<div class="wrap apopst-admin">';
		require APOPST_DIR . 'admin/partials/apopst-admin-page-header.php';
		$this->render_notice();

		$study = APOPST_Pages::current_study();
		if ( $study && empty( $study->profile_post_id ) ) {
			// A profile post that failed to create earlier is retried here.
			$this->ensure_profile_post( $study );
			$study = APOPST_Pages::current_study();
		}
		if ( ! $study ) {
			$this->render_create_form();
		} else {
			$this->render_study_overview( $study );
			$this->render_edit_form( $study );
			$this->render_danger_zone( $study );
		}
		echo '</div>';
	}

	/**
	 * The create-study form.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	private function render_create_form() {
		echo '<h1>' . esc_html__( 'Create your place study', 'ap-one-place-studies' ) . '</h1>';
		echo '<p>' . esc_html__( 'A one-place study is the history of a single place - a parish, village, street or house - told through the records of the people who lived there. Name your place to begin.', 'ap-one-place-studies' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="apopst_save_study">';
		wp_nonce_field( 'apopst_save_study' );

		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="apopst-study-name">' . esc_html__( 'Study name', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<input name="study_name" id="apopst-study-name" type="text" class="regular-text" required>';
		echo '<p class="description">' . esc_html__( 'For example "The Elmswell One-Place Study". Shown as the public title.', 'ap-one-place-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="apopst-primary-place">' . esc_html__( 'The place', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<input name="primary_place" id="apopst-primary-place" type="text" class="regular-text" required>';
		echo '<p class="description">' . esc_html__( 'The studied place as you would write it, e.g. "Elmswell, Suffolk". Stored exactly as entered.', 'ap-one-place-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="apopst-place-type">' . esc_html__( 'Kind of place', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<select name="place_type" id="apopst-place-type">';
		foreach ( self::ROOT_PLACE_TYPES as $type ) {
			echo '<option value="' . esc_attr( $type ) . '">' . esc_html( ucfirst( $type ) ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Streets, buildings and other places within the study are added later on the Places screen.', 'ap-one-place-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="apopst-timeframe">' . esc_html__( 'Timeframe', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<input name="timeframe" id="apopst-timeframe" type="text" class="regular-text" placeholder="' . esc_attr__( 'e.g. 1700-1950', 'ap-one-place-studies' ) . '">';
		echo '<p class="description">' . esc_html__( 'Optional. The period your study covers, in your own words.', 'ap-one-place-studies' ) . '</p></td></tr>';
		echo '</table>';

		submit_button( __( 'Create study', 'ap-one-place-studies' ) );
		echo '</form>';
	}

	/**
	 * The study overview strip: dataset facts and the public profile link.
	 *
	 * @since  0.1.0
	 * @param  object $study Study row.
	 * @return void
	 */
	private function render_study_overview( $study ) {
		echo '<h1>' . esc_html( (string) $study->study_name ) . '</h1>';

		$occ_total = class_exists( 'AncestorPress\Core\Occurrences_Table' )
			? \AncestorPress\Core\Occurrences_Table::count_by_tree( $study->gedcom, array( 'include_private' => true ) )
			: 0;
		$sets      = class_exists( 'AncestorPress\Core\Record_Sets_Table' )
			? count( (array) \AncestorPress\Core\Record_Sets_Table::get_by_tree( $study->gedcom ) )
			: 0;

		echo '<p>';
		printf(
			/* translators: 1: occurrence count, 2: record set count. */
			esc_html__( 'Dataset: %1$s occurrences across %2$s record sets.', 'ap-one-place-studies' ),
			esc_html( number_format_i18n( $occ_total ) ),
			esc_html( number_format_i18n( $sets ) )
		);
		echo '</p>';

		$profile_id = (int) $study->profile_post_id;
		if ( $profile_id && get_post( $profile_id ) ) {
			echo '<p>';
			echo '<a href="' . esc_url( get_permalink( $profile_id ) ) . '">' . esc_html__( 'View the public study page', 'ap-one-place-studies' ) . '</a>';
			echo ' | <a href="' . esc_url( (string) get_edit_post_link( $profile_id ) ) . '">' . esc_html__( 'Edit its page content', 'ap-one-place-studies' ) . '</a>';
			echo '</p>';
		}

		$create_url = wp_nonce_url( admin_url( 'admin-post.php?action=apopst_create_pages' ), 'apopst_create_pages' );
		echo '<p><a class="button" href="' . esc_url( $create_url ) . '">' . esc_html__( 'Create the study pages', 'ap-one-place-studies' ) . '</a> ';
		echo '<span class="description">' . esc_html__( 'Generates draft pages for the occurrence index, records, surnames, places and households, with the right shortcodes in place.', 'ap-one-place-studies' ) . '</span></p>';
	}

	/**
	 * The edit-study form.
	 *
	 * @since  0.1.0
	 * @param  object $study Study row.
	 * @return void
	 */
	private function render_edit_form( $study ) {
		echo '<h2>' . esc_html__( 'Study profile', 'ap-one-place-studies' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="apopst_save_study">';
		wp_nonce_field( 'apopst_save_study' );

		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="apopst-study-name">' . esc_html__( 'Study name', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<input name="study_name" id="apopst-study-name" type="text" class="regular-text" value="' . esc_attr( (string) $study->study_name ) . '" required>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="apopst-primary-place">' . esc_html__( 'The place', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<input name="primary_place" id="apopst-primary-place" type="text" class="regular-text" value="' . esc_attr( (string) $study->primary_place ) . '">';
		echo '<p class="description">' . esc_html__( 'Stored exactly as entered; the place hierarchy is managed on the Places screen.', 'ap-one-place-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="apopst-timeframe">' . esc_html__( 'Timeframe', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<input name="timeframe" id="apopst-timeframe" type="text" class="regular-text" value="' . esc_attr( (string) $study->timeframe ) . '">';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="apopst-scope">' . esc_html__( 'Scope statement', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<textarea name="scope_statement" id="apopst-scope" class="large-text" rows="3">' . esc_textarea( (string) $study->scope_statement ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'What the study covers and does not cover - boundaries, records, period. Shown on the public profile.', 'ap-one-place-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="apopst-description">' . esc_html__( 'Description', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<textarea name="description" id="apopst-description" class="large-text" rows="5">' . esc_textarea( (string) $study->description ) . '</textarea>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="apopst-contact">' . esc_html__( 'Contact email', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<input name="contact_email" id="apopst-contact" type="email" class="regular-text" value="' . esc_attr( (string) $study->contact_email ) . '">';
		echo '<p class="description">' . esc_html__( 'Optional. Never displayed raw; used by the contact form on the public profile.', 'ap-one-place-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="apopst-cutoff">' . esc_html__( 'Living-person cutoff (years)', 'ap-one-place-studies' ) . '</label></th><td>';
		echo '<input name="privacy_cutoff" id="apopst-cutoff" type="number" min="1" max="200" value="' . esc_attr( (string) $study->privacy_cutoff ) . '">';
		echo '<p class="description">' . esc_html__( 'Records dated within this many years are hidden from all public output. Default 100.', 'ap-one-place-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Public', 'ap-one-place-studies' ) . '</th><td>';
		echo '<label><input name="is_public" type="checkbox" value="1"' . checked( ! empty( $study->is_public ), true, false ) . '> ';
		echo esc_html__( 'Publish this study (shortcodes render only while this is on)', 'ap-one-place-studies' ) . '</label>';
		echo '</td></tr>';
		echo '</table>';

		submit_button( __( 'Save study', 'ap-one-place-studies' ) );
		echo '</form>';
	}

	/**
	 * Danger zone: uninstall data option + study deletion.
	 *
	 * @since  0.1.0
	 * @param  object $study Study row.
	 * @return void
	 */
	private function render_danger_zone( $study ) {
		echo '<hr><h2>' . esc_html__( 'Data options', 'ap-one-place-studies' ) . '</h2>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="apopst_save_options">';
		wp_nonce_field( 'apopst_save_options' );
		echo '<label><input type="checkbox" name="delete_data_on_uninstall" value="1"' . checked( (bool) get_option( 'apopst_delete_data_on_uninstall' ), true, false ) . '> ';
		echo esc_html__( 'Delete this plugin\'s own study registry when the plugin is uninstalled. Shared core data (occurrences, places, record sets) is never deleted by uninstall.', 'ap-one-place-studies' ) . '</label> ';
		submit_button( __( 'Save options', 'ap-one-place-studies' ), 'secondary', 'submit', false );
		echo '</form>';

		$delete_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=apopst_delete_study&study_id=' . (int) $study->id ),
			'apopst_delete_study_' . (int) $study->id
		);
		echo '<p style="margin-top:1em;"><a class="button button-link-delete" href="' . esc_url( $delete_url ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete the study registry entry? Imported records stay in the shared data core.', 'ap-one-place-studies' ) ) . '\');">';
		echo esc_html__( 'Delete study', 'ap-one-place-studies' ) . '</a></p>';
	}

	// ── Form handlers (admin-post) ────────────────────────────────────────────

	/**
	 * Create or update the study.
	 *
	 * @return void
	 */
	public function handle_save_study() {
		if ( ! current_user_can( self::cap( 'manage_study' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-place-studies' ) );
		}
		check_admin_referer( 'apopst_save_study' );

		// The site's study is resolved server-side - never from a posted id, so
		// a request can neither target an arbitrary registry row nor create a
		// duplicate. A save while the study exists is an update; creation only
		// happens in the true zero-study state (first-run setup).
		$study    = APOPST_Pages::current_study();
		$study_id = $study ? (int) $study->id : 0;

		$data = array(
			'study_name'      => isset( $_POST['study_name'] ) ? sanitize_text_field( wp_unslash( $_POST['study_name'] ) ) : '',
			'primary_place'   => isset( $_POST['primary_place'] ) ? sanitize_text_field( wp_unslash( $_POST['primary_place'] ) ) : '',
			'timeframe'       => isset( $_POST['timeframe'] ) ? sanitize_text_field( wp_unslash( $_POST['timeframe'] ) ) : '',
			'scope_statement' => isset( $_POST['scope_statement'] ) ? sanitize_textarea_field( wp_unslash( $_POST['scope_statement'] ) ) : '',
			'description'     => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
			'contact_email'   => isset( $_POST['contact_email'] ) ? sanitize_email( wp_unslash( $_POST['contact_email'] ) ) : '',
			'is_public'       => empty( $_POST['is_public'] ) ? 0 : 1,
			'privacy_cutoff'  => isset( $_POST['privacy_cutoff'] ) ? min( 200, max( 1, absint( $_POST['privacy_cutoff'] ) ) ) : 100,
		);

		if ( '' === $data['study_name'] ) {
			$this->redirect( 'admin.php?page=apopst', 'error' );
		}

		if ( $study_id ) {
			// Update. Dataset and slug are fixed at creation (the slug becomes
			// a public URL; changing it silently would break links).
			$ok = APOPST_Studies_Table::update( $study_id, $data );
			$this->redirect( 'admin.php?page=apopst', false === $ok ? 'error' : 'study_saved' );
		}

		// First-run setup: create the study.
		if ( '' === $data['primary_place'] ) {
			$this->redirect( 'admin.php?page=apopst', 'error' );
		}

		$place_type = isset( $_POST['place_type'] ) ? sanitize_key( wp_unslash( $_POST['place_type'] ) ) : 'parish';
		if ( ! in_array( $place_type, self::ROOT_PLACE_TYPES, true ) ) {
			$place_type = 'other';
		}

		$data['slug'] = $this->unique_slug( sanitize_title( $data['study_name'] ) );
		$new_id       = $this->create_study( $data, $place_type );
		if ( ! $new_id ) {
			$this->redirect( 'admin.php?page=apopst', 'error' );
		}

		// Create the public profile page (the study profile CPT, spec 4.3),
		// draft until the owner publishes it deliberately. Self-heals from the
		// Study screen if this step fails, so it sits outside the scaffold.
		$study = APOPST_Studies_Table::get( $new_id );
		$this->ensure_profile_post( $study );

		$this->redirect( 'admin.php?page=apopst', 'study_saved' );
	}

	/**
	 * Establish the study scaffold - dataset, root place, registry row, the
	 * manual record set - as a unit: either every step lands, or everything
	 * this attempt created is removed and 0 is returned. A registry row can
	 * never point at a missing dataset, and a dataset is never left behind
	 * without its registry row (the orphan the audit named).
	 *
	 * @since  1.0
	 * @param  array  $data       Registry fields (slug set; gedcom/placeID
	 *                            filled here).
	 * @param  string $place_type Root place type.
	 * @return int                New study id, or 0.
	 */
	private function create_study( $data, $place_type ) {
		if ( ! class_exists( 'AncestorPress\Core\Places_Table' ) || ! class_exists( 'AncestorPress\Core\Record_Sets_Table' ) ) {
			return 0;
		}
		$gedcom = $this->ensure_dataset( $data['slug'], $data['study_name'] );
		if ( '' === $gedcom ) {
			return 0;
		}
		$data['gedcom'] = $gedcom;

		// The studied place becomes the ROOT of the core place hierarchy
		// (study place > street/area > property). Stored as entered; typed
		// via the hierarchy API. The dataset is brand new, so this is the
		// first node in it.
		$root_id = \AncestorPress\Core\Places_Table::insert_node( $gedcom, $data['primary_place'], 0, $place_type );
		if ( ! $root_id ) {
			$this->rollback_new_study( $gedcom, 0 );
			return 0;
		}
		$data['placeID'] = (string) $root_id;

		$new_id = APOPST_Studies_Table::create_primary( $data );
		if ( ! $new_id ) {
			$this->rollback_new_study( $gedcom, 0 );
			return 0;
		}

		// The manual-entry record set exists from day one so hand-entered rows
		// always have a home (RS0 - the suite convention).
		if ( false === \AncestorPress\Core\Record_Sets_Table::ensure_manual( $gedcom ) ) {
			$this->rollback_new_study( $gedcom, (int) $new_id );
			return 0;
		}
		return (int) $new_id;
	}

	/**
	 * Remove what a failed study creation left behind. Safe because the
	 * dataset key was minted fresh for this attempt (ensure_dataset() never
	 * reuses one), so nothing else lives under it.
	 *
	 * @since  1.0
	 * @param  string $gedcom   The attempt's dataset key.
	 * @param  int    $study_id Registry row id, or 0 if none was created.
	 * @return void
	 */
	private function rollback_new_study( $gedcom, $study_id ) {
		if ( '' === (string) $gedcom || 0 !== strpos( (string) $gedcom, 'ops-' ) ) {
			return;
		}
		if ( $study_id > 0 ) {
			APOPST_Studies_Table::delete( $study_id );
		}
		\AncestorPress\Core\Record_Sets_Table::delete_by_gedcom( $gedcom );
		\AncestorPress\Core\Places_Table::delete_by_gedcom( $gedcom );
		\AncestorPress\Core\Trees_Table::delete_by_gedcom( $gedcom );
	}

	/**
	 * Delete the study (registry row only - never core data). The profile
	 * page is trashed (recoverable), not deleted.
	 *
	 * @return void
	 */
	public function handle_delete_study() {
		if ( ! current_user_can( self::cap( 'manage_study' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-place-studies' ) );
		}
		$study_id = isset( $_GET['study_id'] ) ? absint( $_GET['study_id'] ) : 0;
		check_admin_referer( 'apopst_delete_study_' . $study_id );

		$study = $study_id ? APOPST_Studies_Table::get( $study_id ) : null;
		if ( $study && ! empty( $study->profile_post_id ) ) {
			wp_trash_post( (int) $study->profile_post_id );
		}

		$ok = $study ? APOPST_Studies_Table::delete( $study_id ) : false;
		$this->redirect( 'admin.php?page=apopst', false === $ok ? 'error' : 'study_deleted' );
	}

	/**
	 * Save site options (currently the uninstall data opt-in).
	 *
	 * @return void
	 */
	public function handle_save_options() {
		if ( ! current_user_can( self::cap( 'manage_study' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-place-studies' ) );
		}
		check_admin_referer( 'apopst_save_options' );

		update_option( 'apopst_delete_data_on_uninstall', empty( $_POST['delete_data_on_uninstall'] ) ? 0 : 1 );
		$this->redirect( 'admin.php?page=apopst', 'options_saved' );
	}

	/**
	 * Create or update an occurrence (delegates to the occurrences module).
	 *
	 * @return void
	 */
	public function handle_save_occurrence() {
		if ( ! current_user_can( self::cap( 'records_write' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-place-studies' ) );
		}
		check_admin_referer( 'apopst_save_occurrence' );

		$result = APOPST_Admin_Occurrences::handle_save();
		$this->redirect( 'admin.php?page=apopst-occurrences', $result['msg'] );
	}

	/**
	 * Delete an occurrence.
	 *
	 * @return void
	 */
	public function handle_delete_occurrence() {
		if ( ! current_user_can( self::cap( 'records_delete' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-place-studies' ) );
		}
		$occ_id   = isset( $_GET['occ_id'] ) ? absint( $_GET['occ_id'] ) : 0;
		$study_id = isset( $_GET['study_id'] ) ? absint( $_GET['study_id'] ) : 0;
		check_admin_referer( 'apopst_delete_occurrence_' . $occ_id );

		$msg = APOPST_Admin_Occurrences::handle_delete( $occ_id, $study_id );
		$this->redirect( 'admin.php?page=apopst-occurrences', $msg );
	}

	/**
	 * Import step 1: receive the uploaded CSV and route to the mapping screen.
	 *
	 * @return void
	 */
	public function handle_import_upload() {
		if ( ! current_user_can( self::cap( 'import' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-place-studies' ) );
		}
		check_admin_referer( 'apopst_import_upload' );

		$result = APOPST_Admin_Import::handle_upload();
		if ( $result['job'] ) {
			$this->redirect( 'admin.php?page=apopst-import&job=' . rawurlencode( $result['job'] ), '' );
		}
		$this->redirect( 'admin.php?page=apopst-import', $result['msg'] ? $result['msg'] : 'error' );
	}

	/**
	 * Import step 2: store mapping + settings and hand over to the AJAX
	 * chunk runner (run=1 triggers the JS loop).
	 *
	 * @return void
	 */
	public function handle_import_start() {
		if ( ! current_user_can( self::cap( 'import' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-place-studies' ) );
		}
		check_admin_referer( 'apopst_import_start' );

		$result = APOPST_Admin_Import::handle_start();
		if ( '' === $result['msg'] ) {
			$this->redirect( 'admin.php?page=apopst-import&job=' . rawurlencode( $result['job'] ) . '&run=1', '' );
		}
		$path = $result['job'] ? 'admin.php?page=apopst-import&job=' . rawurlencode( $result['job'] ) : 'admin.php?page=apopst-import';
		$this->redirect( $path, $result['msg'] );
	}

	/**
	 * Cancel an upload job.
	 *
	 * @return void
	 */
	public function handle_import_cancel() {
		if ( ! current_user_can( self::cap( 'import' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-place-studies' ) );
		}
		$job_id = isset( $_GET['job'] ) ? sanitize_key( $_GET['job'] ) : '';
		check_admin_referer( 'apopst_import_cancel_' . $job_id );

		APOPST_Admin_Import::handle_cancel( $job_id );
		$this->redirect( 'admin.php?page=apopst-import', 'import_cancelled' );
	}

	/**
	 * Undo a whole import (record set + its rows).
	 *
	 * @return void
	 */
	public function handle_undo_import() {
		if ( ! current_user_can( self::cap( 'import' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-place-studies' ) );
		}
		$study_id    = isset( $_GET['study_id'] ) ? absint( $_GET['study_id'] ) : 0;
		$recordsetID = isset( $_GET['recordset'] ) ? sanitize_text_field( wp_unslash( $_GET['recordset'] ) ) : '';
		check_admin_referer( 'apopst_undo_import_' . $recordsetID );

		$msg = APOPST_Admin_Import::handle_undo( $study_id, $recordsetID );
		$this->redirect( 'admin.php?page=apopst-import', $msg );
	}

	/**
	 * Add a place or save its meta (delegates to the places module).
	 *
	 * @return void
	 */
	public function handle_save_place() {
		if ( ! current_user_can( self::cap( 'places_write' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-place-studies' ) );
		}
		check_admin_referer( 'apopst_save_place' );

		$msg = APOPST_Admin_Places::handle_save();
		$this->redirect( 'admin.php?page=apopst-places', $msg );
	}

	/**
	 * Assign verbatim place strings to hierarchy rows.
	 *
	 * @return void
	 */
	public function handle_assign_places() {
		if ( ! current_user_can( self::cap( 'places_write' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-place-studies' ) );
		}
		check_admin_referer( 'apopst_assign_places' );

		$msg = APOPST_Admin_Places::handle_assign();
		$this->redirect( 'admin.php?page=apopst-places', $msg );
	}

	/**
	 * Group (or ungroup) surname spellings.
	 *
	 * @return void
	 */
	public function handle_group_spellings() {
		if ( ! current_user_can( self::cap( 'surnames_write' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-place-studies' ) );
		}
		check_admin_referer( 'apopst_group_spellings' );

		$msg = APOPST_Admin_Surnames::handle_group();
		$this->redirect( 'admin.php?page=apopst-surnames', $msg );
	}

	/**
	 * Create the study's public pages (drafts) with the publishing
	 * shortcodes in place - one click from empty site to a full study
	 * skeleton.
	 *
	 * @return void
	 */
	public function handle_create_pages() {
		if ( ! current_user_can( self::cap( 'manage_study' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-place-studies' ) );
		}
		check_admin_referer( 'apopst_create_pages' );

		$study = APOPST_Pages::current_study();
		if ( ! $study ) {
			$this->redirect( 'admin.php?page=apopst', 'error' );
		}

		$index_id  = $this->ensure_page( 'occurrence-index', __( 'Occurrence index', 'ap-one-place-studies' ), '[apopst_occurrences]' );
		$index_url = $index_id ? get_permalink( $index_id ) : '';
		$attr      = $index_url ? ' index_url="' . esc_url( $index_url ) . '"' : '';

		$made  = $index_id ? 1 : 0;
		$made += $this->ensure_page( 'records', __( 'Records', 'ap-one-place-studies' ), '[apopst_record_types' . $attr . ']' ) ? 1 : 0;
		$made += $this->ensure_page( 'surnames', __( 'Surnames', 'ap-one-place-studies' ), '[apopst_surnames' . $attr . ']' ) ? 1 : 0;
		$made += $this->ensure_page( 'places', __( 'Places', 'ap-one-place-studies' ), '[apopst_places]' ) ? 1 : 0;
		$made += $this->ensure_page( 'households', __( 'Households', 'ap-one-place-studies' ), '[apopst_household]' ) ? 1 : 0;
		$made += $this->ensure_page( 'contact', __( 'Contact the study', 'ap-one-place-studies' ), '[apopst_contact]' ) ? 1 : 0;

		$this->redirect( 'admin.php?page=apopst', 6 === $made ? 'pages_created' : 'pages_partial' );
	}

	/**
	 * Create one generated page (draft) unless it already exists.
	 *
	 * @since  0.1.0
	 * @param  string $kind    Page kind key (stored in _apopst_page_kind).
	 * @param  string $title   Page title.
	 * @param  string $content Page content (shortcode).
	 * @return int Post ID (existing or new), 0 on failure.
	 */
	private function ensure_page( $kind, $title, $content ) {
		// A one-time lookup of a handful of generated pages, run only when the
		// owner presses "Create the study pages". The suppressions sit on their
		// OWN lines: the Freemius free-build processor relocates trailing
		// comments, which would silently disable them in the generated build.
		$existing = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-time lookup of a handful of generated pages.
				'meta_key'       => '_apopst_page_kind',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one-time lookup; the value is a fixed internal page-kind key.
				'meta_value'     => $kind,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( $existing ) {
			return (int) $existing[0];
		}
		$post_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => $title,
				'post_content' => $content,
			)
		);
		if ( $post_id && ! is_wp_error( $post_id ) ) {
			update_post_meta( $post_id, '_apopst_page_kind', $kind );
			return (int) $post_id;
		}
		return 0;
	}

	/**
	 * Route the export downloads (occurrences / places / archive). One
	 * handler serves the apopst_export_* admin-post actions; the per-action
	 * nonce is bound to the study id.
	 *
	 * @return void
	 */
	public function handle_export() {
		if ( ! current_user_can( self::cap( 'export' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-place-studies' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified via check_admin_referer below.
		$action   = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';
		$study_id = isset( $_GET['study_id'] ) ? absint( $_GET['study_id'] ) : 0;
		$type     = isset( $_GET['recordtype'] ) ? sanitize_text_field( wp_unslash( $_GET['recordtype'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		check_admin_referer( $action . '_' . $study_id );

		$study = $study_id ? APOPST_Studies_Table::get( $study_id ) : null;
		if ( ! $study ) {
			$this->redirect( 'admin.php?page=apopst-export', 'error' );
		}

		switch ( $action ) {
			case 'apopst_export_occurrences':
				APOPST_Admin_Export::stream_occurrences( $study, $type );
				break;
			case 'apopst_export_places':
				APOPST_Admin_Export::stream_places( $study );
				break;
			case 'apopst_export_archive':
				APOPST_Admin_Export::stream_archive( $study );
				break;
		}
		$this->redirect( 'admin.php?page=apopst-export', 'error' );
	}

	/**
	 * Stream the GEDCOM export (free core service).
	 *
	 * @return void
	 */
	public function handle_export_gedcom() {
		if ( ! current_user_can( self::cap( 'export' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-place-studies' ) );
		}
		$study_id = isset( $_GET['study_id'] ) ? absint( $_GET['study_id'] ) : 0;
		check_admin_referer( 'apopst_export_gedcom_' . $study_id );

		$study = $study_id ? APOPST_Studies_Table::get( $study_id ) : null;
		if ( ! $study ) {
			$this->redirect( 'admin.php?page=apopst-export', 'error' );
		}
		APOPST_Admin_Export::stream_gedcom( $study );
	}

	/**
	 * AJAX: import the next chunk of rows for a running job.
	 *
	 * @return void
	 */
	public function ajax_import_chunk() {
		if ( ! current_user_can( self::cap( 'import' ) ) ) {
			wp_send_json_error( array( 'error' => __( 'Not allowed.', 'ap-one-place-studies' ) ) );
		}
		$job_id = isset( $_POST['job'] ) ? sanitize_key( $_POST['job'] ) : '';
		check_ajax_referer( 'apopst_import_chunk_' . $job_id );

		$payload = APOPST_Admin_Import::process_chunk( $job_id );
		if ( isset( $payload['error'] ) ) {
			wp_send_json_error( $payload );
		}
		wp_send_json_success( $payload );
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	/**
	 * Ensure a core dataset (trees row) exists for a new study and return its
	 * gedcom key.
	 *
	 * Occurrences are core rows scoped by gedcom (spec-00 conventions), so
	 * every study needs a dataset. Studies get their own, named from the
	 * study slug ('ops-' prefix, matching the ONS 'ons-' convention), so a
	 * Place-Studies-first install works with no Family Trees present and a
	 * shared install keeps study evidence separate from tree data.
	 *
	 * @param  string $slug       Study slug (basis of the gedcom key).
	 * @param  string $study_name Human study name for the dataset registry.
	 * @return string             The gedcom key.
	 */
	private function ensure_dataset( $slug, $study_name ) {
		if ( ! class_exists( 'AncestorPress\Core\Trees_Table' ) ) {
			return '';
		}
		// A genuinely new study gets a genuinely new dataset. Deleting a study
		// keeps its core records (suite ownership), so the slug-derived key
		// may already exist with data behind it - never reconnect to that by
		// accident; take the next free key. Deliberate recovery of a retained
		// dataset is the archive-restore path, not study creation.
		$base   = substr( 'ops-' . $slug, 0, 185 );
		$gedcom = $base;
		$n      = 2;
		while ( \AncestorPress\Core\Trees_Table::get_by_gedcom( $gedcom ) ) {
			$gedcom = $base . '-' . $n;
			++$n;
		}
		$ok = \AncestorPress\Core\Trees_Table::insert(
			array(
				'gedcom'      => $gedcom,
				'treename'    => $study_name,
				'description' => __( 'One-place study dataset (created by AP One-Place Studies)', 'ap-one-place-studies' ),
			)
		);
		return $ok ? $gedcom : '';
	}

	/**
	 * Create the study's public profile page (CPT post) if it does not exist,
	 * and link it to the registry row.
	 *
	 * @since  0.1.0
	 * @param  object|null $study Study row.
	 * @return void
	 */
	private function ensure_profile_post( $study ) {
		if ( ! $study || ! empty( $study->profile_post_id ) ) {
			return;
		}
		$post_id = wp_insert_post(
			array(
				'post_type'    => APOPST_Pages::CPT_STUDY,
				'post_status'  => 'draft',
				'post_title'   => (string) $study->study_name,
				'post_name'    => (string) $study->slug,
				'post_content' => '[apopst_study]',
			)
		);
		if ( $post_id && ! is_wp_error( $post_id ) ) {
			update_post_meta( $post_id, '_apopst_study_id', (int) $study->id );
			APOPST_Studies_Table::update( (int) $study->id, array( 'profile_post_id' => (int) $post_id ) );
		}
	}

	/**
	 * Purge abandoned import/restore/AI jobs and their staged files (daily
	 * cron, scheduled at activation). A browser closed mid-import otherwise
	 * leaves personal genealogical data in uploads and a job option in the
	 * database indefinitely. Anything older than two days, or any job record
	 * without a creation stamp, goes.
	 *
	 * @since  1.0
	 * @return void
	 */
	public function purge_stale() {
		global $wpdb;
		$cutoff = time() - 2 * DAY_IN_SECONDS;

		/**
		 * Option-name prefixes of staged job records this sweep may purge.
		 * Extensions that keep their own job options register them here.
		 *
		 * @since 1.0
		 * @param string[] $prefixes Option-name prefixes.
		 */
		$prefixes = (array) apply_filters( 'apopst_purge_job_prefixes', array( 'apopst_import_job_' ) );
		$names    = array();
		foreach ( $prefixes as $prefix ) {
			if ( ! is_string( $prefix ) || 0 !== strpos( $prefix, 'apopst_' ) ) {
				continue;
			}
			// $wpdb->options is a fixed WordPress core table.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off maintenance sweep of this plugin's own job options.
			$found = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
					$wpdb->esc_like( $prefix ) . '%'
				)
			);
			$names = array_merge( $names, (array) $found );
		}
		// A job that has asked to be RETAINED (one awaiting a decision from the
		// owner) is never swept, however old, and neither is anything it has
		// staged. Only an explicit action on that job ends it.
		$protected = array();
		foreach ( array_unique( $names ) as $name ) {
			$job = get_option( $name );
			if ( is_array( $job ) && ! empty( $job['retain'] ) ) {
				foreach ( array( 'file', 'stage' ) as $key ) {
					if ( ! empty( $job[ $key ] ) ) {
						$protected[] = wp_normalize_path( (string) $job[ $key ] );
					}
				}
				continue;
			}
			if ( is_array( $job ) && isset( $job['created'] ) && (int) $job['created'] > $cutoff ) {
				continue;
			}
			if ( is_array( $job ) && ! empty( $job['file'] ) && file_exists( $job['file'] ) ) {
				wp_delete_file( $job['file'] );
			}
			delete_option( $name );
		}

		$uploads = wp_upload_dir();
		$dir     = $uploads['basedir'] . '/apopst-imports';
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$is_protected = function ( $path ) use ( $protected ) {
			$path = wp_normalize_path( $path );
			foreach ( $protected as $p ) {
				if ( $path === $p || 0 === strpos( $path, rtrim( $p, '/' ) . '/' ) ) {
					return true;
				}
			}
			return false;
		};
		$it           = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $it as $f ) {
			$name = $f->getFilename();
			if ( $is_protected( $f->getPathname() ) ) {
				continue;
			}
			if ( $f->isDir() ) {
				if ( array() === glob( $f->getPathname() . '/*' ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removing the plugin's own empty staging dir.
					rmdir( $f->getPathname() );
				}
			} elseif ( ! in_array( $name, array( 'index.php', '.htaccess' ), true ) && $f->getMTime() < $cutoff ) {
				wp_delete_file( $f->getPathname() );
			}
		}
	}

	/**
	 * Make a slug unique within the study registry.
	 *
	 * @param  string $slug Proposed slug.
	 * @return string
	 */
	private function unique_slug( $slug ) {
		$slug = $slug ? $slug : 'study';
		$base = $slug;
		$n    = 2;
		while ( APOPST_Studies_Table::get_by_slug( $slug ) ) {
			$slug = $base . '-' . $n;
			++$n;
		}
		return $slug;
	}

	/**
	 * Redirect back to an admin URL with a notice key and exit.
	 *
	 * @param  string $path Relative admin path (page URL without domain).
	 * @param  string $msg  Notice key.
	 * @return void
	 */
	private function redirect( $path, $msg ) {
		$url = admin_url( $path );
		if ( $msg ) {
			$url = add_query_arg( 'apopst_msg', $msg, $url );
		}
		wp_safe_redirect( $url );
		exit;
	}
}
