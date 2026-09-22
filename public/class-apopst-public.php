<?php
/**
 * AP One-Place Studies - Public
 *
 * The public-facing surface: shortcodes rendering the study's published
 * outputs (spec 4.3). Every rendering path applies the living-person
 * suppression gate and fails closed:
 *
 * - private rows never render;
 * - dated queries are CAPPED at the study's cutoff year server-side, so
 *   paginated listings and their totals agree;
 * - undated rows are suppressed from public listings entirely (a date that
 *   cannot be read cannot prove the person is not living).
 *
 * Every shortcode renders nothing (never an error) when no public study
 * exists.
 *
 * @package    APOPST_Place_Studies
 * @subpackage APOPST_Place_Studies/public
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public controller.
 *
 * @since 0.1.0
 */
class APOPST_Public {

	/**
	 * Rows per page on the public occurrence index.
	 */
	const PER_PAGE = 50;

	/**
	 * Register the plugin shortcodes (the Phase 1 set, spec 4.3).
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public function register_shortcodes() {
		add_shortcode( 'apopst_study', array( $this, 'sc_study' ) );
		add_shortcode( 'apopst_record_types', array( $this, 'sc_record_types' ) );
		add_shortcode( 'apopst_occurrences', array( $this, 'sc_occurrences' ) );
		add_shortcode( 'apopst_surnames', array( $this, 'sc_surnames' ) );
		add_shortcode( 'apopst_places', array( $this, 'sc_places' ) );
		add_shortcode( 'apopst_place', array( $this, 'sc_place' ) );
		add_shortcode( 'apopst_household', array( $this, 'sc_household' ) );
		add_shortcode( 'apopst_map', array( $this, 'sc_map' ) );
		add_shortcode( 'apopst_contact', array( $this, 'sc_contact' ) );
	}

	// ── [apopst_contact] ─────────────────────────────────────────────────────

	/**
	 * [apopst_contact] - a contact form delivering to the study's contact
	 * address, which is never displayed. Renders only when the study is
	 * public and an address is set.
	 *
	 * CSRF-protected with a nonce. Additional spam defences suit a public,
	 * possibly-cached page: honeypot field + minimum-fill-time trap + per-IP
	 * rate limit.
	 *
	 * @since  1.0
	 * @return string
	 */
	public function sc_contact() {
		$study = $this->public_study();
		if ( ! $study || ! is_email( (string) $study->contact_email ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only result flag.
		$sent = isset( $_GET['apopst_sent'] ) ? sanitize_key( $_GET['apopst_sent'] ) : '';

		$out  = '<div class="apopst-contact" id="apopst-contact">';
		$out .= '<h3>' . esc_html__( 'Contact the study', 'ap-one-place-studies' ) . '</h3>';
		if ( '1' === $sent ) {
			$out .= '<p class="apopst-sent">' . esc_html__( 'Thank you - your message has been sent to the study owner.', 'ap-one-place-studies' ) . '</p></div>';
			return $out;
		}
		if ( '0' === $sent ) {
			$out .= '<p class="apopst-error">' . esc_html__( 'Your message could not be sent - please check the fields and try again.', 'ap-one-place-studies' ) . '</p>';
		}

		$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="apopst-contact-form">';
		$out .= '<input type="hidden" name="action" value="apopst_contact">';
		$out .= wp_nonce_field( 'apopst_contact', 'apopst_contact_nonce', true, false );
		$out .= '<input type="hidden" name="apopst_return" value="' . esc_url( get_permalink() ) . '">';
		$out .= '<input type="hidden" name="apopst_t" value="' . esc_attr( (string) time() ) . '">';
		// Honeypot - hidden from humans, irresistible to bots.
		$out .= '<p class="apopst-hp" aria-hidden="true"><label>' . esc_html__( 'Leave this field empty', 'ap-one-place-studies' ) . '<input type="text" name="apopst_website" tabindex="-1" autocomplete="off"></label></p>';
		$out .= '<p><label>' . esc_html__( 'Your name', 'ap-one-place-studies' ) . '<br><input type="text" name="apopst_name" required maxlength="100"></label></p>';
		$out .= '<p><label>' . esc_html__( 'Your email', 'ap-one-place-studies' ) . '<br><input type="email" name="apopst_email" required maxlength="200"></label></p>';
		$out .= '<p><label>' . esc_html__( 'Message', 'ap-one-place-studies' ) . '<br><textarea name="apopst_message" rows="6" required maxlength="5000"></textarea></label></p>';
		$out .= '<p><button type="submit">' . esc_html__( 'Send message', 'ap-one-place-studies' ) . '</button></p>';
		$out .= '</form></div>';
		return $out;
	}

	/**
	 * Deliver a contact-form message to the study owner (admin-post, priv +
	 * nopriv). The address is never disclosed to the sender.
	 *
	 * @since  1.0
	 * @return void
	 */
	public function handle_contact() {
		$return = isset( $_POST['apopst_return'] ) ? esc_url_raw( wp_unslash( $_POST['apopst_return'] ) ) : home_url( '/' );
		$return = wp_validate_redirect( $return, home_url( '/' ) );

		$fail = function () use ( $return ) {
			wp_safe_redirect( add_query_arg( 'apopst_sent', '0', $return ) . '#apopst-contact' );
			exit;
		};

		// CSRF: verify the form nonce before processing. The honeypot, time
		// trap and per-IP rate limit below are ANTI-SPAM measures, not a
		// substitute.
		$nonce = isset( $_POST['apopst_contact_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['apopst_contact_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'apopst_contact' ) ) {
			$fail();
		}

		$study = $this->public_study();
		if ( ! $study || ! is_email( (string) $study->contact_email ) ) {
			$fail();
		}

		// Honeypot filled, or submitted faster than any human fills 3 fields.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- honeypot; only ever compared to the empty string.
		$honeypot = isset( $_POST['apopst_website'] ) ? trim( (string) wp_unslash( $_POST['apopst_website'] ) ) : '';
		$t        = isset( $_POST['apopst_t'] ) ? absint( $_POST['apopst_t'] ) : 0;
		if ( '' !== $honeypot || ! $t || ( time() - $t ) < 3 ) {
			// Pretend success: give bots nothing to learn from.
			wp_safe_redirect( add_query_arg( 'apopst_sent', '1', $return ) . '#apopst-contact' );
			exit;
		}

		// Per-IP rate limit: 5 messages / 10 minutes.
		$ip_raw = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$bucket = 'apopst_contact_' . md5( $ip_raw );
		$count  = (int) get_transient( $bucket );
		if ( $count >= 5 ) {
			$fail();
		}
		set_transient( $bucket, $count + 1, 10 * MINUTE_IN_SECONDS );

		$name    = isset( $_POST['apopst_name'] ) ? sanitize_text_field( wp_unslash( $_POST['apopst_name'] ) ) : '';
		$email   = isset( $_POST['apopst_email'] ) ? sanitize_email( wp_unslash( $_POST['apopst_email'] ) ) : '';
		$message = isset( $_POST['apopst_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['apopst_message'] ) ) : '';

		if ( '' === $name || ! is_email( $email ) || '' === trim( $message ) ) {
			$fail();
		}

		$subject = sprintf(
			/* translators: 1: study name, 2: sender name */
			__( '[%1$s] Study enquiry from %2$s', 'ap-one-place-studies' ),
			$study->study_name,
			$name
		);
		$body = $message . "\n\n---\n" . sprintf(
			/* translators: 1: sender name, 2: sender email */
			__( 'Sent by %1$s <%2$s> via the study contact form.', 'ap-one-place-studies' ),
			$name,
			$email
		);
		$sent = wp_mail( $study->contact_email, $subject, $body, array( 'Reply-To: ' . $name . ' <' . $email . '>' ) );

		wp_safe_redirect( add_query_arg( 'apopst_sent', $sent ? '1' : '0', $return ) . '#apopst-contact' );
		exit;
	}

	/**
	 * Enqueue the light-touch public stylesheet (structure only; the theme
	 * keeps typography and colour). Cache-busted with filemtime (estate
	 * convention).
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public function enqueue_styles() {
		$css = APOPST_PATH . 'public/css/apopst-public.css';
		if ( file_exists( $css ) ) {
			wp_enqueue_style(
				'apopst-public',
				APOPST_URL . 'public/css/apopst-public.css',
				array(),
				(string) filemtime( $css )
			);
		}
	}

	/**
	 * The site study when it is publicly visible, or null.
	 *
	 * @since  0.1.0
	 * @return object|null
	 */
	private function public_study() {
		$study = APOPST_Pages::current_study();
		return ( $study && ! empty( $study->is_public ) ) ? $study : null;
	}

	/**
	 * Base query args for ALL public occurrence reads - the single visibility
	 * rule in APOPST_Pages::public_query_args(), so every count, page and
	 * aggregation on the public side draws from the same population.
	 *
	 * @since  0.1.0
	 * @param  object $study Study row.
	 * @param  array  $args  Additional filters.
	 * @return array
	 */
	private function public_args( $study, $args = array() ) {
		return APOPST_Pages::public_query_args( $study, $args );
	}

	// ── [apopst_study] ─────────────────────────────────────────────────────────

	/**
	 * [apopst_study] - the study profile: place, scope statement, timeframe,
	 * description and the auto-generated record inventory (spec 4.3).
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public function sc_study() {
		$study = $this->public_study();
		if ( ! $study ) {
			return '';
		}

		$out = '<div class="apopst-study">';

		$facts = array();
		if ( ! empty( $study->primary_place ) ) {
			$facts[] = '<span class="apopst-study-place">' . esc_html( (string) $study->primary_place ) . '</span>';
		}
		if ( ! empty( $study->timeframe ) ) {
			$facts[] = '<span class="apopst-study-timeframe">' . esc_html( (string) $study->timeframe ) . '</span>';
		}
		if ( $facts ) {
			$out .= '<p class="apopst-study-facts">' . implode( ' &middot; ', $facts ) . '</p>';
		}

		if ( ! empty( $study->scope_statement ) ) {
			$out .= '<div class="apopst-study-scope">' . wp_kses_post( wpautop( (string) $study->scope_statement ) ) . '</div>';
		}
		if ( ! empty( $study->description ) ) {
			$out .= '<div class="apopst-study-description">' . wp_kses_post( wpautop( (string) $study->description ) ) . '</div>';
		}

		$out .= $this->render_inventory( $study );
		$out .= '</div>';

		return $out;
	}

	/**
	 * The auto-generated record inventory: one row per record set, from the
	 * core record_sets registry.
	 *
	 * @since  0.1.0
	 * @param  object $study Study row.
	 * @return string
	 */
	private function render_inventory( $study ) {
		if ( ! class_exists( 'AncestorPress\Core\Record_Sets_Table' ) ) {
			return '';
		}
		$sets = \AncestorPress\Core\Record_Sets_Table::get_by_tree( $study->gedcom );
		if ( ! $sets ) {
			return '';
		}

		$out  = '<h3 class="apopst-inventory-title">' . esc_html__( 'Records in this study', 'ap-one-place-studies' ) . '</h3>';
		$out .= '<table class="apopst-inventory"><thead><tr>';
		$out .= '<th scope="col">' . esc_html__( 'Record set', 'ap-one-place-studies' ) . '</th>';
		$out .= '<th scope="col">' . esc_html__( 'Type', 'ap-one-place-studies' ) . '</th>';
		$out .= '<th scope="col">' . esc_html__( 'Coverage', 'ap-one-place-studies' ) . '</th>';
		$out .= '<th scope="col" class="apopst-num">' . esc_html__( 'Rows', 'ap-one-place-studies' ) . '</th>';
		$out .= '</tr></thead><tbody>';

		foreach ( $sets as $set ) {
			// The public row count is the VISIBLE rows in the set, from the
			// same population every other public read uses - not the stored
			// total, which counts suppressed rows too.
			$visible = \AncestorPress\Core\Occurrences_Table::count_by_tree(
				$study->gedcom,
				$this->public_args( $study, array( 'recordsetID' => (string) $set->recordsetID ) )
			);
			$out    .= '<tr>';
			$out    .= '<td>' . esc_html( (string) $set->name ) . '</td>';
			$out    .= '<td>' . esc_html( (string) $set->recordtype ) . '</td>';
			$out    .= '<td>' . esc_html( (string) $set->coverage ) . '</td>';
			$out    .= '<td class="apopst-num">' . esc_html( number_format_i18n( (int) $visible ) ) . '</td>';
			$out    .= '</tr>';
		}
		$out .= '</tbody></table>';

		return $out;
	}

	// ── [apopst_record_types] ──────────────────────────────────────────────────

	/**
	 * [apopst_record_types] - record-type landing: each type with its record
	 * sets and public record count (the dominant navigation axis, spec 4.3).
	 *
	 * Attribute: index_url - the page holding [apopst_occurrences]; when set,
	 * each type links into the index pre-filtered.
	 *
	 * @since  0.1.0
	 * @param  array $atts Shortcode attributes.
	 * @return string
	 */
	public function sc_record_types( $atts ) {
		$study = $this->public_study();
		if ( ! $study ) {
			return '';
		}
		$atts = shortcode_atts( array( 'index_url' => '' ), $atts, 'apopst_record_types' );

		// Types are taken from the visible population too: a type whose only
		// records are suppressed is not announced.
		$types = \AncestorPress\Core\Occurrences_Table::record_types( $study->gedcom, $this->public_args( $study ) );
		if ( ! $types ) {
			return '';
		}
		$sets = \AncestorPress\Core\Record_Sets_Table::get_by_tree( $study->gedcom );

		$out = '<div class="apopst-record-types">';
		foreach ( $types as $type ) {
			$count = \AncestorPress\Core\Occurrences_Table::count_by_tree( $study->gedcom, $this->public_args( $study, array( 'recordtype' => $type ) ) );
			$out  .= '<div class="apopst-record-type">';
			$title = ucfirst( $type );
			if ( '' !== $atts['index_url'] ) {
				$url  = add_query_arg(
					array(
						'apopst_type' => rawurlencode( $type ),
						'apopst_nf'   => wp_create_nonce( 'apopst_public_filter' ),
					),
					$atts['index_url']
				);
				$out .= '<h3><a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a> <span class="apopst-count">(' . esc_html( number_format_i18n( $count ) ) . ')</span></h3>';
			} else {
				$out .= '<h3>' . esc_html( $title ) . ' <span class="apopst-count">(' . esc_html( number_format_i18n( $count ) ) . ')</span></h3>';
			}

			$type_sets = array();
			foreach ( (array) $sets as $set ) {
				if ( (string) $set->recordtype === (string) $type ) {
					$type_sets[] = $set;
				}
			}
			if ( $type_sets ) {
				$out .= '<ul class="apopst-record-type-sets">';
				foreach ( $type_sets as $set ) {
					$label = (string) $set->name;
					if ( ! empty( $set->coverage ) ) {
						$label .= ' — ' . (string) $set->coverage;
					}
					$out .= '<li>' . esc_html( $label ) . '</li>';
				}
				$out .= '</ul>';
			}
			$out .= '</div>';
		}
		$out .= '</div>';

		return $out;
	}

	// ── [apopst_occurrences] ───────────────────────────────────────────────────

	/**
	 * [apopst_occurrences] - the searchable, paginated occurrence index:
	 * filterable by surname/name, record type, year range and place
	 * (spec 4.3 - "the core free-tier value a blog cannot deliver").
	 *
	 * Public filters travel as GET parameters and are honoured only with the
	 * public-filter nonce (the pattern the WordPress.org review required and
	 * approved for AP Family Archive); without it the unfiltered index renders.
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public function sc_occurrences() {
		$study = $this->public_study();
		if ( ! $study ) {
			return '';
		}

		// The filter values are honoured only when the request carries the
		// public-filter nonce (stamped on the filter form and on every link
		// that sets a filter). Without it the unfiltered index renders -
		// nothing is modified either way.
		$nf       = isset( $_GET['apopst_nf'] ) ? sanitize_text_field( wp_unslash( $_GET['apopst_nf'] ) ) : '';
		$filtered = ( '' !== $nf && false !== wp_verify_nonce( $nf, 'apopst_public_filter' ) );
		$f        = array(
			'search' => $filtered && isset( $_GET['apopst_s'] ) ? sanitize_text_field( wp_unslash( $_GET['apopst_s'] ) ) : '',
			'type'   => $filtered && isset( $_GET['apopst_type'] ) ? sanitize_text_field( wp_unslash( $_GET['apopst_type'] ) ) : '',
			'from'   => $filtered && isset( $_GET['apopst_from'] ) ? absint( $_GET['apopst_from'] ) : 0,
			'to'     => $filtered && isset( $_GET['apopst_to'] ) ? absint( $_GET['apopst_to'] ) : 0,
			'place'  => $filtered && isset( $_GET['apopst_place'] ) ? sanitize_text_field( wp_unslash( $_GET['apopst_place'] ) ) : '',
			'pg'     => $filtered && isset( $_GET['apopst_pg'] ) ? max( 1, absint( $_GET['apopst_pg'] ) ) : 1,
		);

		$args = array();
		if ( '' !== $f['search'] ) {
			$args['search'] = $f['search'];
		}
		if ( '' !== $f['type'] ) {
			$args['recordtype'] = $f['type'];
		}
		if ( $f['from'] > 0 ) {
			$args['year_from'] = $f['from'];
		}
		if ( $f['to'] > 0 ) {
			$args['year_to'] = $f['to'];
		}
		if ( '' !== $f['place'] ) {
			$args['place_search'] = $f['place'];
		}
		$args = $this->public_args( $study, $args );

		$total = \AncestorPress\Core\Occurrences_Table::count_by_tree( $study->gedcom, $args );
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$paged = min( $f['pg'], $pages );

		$rows = \AncestorPress\Core\Occurrences_Table::get_by_tree(
			$study->gedcom,
			$args + array(
				'limit'  => self::PER_PAGE,
				'offset' => ( $paged - 1 ) * self::PER_PAGE,
			)
		);
		// Belt and braces: the query is already capped, but the gate has the
		// final word on every row that renders.
		$rows = APOPST_Pages::filter_public( $rows, $study );

		$out = '<div class="apopst-occurrences">';

		// Filter bar.
		$out .= '<form method="get" class="apopst-index-filters">';
		$out .= '<input type="hidden" name="apopst_nf" value="' . esc_attr( wp_create_nonce( 'apopst_public_filter' ) ) . '">';
		$out .= '<input type="search" name="apopst_s" placeholder="' . esc_attr__( 'Surname or name…', 'ap-one-place-studies' ) . '" value="' . esc_attr( $f['search'] ) . '"> ';
		$out .= '<select name="apopst_type"><option value="">' . esc_html__( 'All record types', 'ap-one-place-studies' ) . '</option>';
		foreach ( \AncestorPress\Core\Occurrences_Table::record_types( $study->gedcom, $this->public_args( $study ) ) as $t ) {
			$out .= '<option value="' . esc_attr( $t ) . '"' . selected( $f['type'], $t, false ) . '>' . esc_html( ucfirst( $t ) ) . '</option>';
		}
		$out .= '</select> ';
		$out .= '<input type="number" name="apopst_from" class="apopst-year" placeholder="' . esc_attr__( 'From', 'ap-one-place-studies' ) . '" value="' . esc_attr( $f['from'] ? (string) $f['from'] : '' ) . '"> ';
		$out .= '<input type="number" name="apopst_to" class="apopst-year" placeholder="' . esc_attr__( 'To', 'ap-one-place-studies' ) . '" value="' . esc_attr( $f['to'] ? (string) $f['to'] : '' ) . '"> ';
		$out .= '<input type="text" name="apopst_place" placeholder="' . esc_attr__( 'Place…', 'ap-one-place-studies' ) . '" value="' . esc_attr( $f['place'] ) . '"> ';
		$out .= '<button type="submit">' . esc_html__( 'Search', 'ap-one-place-studies' ) . '</button>';
		$out .= '</form>';

		if ( ! $rows ) {
			$out .= '<p class="apopst-empty">' . esc_html__( 'No records match.', 'ap-one-place-studies' ) . '</p></div>';
			return $out;
		}

		$out .= '<p class="apopst-index-total">' . sprintf(
			/* translators: %s: record count. */
			esc_html( _n( '%s record', '%s records', $total, 'ap-one-place-studies' ) ),
			esc_html( number_format_i18n( $total ) )
		) . '</p>';

		$out .= '<table class="apopst-index"><thead><tr>';
		$out .= '<th scope="col">' . esc_html__( 'Name', 'ap-one-place-studies' ) . '</th>';
		$out .= '<th scope="col">' . esc_html__( 'Date', 'ap-one-place-studies' ) . '</th>';
		$out .= '<th scope="col">' . esc_html__( 'Record', 'ap-one-place-studies' ) . '</th>';
		$out .= '<th scope="col">' . esc_html__( 'Place', 'ap-one-place-studies' ) . '</th>';
		$out .= '<th scope="col">' . esc_html__( 'Detail', 'ap-one-place-studies' ) . '</th>';
		$out .= '</tr></thead><tbody>';

		foreach ( $rows as $o ) {
			$detail = array();
			foreach ( array( 'age_recorded', 'occupation_recorded', 'relation_recorded' ) as $fld ) {
				if ( ! empty( $o->{$fld} ) ) {
					$detail[] = (string) $o->{$fld};
				}
			}
			$out .= '<tr>';
			$out .= '<td>' . esc_html( (string) $o->name_recorded ) . '</td>';
			$out .= '<td>' . esc_html( (string) $o->eventdate ) . '</td>';
			$out .= '<td>' . esc_html( (string) $o->recordtype ) . '</td>';
			$out .= '<td>' . esc_html( (string) $o->place_recorded ) . '</td>';
			$out .= '<td>' . esc_html( implode( ' · ', $detail ) ) . '</td>';
			$out .= '</tr>';
		}
		$out .= '</tbody></table>';

		// Pagination (preserves filters).
		if ( $pages > 1 ) {
			$out .= '<nav class="apopst-pagination">';
			for ( $p = 1; $p <= $pages; $p++ ) {
				if ( $p === $paged ) {
					$out .= '<span class="apopst-page-current">' . esc_html( (string) $p ) . '</span> ';
				} elseif ( $p <= 2 || $p > $pages - 2 || abs( $p - $paged ) <= 2 ) {
					$url  = add_query_arg(
						array_filter(
							array(
								'apopst_s'     => $f['search'],
								'apopst_type'  => $f['type'],
								'apopst_from'  => $f['from'] ? $f['from'] : null,
								'apopst_to'    => $f['to'] ? $f['to'] : null,
								'apopst_place' => $f['place'],
								'apopst_pg'    => $p,
								'apopst_nf'    => wp_create_nonce( 'apopst_public_filter' ),
							)
						)
					);
					$out .= '<a href="' . esc_url( $url ) . '">' . esc_html( (string) $p ) . '</a> ';
				} elseif ( 3 === $p || $p === $pages - 2 ) {
					$out .= '<span class="apopst-page-gap">…</span> ';
				}
			}
			$out .= '</nav>';
		}

		$out .= '</div>';
		return $out;
	}

	// ── [apopst_surnames] ──────────────────────────────────────────────────────

	/**
	 * [apopst_surnames] - the auto-generated surname index, spellings grouped
	 * via the core name_group tag (spec 4.3).
	 *
	 * Attribute: index_url - the page holding [apopst_occurrences]; when set,
	 * each surname links into the index pre-filtered.
	 *
	 * @since  0.1.0
	 * @param  array $atts Shortcode attributes.
	 * @return string
	 */
	public function sc_surnames( $atts ) {
		$study = $this->public_study();
		if ( ! $study ) {
			return '';
		}
		$atts = shortcode_atts( array( 'index_url' => '' ), $atts, 'apopst_surnames' );

		$groups = \AncestorPress\Core\Occurrences_Table::counts_by_name( $study->gedcom, $this->public_args( $study, array( 'limit' => 500 ) ) );
		if ( ! $groups ) {
			return '';
		}

		// Alphabetical for an index (the query returns by count).
		usort(
			$groups,
			function ( $a, $b ) {
				return strcasecmp( (string) $a->name, (string) $b->name );
			}
		);

		$out = '<div class="apopst-surnames"><ul class="apopst-surname-list">';
		foreach ( $groups as $g ) {
			$label     = (string) $g->name;
			$spellings = array_filter( explode( '|', (string) $g->spellings ) );
			if ( count( $spellings ) > 1 ) {
				$label .= ' (' . implode( ', ', $spellings ) . ')';
			}
			$count = ' <span class="apopst-count">' . esc_html( number_format_i18n( (int) $g->total ) ) . '</span>';
			if ( '' !== $atts['index_url'] ) {
				$url  = add_query_arg(
					array(
						'apopst_s'  => rawurlencode( (string) $g->name ),
						'apopst_nf' => wp_create_nonce( 'apopst_public_filter' ),
					),
					$atts['index_url']
				);
				$out .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>' . $count . '</li>';
			} else {
				$out .= '<li>' . esc_html( $label ) . $count . '</li>';
			}
		}
		$out .= '</ul></div>';

		return $out;
	}

	// ── [apopst_places] / [apopst_place] ────────────────────────────────────────

	/**
	 * [apopst_places] - the place hierarchy. Renders the tree; when
	 * ?apopst_place=N is present, renders that place's page instead (so one
	 * WordPress page serves the whole gazetteer).
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public function sc_places() {
		$study = $this->public_study();
		if ( ! $study ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public read-only routing.
		$place_id = isset( $_GET['apopst_place'] ) ? absint( $_GET['apopst_place'] ) : 0;
		if ( $place_id ) {
			return $this->render_place( $study, $place_id, true );
		}

		$places = \AncestorPress\Core\Places_Table::get_by_tree( $study->gedcom );
		if ( ! $places ) {
			return '';
		}
		$by_parent = array();
		foreach ( $places as $p ) {
			$by_parent[ (int) $p->parent_id ][] = $p;
		}

		return '<div class="apopst-places">' . $this->render_place_branch( $by_parent, 0, 0 ) . '</div>';
	}

	/**
	 * One level of the public place tree.
	 *
	 * @since  0.1.0
	 * @param  array $by_parent Children indexed by parent id.
	 * @param  int   $parent_id Parent id.
	 * @param  int   $depth     Depth.
	 * @return string
	 */
	private function render_place_branch( $by_parent, $parent_id, $depth ) {
		if ( $depth > 5 || empty( $by_parent[ $parent_id ] ) ) {
			return '';
		}
		$out = '<ul class="apopst-place-tree">';
		foreach ( $by_parent[ $parent_id ] as $p ) {
			$url  = add_query_arg( 'apopst_place', (int) $p->id );
			$out .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( (string) $p->place ) . '</a>';
			if ( ! empty( $p->place_type ) ) {
				$out .= ' <span class="apopst-place-type">' . esc_html( (string) $p->place_type ) . '</span>';
			}
			$out .= $this->render_place_branch( $by_parent, (int) $p->id, $depth + 1 );
			$out .= '</li>';
		}
		return $out . '</ul>';
	}

	/**
	 * [apopst_place id=N] - one place's page: details, children, and its
	 * occupancy/occurrence listing (spec 4.3 - occupancy over time is a
	 * query over occurrences at that place, not a subsystem).
	 *
	 * @since  0.1.0
	 * @param  array $atts Shortcode attributes.
	 * @return string
	 */
	public function sc_place( $atts ) {
		$study = $this->public_study();
		if ( ! $study ) {
			return '';
		}
		$atts     = shortcode_atts( array( 'id' => 0 ), $atts, 'apopst_place' );
		$place_id = absint( $atts['id'] );
		if ( ! $place_id ) {
			return '';
		}
		return $this->render_place( $study, $place_id, false );
	}

	/**
	 * A place page body.
	 *
	 * @since  0.1.0
	 * @param  object $study     Study row.
	 * @param  int    $place_id  Place row id.
	 * @param  bool   $back_link Whether to append a back-to-gazetteer link.
	 * @return string
	 */
	private function render_place( $study, $place_id, $back_link ) {
		$place = \AncestorPress\Core\Places_Table::get( $place_id );
		if ( ! $place || $place->gedcom !== $study->gedcom ) {
			return '';
		}

		$out  = '<div class="apopst-place">';
		$out .= '<h2 class="apopst-place-title">' . esc_html( (string) $place->place ) . '</h2>';
		if ( ! empty( $place->place_type ) ) {
			$out .= '<p class="apopst-place-type">' . esc_html( ucfirst( (string) $place->place_type ) ) . '</p>';
		}
		if ( ! empty( $place->boundary_notes ) ) {
			$out .= '<div class="apopst-place-boundary">' . wp_kses_post( wpautop( (string) $place->boundary_notes ) ) . '</div>';
		}
		if ( ! empty( $place->notes ) ) {
			$out .= '<div class="apopst-place-notes">' . wp_kses_post( wpautop( (string) $place->notes ) ) . '</div>';
		}
		if ( ! empty( $place->external_map_url ) ) {
			$out .= '<p><a class="apopst-place-map" href="' . esc_url( (string) $place->external_map_url ) . '" rel="noopener noreferrer" target="_blank">' . esc_html__( 'View on map', 'ap-one-place-studies' ) . '</a></p>';
		}

		// Children (streets within the place, properties within the street).
		$children = \AncestorPress\Core\Places_Table::get_children( $study->gedcom, $place_id );
		if ( $children ) {
			$out .= '<h3>' . esc_html__( 'Within this place', 'ap-one-place-studies' ) . '</h3><ul class="apopst-place-children">';
			foreach ( $children as $c ) {
				$url  = add_query_arg( 'apopst_place', (int) $c->id );
				$out .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( (string) $c->place ) . '</a></li>';
			}
			$out .= '</ul>';
		}

		// Occupancy / occurrence listing, chronological.
		$args = $this->public_args( $study, array( 'placeID' => (string) $place_id ) );
		$rows = \AncestorPress\Core\Occurrences_Table::get_by_tree(
			$study->gedcom,
			$args + array(
				'orderby' => 'eventdate',
				'limit'   => 500,
			)
		);
		$rows = APOPST_Pages::filter_public( $rows, $study );
		if ( $rows ) {
			$out .= '<h3>' . esc_html__( 'Records at this place', 'ap-one-place-studies' ) . '</h3>';
			$out .= '<table class="apopst-index"><thead><tr>';
			$out .= '<th scope="col">' . esc_html__( 'Date', 'ap-one-place-studies' ) . '</th>';
			$out .= '<th scope="col">' . esc_html__( 'Name', 'ap-one-place-studies' ) . '</th>';
			$out .= '<th scope="col">' . esc_html__( 'Record', 'ap-one-place-studies' ) . '</th>';
			$out .= '<th scope="col">' . esc_html__( 'Detail', 'ap-one-place-studies' ) . '</th>';
			$out .= '</tr></thead><tbody>';
			foreach ( $rows as $o ) {
				$detail = array();
				foreach ( array( 'age_recorded', 'occupation_recorded', 'relation_recorded' ) as $fld ) {
					if ( ! empty( $o->{$fld} ) ) {
						$detail[] = (string) $o->{$fld};
					}
				}
				$out .= '<tr>';
				$out .= '<td>' . esc_html( (string) $o->eventdate ) . '</td>';
				$out .= '<td>' . esc_html( (string) $o->name_recorded ) . '</td>';
				$out .= '<td>' . esc_html( (string) $o->recordtype ) . '</td>';
				$out .= '<td>' . esc_html( implode( ' · ', $detail ) ) . '</td>';
				$out .= '</tr>';
			}
			$out .= '</tbody></table>';
		}

		if ( $back_link ) {
			$out .= '<p><a href="' . esc_url( remove_query_arg( 'apopst_place' ) ) . '">&larr; ' . esc_html__( 'All places', 'ap-one-place-studies' ) . '</a></p>';
		}

		$out .= '</div>';
		return $out;
	}

	// ── [apopst_household] ─────────────────────────────────────────────────────

	/**
	 * [apopst_household] - a census household as a unit (spec 4.3).
	 *
	 * Attributes: set (record-set key), ref (household reference). Both fall
	 * back to ?apopst_set= and ?apopst_hh= query parameters, so one page can
	 * list a record set's households and show each one. Without a ref, the
	 * household inventory for the set renders; with one, its members render
	 * in schedule order.
	 *
	 * @since  0.1.0
	 * @param  array $atts Shortcode attributes.
	 * @return string
	 */
	public function sc_household( $atts ) {
		$study = $this->public_study();
		if ( ! $study ) {
			return '';
		}
		$atts = shortcode_atts(
			array(
				'set' => '',
				'ref' => '',
			),
			$atts,
			'apopst_household'
		);

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public read-only routing.
		$set = '' !== $atts['set'] ? $atts['set'] : ( isset( $_GET['apopst_set'] ) ? sanitize_text_field( wp_unslash( $_GET['apopst_set'] ) ) : '' );
		$ref = '' !== $atts['ref'] ? $atts['ref'] : ( isset( $_GET['apopst_hh'] ) ? sanitize_text_field( wp_unslash( $_GET['apopst_hh'] ) ) : '' );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( '' === $set ) {
			// No set chosen: list the census record sets to pick from.
			$sets = \AncestorPress\Core\Record_Sets_Table::get_by_tree( $study->gedcom );
			if ( ! $sets ) {
				return '';
			}
			$out = '<div class="apopst-households"><ul class="apopst-household-sets">';
			foreach ( $sets as $s ) {
				if ( 'census' !== (string) $s->recordtype ) {
					continue;
				}
				$url  = add_query_arg( 'apopst_set', rawurlencode( (string) $s->recordsetID ) );
				$out .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( (string) $s->name ) . '</a></li>';
			}
			$out .= '</ul></div>';
			return $out;
		}

		if ( '' === $ref ) {
			// Household inventory for the set.
			$households = \AncestorPress\Core\Occurrences_Table::households_by_record_set(
				$study->gedcom,
				$set,
				$this->public_args( $study, array() )
			);
			if ( ! $households ) {
				return '';
			}
			$out  = '<div class="apopst-households">';
			$out .= '<table class="apopst-index"><thead><tr>';
			$out .= '<th scope="col">' . esc_html__( 'Household', 'ap-one-place-studies' ) . '</th>';
			$out .= '<th scope="col">' . esc_html__( 'Head', 'ap-one-place-studies' ) . '</th>';
			$out .= '<th scope="col" class="apopst-num">' . esc_html__( 'Members', 'ap-one-place-studies' ) . '</th>';
			$out .= '</tr></thead><tbody>';
			foreach ( $households as $h ) {
				$label = ( '' === (string) $h->household_ref ) ? __( '(ungrouped rows)', 'ap-one-place-studies' ) : (string) $h->household_ref;
				$url   = add_query_arg(
					array(
						'apopst_set' => rawurlencode( $set ),
						'apopst_hh'  => rawurlencode( (string) $h->household_ref ),
					)
				);
				$out  .= '<tr>';
				$out  .= '<td>' . ( '' === (string) $h->household_ref ? esc_html( $label ) : '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>' ) . '</td>';
				$out  .= '<td>' . esc_html( (string) $h->householder ) . '</td>';
				$out  .= '<td class="apopst-num">' . esc_html( number_format_i18n( (int) $h->total ) ) . '</td>';
				$out  .= '</tr>';
			}
			$out .= '</tbody></table></div>';
			return $out;
		}

		// One household's members, in entry (schedule) order.
		$args = $this->public_args(
			$study,
			array(
				'recordsetID'   => $set,
				'household_ref' => $ref,
			)
		);
		$rows = \AncestorPress\Core\Occurrences_Table::get_by_tree(
			$study->gedcom,
			$args + array(
				'orderby' => 'id',
				'limit'   => 100,
			)
		);
		$rows = APOPST_Pages::filter_public( $rows, $study );
		if ( ! $rows ) {
			return '';
		}

		$out  = '<div class="apopst-household">';
		$out .= '<h3>' . sprintf(
			/* translators: %s: household reference. */
			esc_html__( 'Household %s', 'ap-one-place-studies' ),
			esc_html( $ref )
		) . '</h3>';
		if ( ! empty( $rows[0]->place_recorded ) ) {
			$out .= '<p class="apopst-household-place">' . esc_html( (string) $rows[0]->place_recorded ) . '</p>';
		}
		$out .= '<table class="apopst-index"><thead><tr>';
		$out .= '<th scope="col">' . esc_html__( 'Name', 'ap-one-place-studies' ) . '</th>';
		$out .= '<th scope="col">' . esc_html__( 'Relation', 'ap-one-place-studies' ) . '</th>';
		$out .= '<th scope="col">' . esc_html__( 'Condition', 'ap-one-place-studies' ) . '</th>';
		$out .= '<th scope="col">' . esc_html__( 'Age', 'ap-one-place-studies' ) . '</th>';
		$out .= '<th scope="col">' . esc_html__( 'Occupation', 'ap-one-place-studies' ) . '</th>';
		$out .= '<th scope="col">' . esc_html__( 'Birthplace', 'ap-one-place-studies' ) . '</th>';
		$out .= '</tr></thead><tbody>';
		foreach ( $rows as $o ) {
			$out .= '<tr>';
			$out .= '<td>' . esc_html( (string) $o->name_recorded ) . '</td>';
			$out .= '<td>' . esc_html( (string) $o->relation_recorded ) . '</td>';
			$out .= '<td>' . esc_html( (string) $o->condition_recorded ) . '</td>';
			$out .= '<td>' . esc_html( (string) $o->age_recorded ) . '</td>';
			$out .= '<td>' . esc_html( (string) $o->occupation_recorded ) . '</td>';
			$out .= '<td>' . esc_html( (string) $o->birthplace_recorded ) . '</td>';
			$out .= '</tr>';
		}
		$out .= '</tbody></table>';
		$out .= '<p><a href="' . esc_url( remove_query_arg( 'apopst_hh' ) ) . '">&larr; ' . esc_html__( 'All households', 'ap-one-place-studies' ) . '</a></p>';
		$out .= '</div>';
		return $out;
	}

	// ── [apopst_map] ───────────────────────────────────────────────────────────

	/**
	 * Embed hosts allowed in the [apopst_map] iframe (spec 4.3: Google My
	 * Maps, NLS layers, OSM). Anything else renders as a link, never a
	 * frame.
	 *
	 * @var string[]
	 */
	const EMBED_HOSTS = array(
		'www.google.com',
		'google.com',
		'maps.google.com',
		'maps.nls.uk',
		'www.openstreetmap.org',
		'openstreetmap.org',
		'umap.openstreetmap.fr',
	);

	/**
	 * [apopst_map] - a static map image and/or an external-map embed
	 * (spec 4.3: no georeferencing subsystem).
	 *
	 * Attributes: image (URL or attachment ID), alt, caption, link
	 * (external map URL rendered as a link), embed (whitelisted-host iframe
	 * URL), height (embed height, px).
	 *
	 * @since  0.1.0
	 * @param  array $atts Shortcode attributes.
	 * @return string
	 */
	public function sc_map( $atts ) {
		$study = $this->public_study();
		if ( ! $study ) {
			return '';
		}
		$atts = shortcode_atts(
			array(
				'image'   => '',
				'alt'     => '',
				'caption' => '',
				'link'    => '',
				'embed'   => '',
				'height'  => 480,
			),
			$atts,
			'apopst_map'
		);

		$out = '<figure class="apopst-map">';

		if ( '' !== $atts['image'] ) {
			if ( is_numeric( $atts['image'] ) ) {
				$out .= wp_get_attachment_image( (int) $atts['image'], 'large', false, array( 'class' => 'apopst-map-image' ) );
			} else {
				$out .= '<img class="apopst-map-image" src="' . esc_url( $atts['image'] ) . '" alt="' . esc_attr( $atts['alt'] ) . '">';
			}
		}

		if ( '' !== $atts['embed'] ) {
			$host = strtolower( (string) wp_parse_url( $atts['embed'], PHP_URL_HOST ) );
			if ( in_array( $host, self::EMBED_HOSTS, true ) ) {
				$out .= '<iframe class="apopst-map-embed" src="' . esc_url( $atts['embed'] ) . '" height="' . esc_attr( (string) max( 200, (int) $atts['height'] ) ) . '" style="width:100%;border:0" loading="lazy" title="' . esc_attr__( 'Map', 'ap-one-place-studies' ) . '"></iframe>';
			} else {
				$out .= '<p><a href="' . esc_url( $atts['embed'] ) . '" rel="noopener noreferrer" target="_blank">' . esc_html__( 'View map', 'ap-one-place-studies' ) . '</a></p>';
			}
		}

		if ( '' !== $atts['link'] ) {
			$out .= '<p><a class="apopst-map-link" href="' . esc_url( $atts['link'] ) . '" rel="noopener noreferrer" target="_blank">' . esc_html__( 'Open the full map', 'ap-one-place-studies' ) . '</a></p>';
		}

		if ( '' !== $atts['caption'] ) {
			$out .= '<figcaption>' . esc_html( $atts['caption'] ) . '</figcaption>';
		}

		$out .= '</figure>';
		return $out;
	}
}
