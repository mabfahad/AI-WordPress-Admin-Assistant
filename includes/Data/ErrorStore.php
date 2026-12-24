<?php
/**
 * Recorded errors.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Data;

use AIAdminAssistant\Errors\LogParser;

defined( 'ABSPATH' ) || exit;

/**
 * Stores errors grouped into problems: one row per problem and log.
 *
 * WooCommerce repeats PHP's fatal errors in its own log. Those rows share a
 * fingerprint, so queries group by it and the repeat is not counted twice.
 */
class ErrorStore {

	/**
	 * Most rows kept, so messages that differ every time cannot fill the database.
	 */
	private const MAX_ROWS = 2000;

	/**
	 * Add occurrences of a problem.
	 *
	 * @param array $problem Keys: fingerprint, origin, severity, type, message, file, line,
	 *                       source_type, source, occurrences, first_seen, last_seen (timestamps).
	 *
	 * @return bool
	 */
	public function add( array $problem ): bool {
		global $wpdb;

		$first = gmdate( 'Y-m-d H:i:s', $problem['first_seen'] );
		$last  = gmdate( 'Y-m-d H:i:s', $problem['last_seen'] );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$result = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (fingerprint, origin, severity, type, message, file, line, source_type, source, occurrences, first_seen, last_seen)
				VALUES (%s, %s, %d, %s, %s, %s, %d, %s, %s, %d, %s, %s)
				ON DUPLICATE KEY UPDATE
					occurrences = occurrences + %d,
					line = %d,
					first_seen = LEAST(first_seen, %s),
					last_seen = GREATEST(last_seen, %s)',
				Schema::errors_table(),
				$problem['fingerprint'],
				$problem['origin'],
				$problem['severity'],
				$problem['type'],
				$problem['message'],
				$problem['file'],
				$problem['line'],
				$problem['source_type'],
				$problem['source'],
				$problem['occurrences'],
				$first,
				$last,
				$problem['occurrences'],
				$problem['line'],
				$first,
				$last
			)
		);

		return false !== $result;
	}

	/**
	 * Problems seen since a time, most serious first, then newest.
	 *
	 * @param int    $since        Timestamp.
	 * @param int    $max_severity Least serious severity to include (a LogParser constant).
	 * @param string $search       Text the message, file, type or source must contain, or empty.
	 * @param int    $limit        Most problems to return.
	 *
	 * @return array[]
	 */
	public function find( int $since, int $max_severity = LogParser::NOTICE, string $search = '', int $limit = 50 ): array {
		global $wpdb;

		$like = '%' . $wpdb->esc_like( $search ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT fingerprint, MIN(severity) AS severity, MAX(type) AS type, MAX(message) AS message, MAX(file) AS file, MAX(line) AS line,
					MAX(source_type) AS source_type, MAX(source) AS source, MAX(occurrences) AS occurrences,
					MIN(first_seen) AS first_seen, MAX(last_seen) AS last_seen
				FROM %i
				WHERE last_seen >= %s AND severity <= %d AND ( message LIKE %s OR file LIKE %s OR type LIKE %s OR source LIKE %s )
				GROUP BY fingerprint
				ORDER BY severity ASC, last_seen DESC
				LIMIT %d',
				Schema::errors_table(),
				gmdate( 'Y-m-d H:i:s', $since ),
				$max_severity,
				$like,
				$like,
				$like,
				$like,
				$limit
			),
			ARRAY_A
		);

		return array_map(
			static function ( array $row ): array {
				foreach ( array( 'severity', 'line', 'occurrences' ) as $key ) {
					$row[ $key ] = (int) $row[ $key ];
				}

				return $row;
			},
			(array) $rows
		);
	}

	/**
	 * Number of problems seen since a time.
	 *
	 * @param int $since        Timestamp.
	 * @param int $max_severity Least serious severity to include.
	 *
	 * @return array{total: int, critical: int, new: int} "new" were first seen since that time.
	 */
	public function count( int $since, int $max_severity = LogParser::NOTICE ): array {
		global $wpdb;

		$time = gmdate( 'Y-m-d H:i:s', $since );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COUNT(*) AS total, SUM(severity = %d) AS critical, SUM(first_seen >= %s) AS new FROM (
					SELECT MIN(severity) AS severity, MIN(first_seen) AS first_seen FROM %i
					WHERE last_seen >= %s AND severity <= %d GROUP BY fingerprint
				) AS problems',
				LogParser::CRITICAL,
				$time,
				Schema::errors_table(),
				$time,
				$max_severity
			),
			ARRAY_A
		);

		return array(
			'total'    => (int) ( $row['total'] ?? 0 ),
			'critical' => (int) ( $row['critical'] ?? 0 ),
			'new'      => (int) ( $row['new'] ?? 0 ),
		);
	}

	/**
	 * Delete the rows seen longest ago when there are too many.
	 *
	 * @return void
	 */
	public function trim(): void {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$excess = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::errors_table() ) ) - self::MAX_ROWS;

		if ( $excess > 0 ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i ORDER BY last_seen ASC LIMIT %d', Schema::errors_table(), $excess ) );
		}
		// phpcs:enable
	}
}
