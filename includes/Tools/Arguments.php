<?php
/**
 * Argument helpers for tools.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Reads untrusted tool arguments into safe values.
 */
final class Arguments {

	/**
	 * An integer clamped to a range.
	 *
	 * @param array  $arguments Arguments.
	 * @param string $key       Key.
	 * @param int    $default_value Default.
	 * @param int    $min       Minimum.
	 * @param int    $max       Maximum.
	 *
	 * @return int
	 */
	public static function int( array $arguments, string $key, int $default_value, int $min, int $max ): int {
		$value = isset( $arguments[ $key ] ) && is_numeric( $arguments[ $key ] ) ? (int) $arguments[ $key ] : $default_value;

		return max( $min, min( $max, $value ) );
	}

	/**
	 * A value from an allow list.
	 *
	 * @param array    $arguments Arguments.
	 * @param string   $key       Key.
	 * @param string[] $allowed   Allowed values.
	 * @param string   $default_value Default.
	 *
	 * @return string
	 */
	public static function choice( array $arguments, string $key, array $allowed, string $default_value ): string {
		$value = isset( $arguments[ $key ] ) && is_string( $arguments[ $key ] ) ? $arguments[ $key ] : '';

		return in_array( $value, $allowed, true ) ? $value : $default_value;
	}

	/**
	 * A sanitized single-line string.
	 *
	 * @param array  $arguments Arguments.
	 * @param string $key       Key.
	 * @param int    $max_length Maximum length.
	 *
	 * @return string
	 */
	public static function text( array $arguments, string $key, int $max_length = 200 ): string {
		$value = isset( $arguments[ $key ] ) && is_scalar( $arguments[ $key ] ) ? sanitize_text_field( (string) $arguments[ $key ] ) : '';

		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max_length ) : substr( $value, 0, $max_length );
	}
}
