<?php
/**
 * Log entry parser.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Errors;

defined( 'ABSPATH' ) || exit;

/**
 * Turns one entry of a PHP error log or a WooCommerce log file into its parts.
 */
final class LogParser {

	public const PHP         = 'php';
	public const WOOCOMMERCE = 'woocommerce';

	/*
	 * Severities, most serious first.
	 */
	public const CRITICAL = 1;
	public const ERROR    = 2;
	public const WARNING  = 3;
	public const NOTICE   = 4;

	private const PHP_HEADER = '/^\[(\d{2}-[A-Z][a-z]{2}-\d{4} \d{2}:\d{2}:\d{2}[^\]]*)\] /';

	private const WOOCOMMERCE_HEADER = '/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:[+-]\d{2}:\d{2}|Z)) ([A-Z]+) /';

	/**
	 * Severity of each kind of PHP error. Other kinds count as notices.
	 */
	private const PHP_SEVERITY = array(
		'fatal error'             => self::CRITICAL,
		'parse error'             => self::CRITICAL,
		'recoverable fatal error' => self::CRITICAL,
		'catchable fatal error'   => self::CRITICAL,
		'core error'              => self::CRITICAL,
		'compile error'           => self::CRITICAL,
		'warning'                 => self::WARNING,
		'core warning'            => self::WARNING,
		'compile warning'         => self::WARNING,
	);

	private const WOOCOMMERCE_SEVERITY = array(
		'EMERGENCY' => self::CRITICAL,
		'ALERT'     => self::CRITICAL,
		'CRITICAL'  => self::CRITICAL,
		'ERROR'     => self::ERROR,
	);

	/**
	 * Whether a line starts a new entry.
	 *
	 * @param string $line   Line.
	 * @param string $format Log format: PHP or WOOCOMMERCE.
	 *
	 * @return bool
	 */
	public static function starts_entry( string $line, string $format ): bool {
		if ( '' === $line ) {
			return false;
		}

		return self::PHP === $format
			? '[' === $line[0] && 1 === preg_match( self::PHP_HEADER, $line )
			: ctype_digit( $line[0] ) && 1 === preg_match( self::WOOCOMMERCE_HEADER, $line );
	}

	/**
	 * Parse an entry.
	 *
	 * @param string $entry    Entry, with its continuation lines.
	 * @param string $format   Log format: PHP or WOOCOMMERCE.
	 * @param bool   $is_fatal Whether the file is WooCommerce's log of fatal errors.
	 *
	 * @return array{time: int, type: string, severity: int, message: string, file: string, line: int, frames: string[]}|null
	 *               Null when the entry is not a problem worth recording.
	 */
	public static function parse( string $entry, string $format, bool $is_fatal = false ): ?array {
		return self::PHP === $format ? self::parse_php( $entry ) : self::parse_woocommerce( $entry, $is_fatal );
	}

	/**
	 * Parse a PHP error log entry.
	 *
	 * @param string $entry Entry.
	 *
	 * @return array|null
	 */
	private static function parse_php( string $entry ): ?array {
		if ( ! preg_match( self::PHP_HEADER, $entry, $header ) ) {
			return null;
		}

		$time = strtotime( $header[1] );
		$body = trim( substr( $entry, strlen( $header[0] ) ) );

		// Xdebug writes its stack trace as separate entries.
		if ( false === $time || '' === $body || preg_match( '/^PHP (?:Stack trace:|\s*\d+\. )/', $body ) ) {
			return null;
		}

		// PHP logs a failed include twice; "Failed to open stream" is the clearer one.
		if ( preg_match( '/^PHP Warning:\s+include(?:_once)?\(\): Failed opening /', $body ) ) {
			return null;
		}

		if ( preg_match( '/^PHP ([A-Z][A-Za-z ]+?):\s+/', $body, $kind ) ) {
			$type     = $kind[1];
			$severity = self::PHP_SEVERITY[ strtolower( $type ) ] ?? self::NOTICE;
			$body     = substr( $body, strlen( $kind[0] ) );
		} elseif ( str_starts_with( $body, 'WordPress database error' ) ) {
			$type     = 'Database error';
			$severity = self::ERROR;
			$body     = trim( substr( $body, strlen( 'WordPress database error' ) ) );
		} else {
			$type     = 'Logged message';
			$severity = self::NOTICE;
		}

		return array(
			'time'     => $time,
			'type'     => $type,
			'severity' => $severity,
		) + self::locate( $body );
	}

	/**
	 * Parse a WooCommerce log entry. Levels below "error" are skipped.
	 *
	 * @param string $entry    Entry.
	 * @param bool   $is_fatal Whether it comes from the log of fatal errors.
	 *
	 * @return array|null
	 */
	private static function parse_woocommerce( string $entry, bool $is_fatal ): ?array {
		if ( ! preg_match( self::WOOCOMMERCE_HEADER, $entry, $header ) ) {
			return null;
		}

		$time     = strtotime( $header[1] );
		$severity = self::WOOCOMMERCE_SEVERITY[ $header[2] ] ?? null;

		if ( false === $time || null === $severity ) {
			return null;
		}

		$parts   = explode( ' CONTEXT: ', substr( $entry, strlen( $header[0] ) ), 2 );
		$context = isset( $parts[1] ) ? json_decode( trim( $parts[1] ), true ) : null;
		$located = self::locate( trim( $parts[0] ) );

		if ( '' === $located['message'] ) {
			return null;
		}

		if ( '' === $located['file'] && is_string( $context['error']['file'] ?? null ) ) {
			$located['file'] = $context['error']['file'];
			$located['line'] = (int) ( $context['error']['line'] ?? 0 );
		}

		return array(
			'time'     => $time,
			'type'     => $is_fatal ? 'Fatal error' : 'Store error',
			'severity' => $severity,
		) + $located;
	}

	/**
	 * Split a message from its file, line and stack trace.
	 *
	 * @param string $body Message as logged.
	 *
	 * @return array{message: string, file: string, line: int, frames: string[]}
	 */
	private static function locate( string $body ): array {
		$parts  = preg_split( '/\R\s*(?:Stack trace:|#0 )/', $body, 2 );
		$head   = trim( $parts[0] );
		$frames = array();
		$file   = '';
		$line   = 0;

		if ( isset( $parts[1] ) && preg_match_all( '/^\s*(?:#\d+ )?((?:\/|[A-Za-z]:[\\\\\/])[^(\r\n]+)\(\d+\)/m', $parts[1], $matches ) ) {
			$frames = $matches[1];
		}

		if ( preg_match( '/^(.*) in ((?:\/|[A-Za-z]:[\\\\\/]).+?)(?::| on line )(\d+)$/s', $head, $match ) ) {
			$head = trim( $match[1] );
			$file = $match[2];
			$line = (int) $match[3];
		} elseif ( preg_match_all( '/(?:^|\s)((?:\/|[A-Za-z]:[\\\\\/])\S+\.php)\b/', $head, $matches ) ) {
			// No file of its own, but a path in the text still tells whose error it is.
			$frames = $matches[1];
		}

		return array(
			'message' => $head,
			'file'    => $file,
			'line'    => $line,
			'frames'  => $frames,
		);
	}
}
