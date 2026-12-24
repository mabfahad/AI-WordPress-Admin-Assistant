<?php
/**
 * Removes private details from log text.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Errors;

defined( 'ABSPATH' ) || exit;

/**
 * Hides server paths, e-mail and IP addresses, and keys or passwords, so log
 * text can be stored, shown and sent to an AI provider.
 */
final class Redactor {

	/**
	 * Clean a piece of log text.
	 *
	 * @param string   $text       Text.
	 * @param string[] $roots      Paths of the WordPress folder to remove.
	 * @param int      $max_length Maximum length of the result.
	 *
	 * @return string
	 */
	public static function clean( string $text, array $roots, int $max_length = 500 ): string {
		// Logs can hold any bytes, but the database and JSON need valid UTF-8.
		if ( 1 !== preg_match( '//u', $text ) ) {
			$text = (string) preg_replace( '/[^\x09\x0A\x20-\x7E]/', '?', $text );
		}

		foreach ( $roots as $root ) {
			$text = str_replace( rtrim( $root, '/\\' ), '', $text );
		}

		$patterns = array(
			'/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i'    => '[email]',
			'/\b(?:\d{1,3}\.){3}\d{1,3}\b/'               => '[ip]',
			'/\b(?:[0-9a-f]{1,4}:){4,7}[0-9a-f]{1,4}\b/i' => '[ip]',
			'/\b(?:sk|pk|rk|whsec)[_-][A-Za-z0-9_-]{8,}/' => '[hidden]',
			'/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]{8,}/i' => '$1 [hidden]',
			'/\b([a-z_]*(?:api_?key|token|secret|password|passwd|pwd))(["\']?\s*(?:=>|[=:])\s*["\']?)[^\s"\'&,;)}]+/i' => '$1$2[hidden]',
		);

		$text = (string) preg_replace( array_keys( $patterns ), array_values( $patterns ), $text );

		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max_length ) : substr( $text, 0, $max_length );
	}
}
