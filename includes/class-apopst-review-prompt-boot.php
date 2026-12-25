<?php
/**
 * AP One-Place Studies wiring for the vendored BWD Review Prompt.
 *
 * ALL AP One-Place Studies-specific configuration for the WordPress.org review ask lives
 * here: the module in includes/review-prompt/ is host-agnostic and vendored
 * VERBATIM from its canonical home (01-Plugin-Repos/70-Shared-Modules/
 * bwd-review-prompt) - never edit the vendored copy in place.
 *
 * It behaves identically for every user and every edition: it offers nothing
 * in return for a review and sends nothing anywhere.
 * Everyone who is asked gets the same ask and the same link to help.
 *
 * SUCCESS MOMENT: A place study holds at least 10 records across its record
 * sets. Record sets live in the shared core table, which AP One-Name Studies
 * also writes, so the join on this plugin's own studies table keeps the two
 * apart. RS0 is COUNTED: it is the manual AND legacy set, so on an install
 * upgraded from before record sets existed, every earlier import lives there.
 *
 * The ask also waits for 7 days after first use, for the user's own screens of
 * this plugin, and for any Freemius opt-in to be finished; the AncestorPress
 * plugins share one cooldown ('family' => 'ancestorpress'), so someone running
 * several of them is asked by one at a time.
 *
 * @package APOPST_One_Place_Studies
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class APOPST_Review_Prompt_Boot
 */
class APOPST_Review_Prompt_Boot {

	/**
	 * WordPress.org slug: keys the stored answers and builds the review link.
	 *
	 * @var string
	 */
	const SLUG = 'ap-one-place-studies';

	/**
	 * Register this plugin's vendored module copy with the newest-wins loader
	 * and schedule the config queue. Registration only: the config carries
	 * translated strings, so it is queued on `init`.
	 *
	 * @return void
	 */
	public static function register() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		require_once APOPST_PATH . 'includes/review-prompt/review-prompt.php';
		add_action( 'init', array( __CLASS__, 'init' ), 5 );
	}

	/**
	 * Queue AP One-Place Studies's config.
	 *
	 * @return void
	 */
	public static function init() {
		static $queued = false;
		if ( $queued || ! class_exists( '\BlackWhiteDigital\ReviewPrompt\Loader' ) ) {
			return;
		}
		$queued = true;

		\BlackWhiteDigital\ReviewPrompt\Loader::queue(
			array(
				'slug'             => self::SLUG,
				'name'             => __( 'AP One-Place Studies', 'ap-one-place-studies' ),
				'family'           => 'ancestorpress',
				'screen_check'     => array( 'APOPST_Support_Copilot_Boot', 'is_plugin_screen' ),
				'capability'       => self::capability(),
				'capability_check' => array( __CLASS__, 'user_can' ),
				'success'          => array( __CLASS__, 'has_succeeded' ),
				'suppress'         => array( __CLASS__, 'opt_in_pending' ),
				'enabled'          => array( __CLASS__, 'enabled' ),
				'help_url'         => admin_url( 'admin.php?page=apopst-support' ),
				'strings'          => self::strings(),
			)
		);
	}

	/**
	 * The capability that may be asked: the one this plugin's own screens use.
	 *
	 * @return string
	 */
	public static function capability() {
		return class_exists( 'APOPST_Admin' ) ? APOPST_Admin::cap( 'menu' ) : 'manage_options';
	}

	/**
	 * Capability check for the module, resolved at check time.
	 *
	 * @param string $capability Ignored: the plugin's own capability applies.
	 * @return bool
	 */
	public static function user_can( $capability = '' ) {
		unset( $capability );
		return current_user_can( self::capability() );
	}

	/**
	 * Pre-translated strings for the notice.
	 *
	 * @return array<string,string>
	 */
	public static function strings() {
		return array(
			'message'   => sprintf(
				/* translators: %s: plugin name. */
				__( 'Has %s been useful? A short review on WordPress.org helps other one-place researchers find it.', 'ap-one-place-studies' ),
				__( 'AP One-Place Studies', 'ap-one-place-studies' )
			),
			'review'    => __( 'Leave a review', 'ap-one-place-studies' ),
			'later'     => __( 'Maybe later', 'ap-one-place-studies' ),
			'never'     => __( 'Don\'t ask again', 'ap-one-place-studies' ),
			'dismiss'   => __( 'Dismiss this notice.', 'ap-one-place-studies' ),
			'new_tab'   => __( '(opens in a new tab)', 'ap-one-place-studies' ),
			'help_lead' => __( 'Something not working?', 'ap-one-place-studies' ),
			'help'      => __( 'Get help', 'ap-one-place-studies' ),
		);
	}

	/**
	 * The success moment (see the file docblock). One cheap query; the module
	 * caches the answer for a day and only asks on this plugin's own screens.
	 *
	 * @return bool
	 */
	public static function has_succeeded() {
		global $wpdb;
		if ( ! class_exists( '\AncestorPress\Core\Table_Map' ) || ! class_exists( 'APOPST_DB' ) ) {
			return false;
		}
		$sets    = \AncestorPress\Core\Table_Map::name( 'record_sets' );
		$studies = APOPST_DB::studies();
		if ( ! self::table_exists( $sets ) || ! self::table_exists( $studies ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one query, cached for a day by the module; identifiers via %i.
		$records = $wpdb->get_var( $wpdb->prepare( 'SELECT SUM( rs.row_count ) FROM %i rs INNER JOIN %i s ON s.gedcom = rs.gedcom', $sets, $studies ) );
		return (int) $records >= 10;
	}

	/**
	 * Whether to ask at all. Return false from the filter below to switch the
	 * review prompt off for this plugin; define BWDRP_DISABLE as true in
	 * wp-config.php to switch it off for every plugin that carries the module.
	 *
	 * @return bool
	 */
	public static function enabled() {
		/**
		 * Filters whether this plugin may ask for a WordPress.org review.
		 *
		 * @param bool $enabled Default true.
		 */
		return (bool) apply_filters( 'apopst_review_prompt_enabled', true );
	}

	/**
	 * Skip the ask on the Freemius opt-in (connect) screen. It takes over this
	 * plugin's own top-level page, so no screen id can exclude it. Only that
	 * screen: a site that never finished the opt-in is still asked on every
	 * other screen of the plugin, or it would never be asked at all.
	 *
	 * @return bool
	 */
	public static function opt_in_pending() {
		if ( ! function_exists( 'apopst_fs' ) ) {
			return false;
		}
		$fs = apopst_fs();
		return is_object( $fs ) && method_exists( $fs, 'is_activation_page' ) && $fs->is_activation_page();
	}

	/**
	 * Does a table exist? The success query must not run against a table a
	 * blocked or failed setup never created.
	 *
	 * @param string $table Fully qualified table name.
	 * @return bool
	 */
	private static function table_exists( $table ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema probe; the result is cached for a day by the module.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Uninstall: remove this plugin's first-seen record and only its own key
	 * from each user's stored answers - the rest belongs to the other plugins
	 * that ask.
	 *
	 * @return void
	 */
	public static function uninstall() {
		require_once APOPST_PATH . 'includes/review-prompt/review-prompt.php';
		\BlackWhiteDigital\ReviewPrompt\Loader::boot();
		if ( class_exists( '\BlackWhiteDigital\ReviewPrompt\Prompt' ) ) {
			\BlackWhiteDigital\ReviewPrompt\Prompt::forget( self::SLUG );
		}
	}
}
