<?php
/**
 * Error log tool.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Returns the newest lines of the PHP error log WordPress writes to.
 *
 * Only the configured log is read; the model cannot choose a path. The
 * WordPress path, e-mail addresses and IP addresses are redacted.
 */
class GetErrorLogTool implements ToolInterface {

	/**
	 * Most bytes read from the end of the log.
	 */
	private const MAX_BYTES = 262144;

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
		return 'Read the newest lines of the PHP error log (debug.log), for questions about errors, warnings, crashes or a broken page. Can filter by a keyword such as a plugin folder name. Says whether logging is enabled if there is no log.';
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
				'lines'  => array(
					'type'        => 'integer',
					'description' => 'How many of the newest matching lines to return, 1-200. Defaults to 50.',
				),
				'search' => array(
					'type'        => 'string',
					'description' => 'Optional case-insensitive text the lines must contain, e.g. "Fatal" or a plugin folder name.',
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
		$limit  = Arguments::int( $arguments, 'lines', 50, 1, 200 );
		$search = Arguments::text( $arguments, 'search', 100 );
		$path   = $this->log_path();
		$status = array(
			'wp_debug'     => defined( 'WP_DEBUG' ) && WP_DEBUG,
			'wp_debug_log' => defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG,
		);

		if ( '' === $path || ! is_readable( $path ) ) {
			return $status + array(
				'found' => false,
				'note'  => 'No readable error log. To record errors, set WP_DEBUG and WP_DEBUG_LOG to true in wp-config.php (and WP_DEBUG_DISPLAY to false on a live site).',
			);
		}

		$lines = $this->tail( $path );

		if ( '' !== $search ) {
			$lines = array_values( array_filter( $lines, static fn( $line ) => false !== stripos( $line, $search ) ) );
		}

		$lines = array_map( array( $this, 'redact' ), array_slice( $lines, -$limit ) );

		return $status + array(
			'found'         => true,
			'size_kb'       => (int) round( (int) filesize( $path ) / 1024 ),
			'last_modified' => gmdate( 'c', (int) filemtime( $path ) ),
			'lines'         => $lines,
		);
	}

	/**
	 * Path of the log WordPress writes to, or an empty string.
	 *
	 * @return string
	 */
	private function log_path(): string {
		if ( defined( 'WP_DEBUG_LOG' ) && is_string( WP_DEBUG_LOG ) && '' !== WP_DEBUG_LOG ) {
			return WP_DEBUG_LOG;
		}

		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			return WP_CONTENT_DIR . '/debug.log';
		}

		$default = WP_CONTENT_DIR . '/debug.log';

		// A log left over from earlier debugging is still worth reading.
		return is_readable( $default ) ? $default : (string) ini_get( 'error_log' );
	}

	/**
	 * Non-empty lines from the end of the file.
	 *
	 * @param string $path File path.
	 *
	 * @return string[]
	 */
	private function tail( string $path ): array {
		$size   = (int) filesize( $path );
		$offset = max( 0, $size - self::MAX_BYTES );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, read from an offset.
		$data = (string) file_get_contents( $path, false, null, $offset );

		$lines = preg_split( '/\r\n|\r|\n/', $data );

		// The first line may be cut in half by the offset.
		if ( $offset > 0 ) {
			array_shift( $lines );
		}

		return array_values( array_filter( array_map( 'trim', $lines ), 'strlen' ) );
	}

	/**
	 * Hide the server path, e-mail addresses and IP addresses in a line.
	 *
	 * @param string $line Log line.
	 *
	 * @return string
	 */
	private function redact( string $line ): string {
		$line = str_replace( untrailingslashit( ABSPATH ), '', $line );
		$line = (string) preg_replace( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $line );
		$line = (string) preg_replace( '/\b(?:\d{1,3}\.){3}\d{1,3}\b/', '[ip]', $line );
		$line = (string) preg_replace( '/\b(?:[0-9a-f]{1,4}:){4,7}[0-9a-f]{1,4}\b/i', '[ip]', $line );

		return function_exists( 'mb_substr' ) ? mb_substr( $line, 0, 500 ) : substr( $line, 0, 500 );
	}
}
