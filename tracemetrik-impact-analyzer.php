<?php
/**
 * Plugin Name: TraceMetrik – WordPress Performance & Impact Analyzer
 * Description: Monitor WordPress performance, investigate plugin impact, compare diagnostic snapshots and export reports to CSV.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Riddhi Chand Sharma
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: tracemetrik-impact-analyzer
 *
 * @package WP_Impact_Analyzer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// Avoid redeclaration if an earlier TraceMetrik release is still active.
if ( class_exists( 'TraceMetrik_Monitor', false ) ) {
	return;
}
require_once __DIR__ . '/includes/class-wpia-monitor.php';
require_once __DIR__ . '/includes/class-wpia-evidence.php';
require_once __DIR__ . '/includes/class-wpia-profile.php';
// Register only one generation of the analyzer, even during migration.
add_action( 'plugins_loaded', static function () {
	if ( class_exists( 'WPIA_Monitor', false ) || class_exists( 'ImpactScope_Monitor', false ) ) {
		add_action( 'admin_notices', static function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Deactivate the previous analyzer version to enable TraceMetrik. Do not delete it until your scan history is backed up.', 'tracemetrik-impact-analyzer' ) . '</p></div>';
			}
		} );
		return;
	}
	TraceMetrik_Monitor::init();
}, -10 );
