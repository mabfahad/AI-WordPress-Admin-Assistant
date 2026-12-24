<?php
/**
 * Log reader.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Errors;

use AIAdminAssistant\Data\ErrorStore;
use AIAdminAssistant\Data\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Follows the PHP error log and WooCommerce's log files, and records what is
 * new in them as grouped problems.
 *
 * It remembers where it stopped in each file and works within a time budget,
 * so a very large log is read in steps and never holds up an admin screen.
 */
class LogReader {

	public const HOOK         = 'ai_admin_assistant_read_logs';
	public const STATE_OPTION = 'ai_admin_assistant_log_state';

	private const LOCK = 'ai_admin_assistant_log';

	/**
	 * Most bytes read from one line at a time.
	 */
	private const CHUNK = 65536;

	/**
	 * Most bytes kept of one entry. Database errors can quote whole queries.
	 */
	private const MAX_ENTRY = 16384;

	/**
	 * Problems being collected from the current file, by fingerprint.
	 *
	 * @var array<string, array>
	 */
	private array $problems = array();

	/**
	 * Constructor.
	 *
	 * @param ErrorStore          $store    Where problems are recorded.
	 * @param SourceResolver|null $resolver Names the source of a problem.
	 * @param array[]|null        $files    Files to follow instead of the site's logs, for tests.
	 */
	public function __construct( private readonly ErrorStore $store = new ErrorStore(), private ?SourceResolver $resolver = null, private readonly ?array $files = null ) {
	}

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action(
			'admin_init',
			static function (): void {
				if ( ! wp_next_scheduled( self::HOOK ) ) {
					wp_schedule_event( time(), 'hourly', self::HOOK );
				}
			}
		);
	}

	/**
	 * Cron callback.
	 *
	 * @return void
	 */
	public function run(): void {
		$this->read( 20 );
		$this->store->trim();
	}

	/**
	 * Read what is new in the logs.
	 *
	 * @param float $seconds Time budget.
	 *
	 * @return bool Whether everything has been read. While another request is
	 *              reading, whether the last run had finished.
	 */
	public function read( float $seconds ): bool {
		( new Schema() )->maybe_install();

		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}

		// Two readers at once would count the same entries twice.
		if ( ! \WP_Upgrader::create_lock( self::LOCK, 2 * MINUTE_IN_SECONDS ) ) {
			$state = get_option( self::STATE_OPTION, array() );

			return is_array( $state ) && ! empty( $state['complete'] );
		}

		try {
			return $this->read_files( $this->files ?? $this->files(), microtime( true ) + $seconds );
		} finally {
			\WP_Upgrader::release_lock( self::LOCK );
		}
	}

	/**
	 * Read a list of files.
	 *
	 * @param array[] $files    Files, as returned by files().
	 * @param float   $deadline Time to stop at.
	 *
	 * @return bool Whether all files were read to the end.
	 */
	private function read_files( array $files, float $deadline ): bool {
		$saved    = get_option( self::STATE_OPTION, array() );
		$saved    = is_array( $saved ) ? $saved : array();
		$state    = array();
		$complete = true;

		foreach ( $files as $file ) {
			$key  = md5( $file['path'] );
			$size = (int) filesize( $file['path'] );
			$node = (int) fileinode( $file['path'] );
			$last = $saved[ $key ] ?? array();

			// Start over when the log was emptied or replaced.
			$offset = ( $last['node'] ?? null ) === $node && ( $last['offset'] ?? 0 ) <= $size ? (int) $last['offset'] : 0;

			if ( $offset < $size ) {
				if ( microtime( true ) < $deadline ) {
					$offset = $this->read_file( $file, $offset, $deadline );
				}

				$complete = $complete && $offset >= $size;
			}

			$state[ $key ] = array(
				'node'   => $node,
				'offset' => $offset,
			);
		}//end foreach

		$state['complete'] = $complete;

		// Files that no longer exist drop out of the state.
		if ( $state !== $saved ) {
			update_option( self::STATE_OPTION, $state, false );
		}

		return $complete;
	}

	/**
	 * Read one file from an offset and record its problems.
	 *
	 * @param array $file     File: path, format, shared, source.
	 * @param int   $offset   Where to start.
	 * @param float $deadline Time to stop at.
	 *
	 * @return int Where to continue next time.
	 */
	private function read_file( array $file, int $offset, float $deadline ): int {
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Large local file, read line by line.
		$handle = fopen( $file['path'], 'rb' );

		if ( false === $handle ) {
			return $offset;
		}

		fseek( $handle, $offset );

		$this->problems = array();
		$position       = $offset;
		$entry          = '';
		$entry_start    = $offset;
		$line_start     = true;
		$lines          = 0;
		$stopped        = false;

		while ( true ) {
			$chunk = fgets( $handle, self::CHUNK );

			if ( false === $chunk ) {
				break;
			}

			if ( $line_start && LogParser::starts_entry( $chunk, $file['format'] ) ) {
				$this->collect( $entry, $file );
				$entry       = $chunk;
				$entry_start = $position;

				++$lines;

				if ( 0 === $lines % 200 && microtime( true ) >= $deadline ) {
					$stopped = true;
					break;
				}
			} elseif ( '' !== $entry && strlen( $entry ) < self::MAX_ENTRY ) {
				$entry .= $chunk;
			}

			$position  += strlen( $chunk );
			$line_start = str_ends_with( $chunk, "\n" );
		}//end while

		fclose( $handle );
		// phpcs:enable

		// The last line may still be being written: read that entry again next time.
		if ( ! $stopped && ! $line_start && filemtime( $file['path'] ) > time() - MINUTE_IN_SECONDS ) {
			$stopped = true;
		}

		if ( ! $stopped ) {
			$this->collect( $entry, $file );
		}

		foreach ( $this->problems as $problem ) {
			$this->store->add( $problem );
		}

		$this->problems = array();

		return $stopped ? $entry_start : $position;
	}

	/**
	 * Add an entry to the problems of the current file.
	 *
	 * @param string $entry Entry with its continuation lines.
	 * @param array  $file  File it came from.
	 *
	 * @return void
	 */
	private function collect( string $entry, array $file ): void {
		$resolver = $this->resolver();

		if ( '' === $entry || ( $file['shared'] && ! $resolver->mentions_site( $entry ) ) ) {
			return;
		}

		$parsed = LogParser::parse( $entry, $file['format'], 'fatal-errors' === $file['source'] );
		$days   = Schema::retention_days();

		if ( null === $parsed || ( $days > 0 && $parsed['time'] < time() - $days * DAY_IN_SECONDS ) ) {
			return;
		}

		$message     = Redactor::clean( $parsed['message'], $resolver->roots() );
		$path        = Redactor::clean( $parsed['file'], $resolver->roots(), 255 );
		$fingerprint = self::fingerprint( $parsed['severity'], $message, $path );

		if ( isset( $this->problems[ $fingerprint ] ) ) {
			$problem               = &$this->problems[ $fingerprint ];
			$problem['line']       = $parsed['line'];
			$problem['first_seen'] = min( $problem['first_seen'], $parsed['time'] );
			$problem['last_seen']  = max( $problem['last_seen'], $parsed['time'] );
			++$problem['occurrences'];

			return;
		}

		$source = $resolver->resolve( $parsed['file'], $parsed['frames'] );

		// WooCommerce names the log after the extension that wrote it.
		if ( 'other' === $source[0] && '' !== $file['source'] && 'fatal-errors' !== $file['source'] ) {
			$slug   = str_starts_with( $file['source'], 'plugin-' ) ? substr( $file['source'], 7 ) : $file['source'];
			$source = array( $resolver->is_plugin( $slug ) ? 'plugin' : 'log', $slug );
		}

		$this->problems[ $fingerprint ] = array(
			'fingerprint' => $fingerprint,
			'origin'      => $file['format'],
			'severity'    => $parsed['severity'],
			'type'        => substr( $parsed['type'], 0, 40 ),
			'message'     => $message,
			'file'        => $path,
			'line'        => $parsed['line'],
			'source_type' => $source[0],
			'source'      => substr( $source[1], 0, 100 ),
			'occurrences' => 1,
			'first_seen'  => $parsed['time'],
			'last_seen'   => $parsed['time'],
		);
	}

	/**
	 * Identify a problem. Numbers and long hashes in the message are ignored,
	 * so the same problem with another ID is not a new one.
	 *
	 * @param int    $severity Severity.
	 * @param string $message  Cleaned message.
	 * @param string $file     Cleaned path.
	 *
	 * @return string
	 */
	private static function fingerprint( int $severity, string $message, string $file ): string {
		$message = preg_replace( array( '/\b[0-9a-f]{12,}\b/i', '/\d+/' ), '#', $message );

		return md5( $severity . '|' . $message . '|' . $file );
	}

	/**
	 * Log files to follow.
	 *
	 * @return array[] Each with path, format, shared (whether other sites may write to it) and source (WooCommerce log name).
	 */
	private function files(): array {
		$files = $this->woocommerce_files();
		$path  = self::php_log_path();

		if ( '' !== $path && is_file( $path ) && is_readable( $path ) ) {
			$files[] = array(
				'path'   => $path,
				'format' => LogParser::PHP,
				'shared' => $this->is_shared( $path ),
				'source' => '',
			);
		}

		return $files;
	}

	/**
	 * WooCommerce log files within the retention period.
	 *
	 * @return array[]
	 */
	private function woocommerce_files(): array {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return array();
		}

		if ( method_exists( \Automattic\WooCommerce\Utilities\LoggingUtil::class, 'get_log_directory' ) ) {
			$directory = \Automattic\WooCommerce\Utilities\LoggingUtil::get_log_directory( false );
		} else {
			$directory = defined( 'WC_LOG_DIR' ) ? WC_LOG_DIR : wp_upload_dir( null, false )['basedir'] . '/wc-logs/';
		}

		$days  = Schema::retention_days();
		$files = array();

		foreach ( (array) glob( trailingslashit( $directory ) . '*.log' ) as $path ) {
			if ( ! is_readable( $path ) || ( $days > 0 && filemtime( $path ) < time() - $days * DAY_IN_SECONDS ) ) {
				continue;
			}

			$files[] = array(
				'path'   => $path,
				'format' => LogParser::WOOCOMMERCE,
				'shared' => false,
				'source' => (string) preg_replace( '/(?:\.\d+)?(?:-\d{4}-\d{2}-\d{2})?-[0-9a-f]+\.log$/', '', basename( $path ) ),
			);
		}

		return $files;
	}

	/**
	 * Path of the log PHP errors go to, or an empty string.
	 *
	 * @return string
	 */
	public static function php_log_path(): string {
		// WordPress points this at debug.log when WP_DEBUG_LOG is on.
		$path = (string) ini_get( 'error_log' );

		// Some hosts set a bare file name, which PHP creates next to the running script.
		if ( '' !== $path && ! path_is_absolute( $path ) ) {
			$path = ABSPATH . $path;
		}

		// A log left over from earlier debugging is still worth reading.
		if ( ! is_file( $path ) && is_file( WP_CONTENT_DIR . '/debug.log' ) ) {
			$path = WP_CONTENT_DIR . '/debug.log';
		}

		/**
		 * Filters the path of the PHP error log the assistant reads.
		 *
		 * @param string $path Path, or an empty string when there is none.
		 */
		return (string) apply_filters( 'ai_admin_assistant_error_log_path', $path );
	}

	/**
	 * Whether other sites may write to a log: it is outside the WordPress folder.
	 *
	 * @param string $path Log path.
	 *
	 * @return bool
	 */
	public function is_shared( string $path ): bool {
		return ! $this->resolver()->mentions_site( $path );
	}

	/**
	 * The source resolver, created when first needed.
	 *
	 * @return SourceResolver
	 */
	public function resolver(): SourceResolver {
		$this->resolver ??= SourceResolver::for_site();

		return $this->resolver;
	}
}
