<?php
/**
 * Bounded query attribution for authenticated diagnostic requests.
 *
 * @package WP_Impact_Analyzer
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TraceMetrik_Profile {
	private static $queries = array();
	private static $observed = 0;
	private static $truncated = false;

	/** Count attempted queries without retaining SQL or arguments. */
	public static function query( $sql ) {
		if ( self::$observed >= 2000 ) {
			self::$truncated = true;
			return $sql;
		}
		++self::$observed;
		$owner = TraceMetrik_Evidence::owner();
		if ( ! isset( self::$queries[ $owner ] ) && count( self::$queries ) >= 100 ) {
			$owner = '';
		}
		self::$queries[ $owner ] = ( self::$queries[ $owner ] ?? 0 ) + 1;
		return $sql;
	}

	public static function collect() {
		remove_filter( 'query', array( __CLASS__, 'query' ), PHP_INT_MAX );
		arsort( self::$queries );
		return array( 'queries' => self::$queries, 'observed' => self::$observed, 'truncated' => self::$truncated );
	}

	public static function median( $values ) {
		if ( empty( $values ) ) {
			return null;
		}
		sort( $values, SORT_NUMERIC );
		$n = count( $values );
		$i = (int) floor( $n / 2 );
		return 0 === $n % 2 ? ( $values[ $i - 1 ] + $values[ $i ] ) / 2 : $values[ $i ];
	}

	public static function render( $latest, $scans, $target ) {
		$profile = $latest['profile'] ?? null;
		$values = array();
		foreach ( $scans as $row ) {
			if ( ( $row['target'] ?? home_url( '/' ) ) === $target && 200 === (int) $row['http_status'] && isset( $row['profile'] ) && $row['plugins'] === ( $latest['plugins'] ?? array() ) && ( $row['theme'] ?? '' ) === ( $latest['theme'] ?? '' ) && ( $row['wp_version'] ?? '' ) === ( $latest['wp_version'] ?? '' ) && empty( $row['fatal'] ) ) {
				$values[] = (float) $row['http_ms'];
				if ( count( $values ) >= 5 ) {
					break;
				}
			}
		}
		?>
		<section class="wpia-panel" id="wpia-profile">
		<h2><?php esc_html_e( 'Individual plugin query evidence', 'tracemetrik-impact-analyzer' ); ?></h2>
		<p><?php esc_html_e( 'Counts attempted database queries after probe initialization, attributed to the nearest plugin stack frame. SQL text is not stored. This is not a measure of total plugin execution time.', 'tracemetrik-impact-analyzer' ); ?></p>
		<?php if ( is_array( $profile ) ) : ?>
		<p><?php echo esc_html( sprintf( /* translators: %d: number of observed queries. */ __( 'Observed queries: %d', 'tracemetrik-impact-analyzer' ), $profile['observed'] ) ); ?></p>
		<?php if ( $profile['truncated'] ) : ?><p><?php esc_html_e( 'Sampling limit reached; counts are incomplete.', 'tracemetrik-impact-analyzer' ); ?></p><?php endif; ?>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Plugin / source', 'tracemetrik-impact-analyzer' ); ?></th><th><?php esc_html_e( 'Attempted queries', 'tracemetrik-impact-analyzer' ); ?></th></tr></thead><tbody>
		<?php foreach ( $profile['queries'] as $owner => $count ) : ?>
		<tr><td><?php echo esc_html( $owner ?: __( 'Unattributed', 'tracemetrik-impact-analyzer' ) ); ?></td><td><?php echo esc_html( $count ); ?></td></tr>
		<?php endforeach; ?>
		</tbody></table>
		<?php else : ?><p><?php esc_html_e( 'Run a new scan to collect query evidence.', 'tracemetrik-impact-analyzer' ); ?></p><?php endif; ?>
		<h2><?php esc_html_e( 'Median response time', 'tracemetrik-impact-analyzer' ); ?></h2>
		<?php if ( count( $values ) >= 3 ) : ?>
		<p><strong><?php echo esc_html( number_format_i18n( self::median( $values ), 1 ) ); ?> ms</strong> — <?php echo esc_html( sprintf( /* translators: %d: sample count. */ __( '%d comparable successful scans', 'tracemetrik-impact-analyzer' ), count( $values ) ) ); ?></p>
		<?php else : ?><p><?php esc_html_e( 'Run at least three successful scans of the same page with the same active plugin versions, theme and WordPress version.', 'tracemetrik-impact-analyzer' ); ?></p><?php endif; ?>
		<p><?php esc_html_e( 'Uses up to five recent matching scans. Keep cache and traffic conditions similar. Profiling adds some overhead.', 'tracemetrik-impact-analyzer' ); ?></p>
		</section>
		<?php
	}
}
