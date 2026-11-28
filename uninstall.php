<?php
/**
 * Remove plugin data on uninstall for the current site.
 *
 * @package WP_Impact_Analyzer
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'wpia_history' );
delete_option( 'wpia_scans' );
delete_transient( 'wpia_probe_token' );
delete_transient( 'wpia_probe_result' );
delete_transient( 'wpia_scan_lock' );
