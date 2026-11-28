<?php
/**
 * Diagnostic monitoring and administration.
 *
 * @package WP_Impact_Analyzer
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TraceMetrik_Monitor {
	const HISTORY = 'wpia_history';
	const SCANS = 'wpia_scans';
	const TOKEN = 'wpia_probe_token';
	const LIMIT = 30;
	private static $probe = false;
	private static $start = 0;

	/** Register hooks. */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wpia_scan', array( __CLASS__, 'scan' ) );
		add_action( 'admin_post_wpia_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_wpia_clear', array( __CLASS__, 'clear' ) );
		add_action( 'activated_plugin', array( __CLASS__, 'activated' ), 10, 2 );
		add_action( 'deactivated_plugin', array( __CLASS__, 'deactivated' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'upgraded' ), 10, 2 );
		add_action( 'deleted_plugin', array( __CLASS__, 'deleted' ), 10, 2 );
		add_action( 'plugins_loaded', array( __CLASS__, 'probe' ), 0 );
	}

	/** Store bounded records without autoloading them. */
	private static function append( $key, $record ) {
		$rows = get_option( $key, array() );
		$rows = is_array( $rows ) ? $rows : array();
		array_unshift( $rows, $record );
		update_option( $key, array_slice( $rows, 0, self::LIMIT ), false );
	}

	private static function activity( $event, $plugin ) {
		self::append( self::HISTORY, array( 'time' => time(), 'event' => $event, 'plugin' => sanitize_text_field( $plugin ) ) );
	}

	public static function activated( $plugin, $network ) {
		self::activity( $network ? 'network_activated' : 'activated', $plugin );
	}
	public static function deactivated( $plugin, $network ) {
		self::activity( $network ? 'network_deactivated' : 'deactivated', $plugin );
	}
	public static function deleted( $plugin, $success ) {
		if ( $success ) {
			self::activity( 'deleted', $plugin );
		}
	}
	public static function upgraded( $upgrader, $options ) {
		if ( empty( $options['type'] ) || 'plugin' !== $options['type'] || empty( $options['action'] ) ) {
			return;
		}
		$plugins = isset( $options['plugins'] ) ? (array) $options['plugins'] : array();
		if ( isset( $options['plugin'] ) ) {
			$plugins[] = $options['plugin'];
		}
		foreach ( array_unique( $plugins ) as $plugin ) {
			self::activity( sanitize_key( $options['action'] ), $plugin );
		}
	}

	/** Authenticate a short-lived, same-site diagnostic request. */
	public static function probe() {
		if ( empty( $_SERVER['HTTP_X_WPIA_PROBE'] ) || ! is_string( $_SERVER['HTTP_X_WPIA_PROBE'] ) ) {
			return;
		}
		$provided = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WPIA_PROBE'] ) );
		$expected = get_transient( self::TOKEN );
		if ( ! is_string( $expected ) || ! hash_equals( $expected, hash( 'sha256', $provided ) ) ) {
			return;
		}
		delete_transient( self::TOKEN );
		self::$probe = true;
		add_action( 'http_api_debug', array( 'TraceMetrik_Evidence', 'http' ), 10, 5 );
		self::$start = microtime( true );
		add_filter( 'query', array( 'TraceMetrik_Profile', 'query' ), PHP_INT_MAX );
		add_filter( 'http_request_args', array( 'TraceMetrik_Evidence', 'start' ), PHP_INT_MAX, 2 );
		add_action( 'shutdown', array( __CLASS__, 'capture' ), PHP_INT_MAX );
	}

	/** Record server metrics for the authenticated probe only. */
	public static function capture() {
		if ( ! self::$probe ) {
			return;
		}
		$last = error_get_last();
		$fatal = is_array( $last ) && in_array( $last['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true );
		// Do not persist raw error messages, paths, request bodies or credentials.
		set_transient( 'wpia_probe_result', array(
			'evidence' => TraceMetrik_Evidence::collect(),
			'profile' => TraceMetrik_Profile::collect(),
			'php_ms' => round( ( microtime( true ) - ( isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : self::$start ) ) * 1000, 1 ),
			'memory_mb' => round( memory_get_peak_usage( true ) / 1048576, 2 ),
			'queries' => get_num_queries(),
			'fatal' => $fatal ? 1 : 0,
			'fatal_source' => $fatal ? self::fatal_source( $last ) : '',
		), MINUTE_IN_SECONDS );
	}

	private static function authorize( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'tracemetrik-impact-analyzer' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/** Load dashboard styles only on the plugin screen. */
	public static function assets( $hook ) {
		if ( 'tools_page_tracemetrik-impact-analyzer' === $hook ) {
			wp_enqueue_style( 'wpia-dashboard', plugins_url( 'assets/dashboard.css', dirname( __DIR__ ) . '/tracemetrik-impact-analyzer.php' ), array(), '1.3.5' );
		}
	}

	/** Resolve an installed public page; never accept arbitrary URLs. */
	private static function target( $id ) {
		if ( $id && 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id ) && ! get_post_field( 'post_password', $id ) ) {
			return get_permalink( $id );
		}
		return home_url( '/' );
	}

	/** Run one anonymous request to a selected public page. */
	public static function scan() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'tracemetrik-impact-analyzer' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'wpia_scan' );
		$page_id = isset( $_POST['wpia_page_id'] ) && is_scalar( $_POST['wpia_page_id'] ) ? absint( wp_unslash( $_POST['wpia_page_id'] ) ) : 0;
		$target = self::target( $page_id );
		if ( $page_id && $target === home_url( '/' ) ) {
			$page_id = 0;
		}
		if ( ! $target || wp_parse_url( $target, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			self::redirect( 'invalid' );
		}
		if ( get_transient( 'wpia_scan_lock' ) ) {
			self::redirect( 'busy' );
		}
		set_transient( 'wpia_scan_lock', 1, MINUTE_IN_SECONDS );
		delete_transient( 'wpia_probe_result' );
		$token = wp_generate_password( 48, false, false );
		set_transient( self::TOKEN, hash( 'sha256', $token ), MINUTE_IN_SECONDS );
		$start = microtime( true );
		$response = wp_safe_remote_get( add_query_arg( 'wpia_scan', wp_generate_uuid4(), $target ), array(
			'timeout' => 20,
			'redirection' => 0,
			'limit_response_size' => 2097152,
			'headers' => array( 'X-WPIA-Probe' => $token, 'Cache-Control' => 'no-cache' ),
		) );
		$elapsed = round( ( microtime( true ) - $start ) * 1000, 1 );
		$metrics = get_transient( 'wpia_probe_result' );
		delete_transient( self::TOKEN );
		delete_transient( 'wpia_probe_result' );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$versions = array();
		foreach ( get_plugins() as $file => $data ) {
			if ( is_plugin_active( $file ) ) {
				$versions[ $file ] = sanitize_text_field( $data['Version'] );
			}
		}
		ksort( $versions );
		$record = array(
			'time' => time(),
			'target' => $target,
			'page_id' => $page_id,
			'evidence' => $metrics['evidence'] ?? null,
			'profile' => $metrics['profile'] ?? null,
			'http_status' => is_wp_error( $response ) ? 0 : wp_remote_retrieve_response_code( $response ),
			'http_ms' => $elapsed,
			'php_ms' => is_array( $metrics ) ? $metrics['php_ms'] ?? null : null,
			'memory_mb' => is_array( $metrics ) ? $metrics['memory_mb'] ?? null : null,
			'queries' => is_array( $metrics ) ? $metrics['queries'] ?? null : null,
			'fatal' => is_array( $metrics ) ? $metrics['fatal'] ?? null : null,
			'fatal_source' => $metrics['fatal_source'] ?? '',
			'plugins' => $versions,
			'theme' => get_stylesheet(),
			'wp_version' => get_bloginfo( 'version' ),
		);
		self::append( self::SCANS, $record );
		delete_transient( 'wpia_scan_lock' );
		self::redirect( 'scanned' );
	}

	private static function redirect( $notice ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'tracemetrik-impact-analyzer', 'wpia_notice' => $notice ), admin_url( 'tools.php' ) ) );
		exit;
	}
	public static function menu() {
		add_management_page( __( 'TraceMetrik – Impact Analyzer', 'tracemetrik-impact-analyzer' ), __( 'TraceMetrik – Impact Analyzer', 'tracemetrik-impact-analyzer' ), 'manage_options', 'tracemetrik-impact-analyzer', array( __CLASS__, 'page' ) );
	}
	private static function form( $action, $label, $primary = false ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:12px">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action );
		submit_button( $label, $primary ? 'primary' : 'secondary', 'submit', false );
		echo '</form>';
	}
	private static function value( $value ) {
		return null === $value ? __( 'Unavailable', 'tracemetrik-impact-analyzer' ) : (string) $value;
	}
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$scans = get_option( self::SCANS, array() );
		$history = get_option( self::HISTORY, array() );
		$latest = isset( $scans[0] ) ? $scans[0] : array();
		$before = array();
		$target = $latest['target'] ?? home_url( '/' );
		foreach ( array_slice( $scans, 1 ) as $candidate ) {
			if ( ( $candidate['target'] ?? home_url( '/' ) ) === $target ) {
				$before = $candidate;
				break;
			}
		}
		$installed = get_plugins();
		$labels = array( 'http_status' => __( 'HTTP status (0 = request failed)', 'tracemetrik-impact-analyzer' ), 'http_ms' => __( 'HTTP response duration (ms)', 'tracemetrik-impact-analyzer' ), 'php_ms' => __( 'PHP duration (ms)', 'tracemetrik-impact-analyzer' ), 'memory_mb' => __( 'Peak PHP memory (MB)', 'tracemetrik-impact-analyzer' ), 'queries' => __( 'Database query count', 'tracemetrik-impact-analyzer' ), 'fatal' => __( 'Fatal error observed (1 = yes)', 'tracemetrik-impact-analyzer' ) );
		?>
		<div class="wrap wpia-dashboard">
		<h1><?php esc_html_e( 'TraceMetrik – Impact Analyzer', 'tracemetrik-impact-analyzer' ); ?></h1>
		<p><?php esc_html_e( 'Run a scan before and after changing a plugin. Compare snapshots under similar traffic and cache conditions. Scans do not change installed plugins.', 'tracemetrik-impact-analyzer' ); ?></p>
		<?php
		$notice = isset( $_GET['wpia_notice'] ) && is_string( $_GET['wpia_notice'] ) ? sanitize_key( wp_unslash( $_GET['wpia_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display of a fixed status message.
		$notices = array(
			'scanned' => __( 'Scan recorded. Check HTTP status and available metrics below.', 'tracemetrik-impact-analyzer' ),
			'cleared' => __( 'Recorded data cleared.', 'tracemetrik-impact-analyzer' ),
			'busy' => __( 'Another scan is in progress. Try again shortly.', 'tracemetrik-impact-analyzer' ),
			'invalid' => __( 'The scan target is invalid.', 'tracemetrik-impact-analyzer' ),
		);
		if ( isset( $notices[ $notice ] ) ) : ?>
		<div class="notice <?php echo esc_attr( in_array( $notice, array( 'busy', 'invalid' ), true ) ? 'notice-warning' : 'notice-success' ); ?> is-dismissible"><p><?php echo esc_html( $notices[ $notice ] ); ?></p></div>
		<?php endif; ?>
		<div class="wpia-actions">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="wpia_scan">
		<?php wp_nonce_field( 'wpia_scan' ); ?>
		<label for="wpia_page_id"><?php esc_html_e( 'Page to scan', 'tracemetrik-impact-analyzer' ); ?></label>
		<select name="wpia_page_id" id="wpia_page_id">
		<option value="0" <?php selected( absint( $latest['page_id'] ?? 0 ), 0 ); ?>><?php esc_html_e( 'Homepage', 'tracemetrik-impact-analyzer' ); ?></option>
		<?php foreach ( get_pages( array( 'post_status' => 'publish', 'sort_column' => 'post_title' ) ) as $scan_page ) : ?>
			<?php if ( ! empty( $scan_page->post_password ) ) { continue; } ?>
			<option value="<?php echo esc_attr( $scan_page->ID ); ?>" <?php selected( absint( $latest['page_id'] ?? 0 ), $scan_page->ID ); ?>><?php echo esc_html( $scan_page->post_title ); ?></option>
		<?php endforeach; ?>
		</select>
		<?php submit_button( __( 'Run scan', 'tracemetrik-impact-analyzer' ), 'primary', 'submit', false ); ?>
		</form>
		<?php
		self::form( 'wpia_export', __( 'Export CSV', 'tracemetrik-impact-analyzer' ) );
		self::form( 'wpia_clear', __( 'Clear all recorded data', 'tracemetrik-impact-analyzer' ) );
		?>
		</div>
		<?php self::overview( $latest, $before, $scans, $target ); ?>
		<?php TraceMetrik_Evidence::render( $latest, $before, $installed ); ?>
		<?php TraceMetrik_Profile::render( $latest, $scans, $target ); ?>
		<h2><?php esc_html_e( 'Latest two snapshots for the same page', 'tracemetrik-impact-analyzer' ); ?></h2>
		<p><?php esc_html_e( 'Missing server metrics can indicate caching, blocked loopback requests or errors before the probe loaded. Results are site-level observations, not proof of individual plugin causation.', 'tracemetrik-impact-analyzer' ); ?></p>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Metric', 'tracemetrik-impact-analyzer' ); ?></th><th><?php esc_html_e( 'Before', 'tracemetrik-impact-analyzer' ); ?></th><th><?php esc_html_e( 'After', 'tracemetrik-impact-analyzer' ); ?></th><th><?php esc_html_e( 'Change', 'tracemetrik-impact-analyzer' ); ?></th></tr></thead><tbody>
		<?php foreach ( $labels as $key => $label ) :
			$a = $before[ $key ] ?? null;
			$b = $latest[ $key ] ?? null;
			$delta = is_numeric( $a ) && is_numeric( $b ) && ! in_array( $key, array( 'http_status', 'fatal' ), true ) ? round( $b - $a, 2 ) : null;
			?>
			<tr><td><?php echo esc_html( $label ); ?></td><td><?php echo esc_html( self::value( $a ) ); ?></td><td><?php echo esc_html( self::value( $b ) ); ?></td><td class="<?php echo esc_attr( null === $delta || 0.0 === (float) $delta ? 'wpia-neutral' : ( $delta > 0 ? 'wpia-worse' : 'wpia-better' ) ); ?>"><?php
			if ( null !== $delta ) {
				echo esc_html( sprintf( '%+.2f', $delta ) );
				if ( (float) $a > 0 ) {
					echo esc_html( sprintf( ' (%+.1f%%)', 100 * $delta / $a ) );
				}
			} elseif ( null !== $a && null !== $b ) {
				echo esc_html( $a === $b ? __( 'Unchanged', 'tracemetrik-impact-analyzer' ) : __( 'Changed', 'tracemetrik-impact-analyzer' ) );
			} else {
				echo esc_html( self::value( null ) );
			}
			?></td></tr>
		<?php endforeach; ?>
		</tbody></table>
		<h2><?php esc_html_e( 'Active plugin version changes', 'tracemetrik-impact-analyzer' ); ?></h2>
		<?php if ( $before && $latest ) : ?>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Plugin', 'tracemetrik-impact-analyzer' ); ?></th><th><?php esc_html_e( 'Before', 'tracemetrik-impact-analyzer' ); ?></th><th><?php esc_html_e( 'After', 'tracemetrik-impact-analyzer' ); ?></th></tr></thead><tbody>
		<?php foreach ( array_unique( array_merge( array_keys( $before['plugins'] ), array_keys( $latest['plugins'] ) ) ) as $file ) :
			$a = $before['plugins'][ $file ] ?? null;
			$b = $latest['plugins'][ $file ] ?? null;
			if ( $a === $b ) { continue; }
			?>
			<tr><td><?php echo esc_html( $installed[ $file ]['Name'] ?? $file ); ?></td><td><?php echo esc_html( self::value( $a ) ); ?></td><td><?php echo esc_html( self::value( $b ) ); ?></td></tr>
		<?php endforeach; ?></tbody></table>
		<?php else : ?><p><?php esc_html_e( 'Two scans are required.', 'tracemetrik-impact-analyzer' ); ?></p><?php endif; ?>
		<h2><?php esc_html_e( 'Scan history', 'tracemetrik-impact-analyzer' ); ?></h2>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Date', 'tracemetrik-impact-analyzer' ); ?></th><th><?php esc_html_e( 'HTTP status', 'tracemetrik-impact-analyzer' ); ?></th><th><?php esc_html_e( 'Page', 'tracemetrik-impact-analyzer' ); ?></th><th><?php esc_html_e( 'Duration (ms)', 'tracemetrik-impact-analyzer' ); ?></th><th><?php esc_html_e( 'Active plugins', 'tracemetrik-impact-analyzer' ); ?></th></tr></thead><tbody>
		<?php foreach ( $scans as $row ) : ?><tr><td><?php echo esc_html( wp_date( 'Y-m-d H:i:s', $row['time'] ) ); ?></td><td><?php echo esc_html( $row['http_status'] ); ?></td><td><?php echo esc_html( $row['target'] ?? home_url( '/' ) ); ?></td><td><?php echo esc_html( $row['http_ms'] ); ?></td><td><?php echo esc_html( count( $row['plugins'] ) ); ?></td></tr><?php endforeach; ?>
		</tbody></table>
		<h2><?php esc_html_e( 'Plugin activity history', 'tracemetrik-impact-analyzer' ); ?></h2>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Date', 'tracemetrik-impact-analyzer' ); ?></th><th><?php esc_html_e( 'Event', 'tracemetrik-impact-analyzer' ); ?></th><th><?php esc_html_e( 'Plugin', 'tracemetrik-impact-analyzer' ); ?></th></tr></thead><tbody>
		<?php foreach ( $history as $row ) : ?><tr><td><?php echo esc_html( wp_date( 'Y-m-d H:i:s', $row['time'] ) ); ?></td><td><?php echo esc_html( $row['event'] ); ?></td><td><?php echo esc_html( $installed[ $row['plugin'] ]['Name'] ?? $row['plugin'] ); ?></td></tr><?php endforeach; ?>
		</tbody></table></div>
		<?php
	}
	/** Return only a plugin-relative error location, not the raw message. */
	private static function fatal_source( $error ) {
		$file = wp_normalize_path( $error['file'] ?? '' );
		$root = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
		return 0 === strpos( $file, $root ) ? sanitize_text_field( substr( $file, strlen( $root ) ) ) . ':' . absint( $error['line'] ?? 0 ) : '';
	}

	/** Render dashboard cards, findings and a local history chart. */
	private static function overview( $latest, $before, $scans, $target ) {
		$cards = array(
			__( 'Active plugins', 'tracemetrik-impact-analyzer' ) => isset( $latest['plugins'] ) ? count( $latest['plugins'] ) : null,
			__( 'Response time (ms)', 'tracemetrik-impact-analyzer' ) => $latest['http_ms'] ?? null,
			__( 'Peak memory (MB)', 'tracemetrik-impact-analyzer' ) => $latest['memory_mb'] ?? null,
			__( 'Database queries', 'tracemetrik-impact-analyzer' ) => $latest['queries'] ?? null,
			__( 'HTTP status', 'tracemetrik-impact-analyzer' ) => $latest['http_status'] ?? null,
			__( 'Fatal error indicator', 'tracemetrik-impact-analyzer' ) => $latest['fatal'] ?? null,
		);
		?>
		<div class="wpia-cards">
		<?php foreach ( $cards as $label => $value ) : ?>
		<div class="wpia-card"><span><?php echo esc_html( $label ); ?></span><strong><?php echo esc_html( self::value( $value ) ); ?></strong></div>
		<?php endforeach; ?>
		</div>
		<section class="wpia-panel">
		<h2><?php esc_html_e( 'Latest findings', 'tracemetrik-impact-analyzer' ); ?></h2>
		<p><?php echo esc_html( $target ); ?></p>
		<?php if ( isset( $latest['fatal'] ) && 1 === (int) $latest['fatal'] ) : ?>
		<p class="wpia-worse"><?php esc_html_e( 'Fatal error observed during the probe.', 'tracemetrik-impact-analyzer' ); ?> <?php echo esc_html( $latest['fatal_source'] ?? '' ); ?></p>
		<?php elseif ( isset( $latest['fatal'] ) ) : ?>
		<p class="wpia-better"><?php esc_html_e( 'No fatal error observed during the probe.', 'tracemetrik-impact-analyzer' ); ?></p>
		<?php endif; ?>
		<?php if ( isset( $latest['http_ms'], $before['http_ms'] ) && $before['http_ms'] > 0 ) :
			$change = 100 * ( $latest['http_ms'] - $before['http_ms'] ) / $before['http_ms'];
			?>
			<p class="<?php echo esc_attr( $change > 10 ? 'wpia-worse' : ( $change < -10 ? 'wpia-better' : 'wpia-neutral' ) ); ?>"><?php echo esc_html( sprintf( /* translators: %s: signed percentage change. */ __( 'Response time change: %s. Repeat scans to verify the trend.', 'tracemetrik-impact-analyzer' ), sprintf( '%+.1f%%', $change ) ) ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'Run two scans of the same page to compare performance.', 'tracemetrik-impact-analyzer' ); ?></p>
		<?php endif; ?>
		<p><?php esc_html_e( 'Changes are site-level observations, not confirmed individual plugin impact. Test one change at a time on staging.', 'tracemetrik-impact-analyzer' ); ?></p>
		<h2><?php esc_html_e( 'Response time history (ms)', 'tracemetrik-impact-analyzer' ); ?></h2>
		<?php
		$matched = array_filter( $scans, static function ( $row ) use ( $target ) {
			return ( $row['target'] ?? home_url( '/' ) ) === $target && 200 === (int) $row['http_status'];
		} );
		$matched = array_reverse( array_slice( $matched, 0, 10 ) );
		$max = $matched ? max( 1, max( array_column( $matched, 'http_ms' ) ) ) : 1;
		foreach ( $matched as $row ) :
			?>
			<div class="wpia-chart-row"><span><?php echo esc_html( wp_date( 'M j H:i:s', $row['time'] ) ); ?></span><meter min="0" max="<?php echo esc_attr( $max ); ?>" value="<?php echo esc_attr( $row['http_ms'] ); ?>"></meter><strong><?php echo esc_html( $row['http_ms'] ); ?></strong></div>
		<?php endforeach; ?>
		</section>
		<?php
	}

	public static function clear() {
		self::authorize( 'wpia_clear' );
		if ( get_transient( 'wpia_scan_lock' ) ) {
			self::redirect( 'busy' );
		}
		delete_option( self::SCANS );
		delete_option( self::HISTORY );
		delete_transient( self::TOKEN );
		delete_transient( 'wpia_probe_result' );
		self::redirect( 'cleared' );
	}
	public static function export() {
		self::authorize( 'wpia_export' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="wpia-scans.csv"' );
		// Direct output stream is required for CSV downloads.
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, array( 'date', 'http_status', 'http_ms', 'php_ms', 'memory_mb', 'queries', 'fatal', 'active_plugins', 'page' ), ',', '"', '' );
		foreach ( get_option( self::SCANS, array() ) as $row ) {
			fputcsv( $out, array( wp_date( 'Y-m-d H:i:s', $row['time'] ), $row['http_status'], $row['http_ms'], $row['php_ms'], $row['memory_mb'], $row['queries'], $row['fatal'], count( $row['plugins'] ), $row['target'] ?? home_url( '/' ) ), ',', '"', '' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
