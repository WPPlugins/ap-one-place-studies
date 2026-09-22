<?php
/**
 * AP One-Place Studies - Deactivator
 *
 * Deactivation is deliberately non-destructive: no tables or options are
 * touched (spec-00 Section 8 - core data is collectively owned; plugin data
 * deletion is governed by the apopst_delete_data_on_uninstall option at
 * UNINSTALL time, see uninstall.php).
 *
 * @package    APOPST_Place_Studies
 * @subpackage APOPST_Place_Studies/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deactivation routines (deliberately non-destructive).
 *
 * @since 0.1.0
 */
class APOPST_Deactivator {

	/**
	 * Nothing destructive happens here by design.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// The study profile CPT registers rewrites; flush so its permalinks
		// disappear cleanly while the plugin is inactive.
		flush_rewrite_rules();
		wp_clear_scheduled_hook( 'apopst_purge_stale' );
	}
}
