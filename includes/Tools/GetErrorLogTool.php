<?php
/**
 * Error log tool.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Tools;

use AIAdminAssistant\Data\ErrorStore;
use AIAdminAssistant\Errors\LogParser;
use AIAdminAssistant\Errors\LogReader;
use AIAdminAssistant\Errors\Redactor;

defined( 'ABSPATH' ) || exit;

/**
 * Returns recorded errors grouped into problems and, on request, the newest
 * lines of the PHP error log.
 *
 * Only the configured logs are read; the model cannot choose a path. Server
 * paths, e-mail addresses, IP addresses and keys are redacted.
 */
class GetErrorLogTool implements ToolInterface {

	/**
	 * Most bytes read from the end of the log for raw lines.
	 */
	private const MAX_BYTES = 262144;

	/**
	 * Names of the severities, by LogParser constant.
	 */
	private const SEVERITIES = array(
		LogParser::CRITICAL => 'critical',
		LogParser::ERROR    => 'error',
		LogParser::WARNING  => 'warning',
		LogParser::NOTICE   => 'notice',
	);

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'get_error_log';
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'Get errors from the PHP error log and the WooCommerce logs, grouped into problems: what went wrong, which plugin, theme or WordPress it came from, file, how often, and when first and last seen. Use it for questions about errors, warnings, crashes or a broken page. Can also return raw PHP log lines, for example for a stack trace.';
	}

	/**
	 * Argument schema.
	 *
	 * @return array
	 */
	public function get_parameters(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'days'     => array(
					'type'        => 'integer',
					'description' => 'Problems seen in the last N days, 1-365. Defaults to 7.',
				),
				'severity' => array(
					'type'        => 'string',
					'description' => 'Least serious severity to include. Defaults to "warning".',
					'enum'        => array_values( self::SEVERITIES ),
				),
				'search'   => array(
					'type'        => 'string',
					'description' => 'Optional case-insensitive text to look for, e.g. "Fatal" or a plugin folder name.',
				),
				'limit'    => array(
					'type'        => 'integer',
					'description' => 'Most problems to return, 1-50. Defaults to 20.',
				),
				'lines'    => array(
					'type'        => 'integer',
					'description' => 'Also return this many of the newest matching raw lines of the PHP error log, 0-200. Defaults to 0.',
				),
			),
		);
	}

	/**
	 * Required capability.
	 *
	 * @return string
	 */
	public function get_capability(): string {
		return 'manage_options';
	}

	/**
	 * Run the tool.
	 *
	 * @param array $arguments Arguments.
	 *
	 * @return array
	 */
	public function execute( array $arguments = array() ): array {
		$days     = Arguments::int( $arguments, 'days', 7, 1, 365 );
		$severity = Arguments::choice( $arguments, 'severity', self::SEVERITIES, 'warning' );
		$search   = Arguments::text( $arguments, 'search', 100 );
		$limit    = Arguments::int( $arguments, 'limit', 20, 1, 50 );
		$lines    = Arguments::int( $arguments, 'lines', 0, 0, 200 );
		$since    = time() - $days * DAY_IN_SECONDS;
		$level    = (int) array_search( $severity, self::SEVERITIES, true );
		$store    = new ErrorStore();
		$reader   = new LogReader( $store );
		$complete = $reader->read( 3 );
		$problems = array();

		foreach ( $store->find( $since, $level, $search, $limit ) as $row ) {
			$problems[] = array(
				'id'          => $row['fingerprint'],
				'severity'    => self::SEVERITIES[ $row['severity'] ] ?? 'notice',
				'type'        => $row['type'],
				'message'     => $row['message'],
				'source_type' => $row['source_type'],
				'source'      => $reader->resolver()->label( $row['source_type'], $row['source'] ),
				'file'        => $row['file'],
				'line'        => $row['line'],
				'occurrences' => $row['occurrences'],
				'first_seen'  => gmdate( 'c', (int) strtotime( $row['first_seen'] . ' UTC' ) ),
				'last_seen'   => gmdate( 'c', (int) strtotime( $row['last_seen'] . ' UTC' ) ),
			);
		}

		$path   = LogReader::php_log_path();
		$found  = '' !== $path && is_file( $path ) && is_readable( $path );
		$result = array(
			'period_days'   => $days,
			'counts'        => $store->count( $since, $level ),
			'problems'      => $problems,
			'php_log_found' => $found,
			'reading'       => ! $complete,
		);

		if ( ! $complete ) {
			$result['note'] = 'The logs are still being read, so some errors may be missing. Ask again in a moment.';
		} elseif ( ! $found ) {
			$result['note'] = 'No readable PHP error log. To record PHP errors, set WP_DEBUG and WP_DEBUG_LOG to true in wp-config.php (and WP_DEBUG_DISPLAY to false on a live site).';
		}

		if ( $lines > 0 && $found ) {
			$result['lines'] = $this->tail( $path, $lines, $search, $reader );
		}

		return $result;
	}

	/**
	 * The newest lines of the log that match, redacted.
	 *
	 * @param string    $path   File path.
	 * @param int       $limit  Most lines to return.
	 * @param string    $search Text the lines must contain, or empty.
	 * @param LogReader $reader Log reader.
	 *
	 * @return string[]
	 */
	private function tail( string $path, int $limit, string $search, LogReader $reader ): array {
		$offset = max( 0, (int) filesize( $path ) - self::MAX_BYTES );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, read from an offset.
		$lines    = preg_split( '/\r\n|\r|\n/', (string) file_get_contents( $path, false, null, $offset ) );
		$resolver = $reader->resolver();
		$shared   = $reader->is_shared( $path );

		// The first line may be cut in half by the offset.
		if ( $offset > 0 ) {
			array_shift( $lines );
		}

		$lines = array_filter(
			array_map( 'trim', $lines ),
			// Other sites may write to a log outside the WordPress folder.
			static fn( string $line ): bool => '' !== $line
				&& ( ! $shared || $resolver->mentions_site( $line ) )
				&& ( '' === $search || false !== stripos( $line, $search ) )
		);

		return array_map(
			static fn( string $line ): string => Redactor::clean( $line, $resolver->roots() ),
			array_slice( array_values( $lines ), -$limit )
		);
	}
}
