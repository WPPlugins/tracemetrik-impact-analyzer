<?php
/**
 * Bounded, probe-only diagnostic evidence.
 *
 * @package WP_Impact_Analyzer
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
final class TraceMetrik_Evidence {
	private static $calls = array();
	private static $starts = array();

	/** Record a bounded request start without storing URLs or arguments. */
	public static function start( $args, $url ) {
		$key = hash( 'sha256', $url );
		if ( count( self::$starts ) < 100 || isset( self::$starts[ $key ] ) ) {
			self::$starts[ $key ] = microtime( true );
		}
		return $args;
	}
	/** Identify nearest plugin frame without retaining arguments. */
	public static function owner() {
		$root = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 30 ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
			$file = wp_normalize_path( $frame['file'] ?? '' );
			if ( 0 === strpos( $file, $root ) ) {
				$parts = explode( '/', substr( $file, strlen( $root ) ) );
				if ( 'tracemetrik-impact-analyzer' !== $parts[0] ) {
					return sanitize_text_field( $parts[0] );
				}
			}
		}
		return '';
	}
	/** Count completed WordPress HTTP API calls; retain host only. */
	public static function http( $response, $context, $class, $args, $url ) {
		if ( 'response' !== $context ) {
			return;
		}
		$request_key = hash( 'sha256', $url );
		$duration = isset( self::$starts[ $request_key ] ) ? max( 0, ( microtime( true ) - self::$starts[ $request_key ] ) * 1000 ) : null;
		unset( self::$starts[ $request_key ] );
		$owner = self::owner();
		$host = sanitize_text_field( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$key = $owner . '|' . $host;
		if ( ! isset( self::$calls[ $key ] ) ) {
			if ( count( self::$calls ) >= 50 ) {
				return;
			}
			self::$calls[ $key ] = array( 'owner' => $owner, 'host' => $host, 'count' => 0, 'failed' => 0, 'timed' => 0, 'duration_ms' => 0 );
		}
		++self::$calls[ $key ]['count'];
		if ( null !== $duration ) {
			++self::$calls[ $key ]['timed'];
			self::$calls[ $key ]['duration_ms'] += round( $duration, 1 );
		}
		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) >= 400 ) {
			++self::$calls[ $key ]['failed'];
		}
	}
	/** Inspect printed script handles for identical registered sources. */
	public static function collect() {
		$scripts = wp_scripts();
		$seen = array();
		$duplicates = array();
		foreach ( $scripts->done as $handle ) {
			$src = $scripts->registered[ $handle ]->src ?? '';
			if ( ! is_string( $src ) || '' === $src ) {
				continue;
			}
			if ( isset( $seen[ $src ] ) && count( $duplicates ) < 30 ) {
				$duplicates[] = array( sanitize_text_field( $seen[ $src ] ), sanitize_text_field( $handle ) );
			}
			$seen[ $src ] = $handle;
		}
		return array( 'http' => array_values( self::$calls ), 'duplicates' => $duplicates );
	}
	/** Display evidence, not inferred execution time or confirmed conflicts. */
	public static function render( $latest, $before, $installed ) {
		?>
		<section class="wpia-panel">
		<h2><?php esc_html_e( 'Plugin-specific evidence', 'tracemetrik-impact-analyzer' ); ?></h2>
		<p><?php esc_html_e( 'HTTP calls are attributed to the nearest plugin stack frame after probe initialization. This is not total plugin execution time. Unattributed calls may originate from core, themes or other code.', 'tracemetrik-impact-analyzer' ); ?></p>
		<?php if ( ! isset( $latest['evidence'] ) ) : ?>
		<p><?php esc_html_e( 'Run a new scan to collect evidence.', 'tracemetrik-impact-analyzer' ); ?></p>
		<?php else : ?>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Plugin / source', 'tracemetrik-impact-analyzer' ); ?></th><th><?php esc_html_e( 'Host', 'tracemetrik-impact-analyzer' ); ?></th><th><?php esc_html_e( 'HTTP calls', 'tracemetrik-impact-analyzer' ); ?></th><th><?php esc_html_e( 'Failed calls', 'tracemetrik-impact-analyzer' ); ?></th><th><?php esc_html_e( 'Observed HTTP time (ms)', 'tracemetrik-impact-analyzer' ); ?></th></tr></thead><tbody>
		<?php foreach ( $latest['evidence']['http'] as $row ) : ?>
		<tr><td><?php echo esc_html( $row['owner'] ?: __( 'Unattributed', 'tracemetrik-impact-analyzer' ) ); ?></td><td><?php echo esc_html( $row['host'] ); ?></td><td><?php echo esc_html( $row['count'] ); ?></td><td><?php echo esc_html( $row['failed'] ); ?></td><td><?php echo esc_html( ! empty( $row['timed'] ) ? number_format_i18n( $row['duration_ms'], 1 ) . ' (' . $row['timed'] . '/' . $row['count'] . ')' : __( 'Unavailable', 'tracemetrik-impact-analyzer' ) ); ?></td></tr>
		<?php endforeach; ?>
		</tbody></table>
		<?php if ( empty( $latest['evidence']['http'] ) ) : ?><p><?php esc_html_e( 'No HTTP calls observed in the monitored interval.', 'tracemetrik-impact-analyzer' ); ?></p><?php endif; ?>
		<h2><?php esc_html_e( 'Potential conflicts', 'tracemetrik-impact-analyzer' ); ?></h2>
		<?php foreach ( $latest['evidence']['duplicates'] as $pair ) : ?>
		<p class="wpia-worse"><?php echo esc_html( sprintf( /* translators: 1: script handle, 2: script handle. */ __( 'Identical registered script source: %1$s and %2$s. Verify in browser; not a confirmed conflict.', 'tracemetrik-impact-analyzer' ), $pair[0], $pair[1] ) ); ?></p>
		<?php endforeach; ?>
		<?php if ( empty( $latest['evidence']['duplicates'] ) ) : ?><p><?php esc_html_e( 'No identical printed script sources observed. This does not rule out conflicts.', 'tracemetrik-impact-analyzer' ); ?></p><?php endif; ?>
		<?php endif; ?>
		<?php if ( isset( $before['plugins'], $latest['plugins'] ) ) :
			$changed = array();
			foreach ( array_unique( array_merge( array_keys( $before['plugins'] ), array_keys( $latest['plugins'] ) ) ) as $file ) {
				if ( ( $before['plugins'][ $file ] ?? null ) !== ( $latest['plugins'][ $file ] ?? null ) ) {
					$changed[] = $installed[ $file ]['Name'] ?? $file;
				}
			}
			if ( 1 === count( $changed ) && isset( $before['http_ms'], $latest['http_ms'] ) ) : ?>
			<p><?php echo esc_html( sprintf( /* translators: 1: plugin name, 2: signed response difference. */ __( 'Single changed plugin: %1$s. Site response difference: %2$s ms. Association only; repeat controlled staging tests.', 'tracemetrik-impact-analyzer' ), $changed[0], sprintf( '%+.1f', $latest['http_ms'] - $before['http_ms'] ) ) ); ?></p>
			<?php endif; endif; ?>
		</section>
		<?php
	}
}
