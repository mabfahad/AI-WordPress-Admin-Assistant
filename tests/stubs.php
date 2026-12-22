<?php
/**
 * Minimal stand-ins for the WordPress functions used by classes under unit test.
 *
 * State lives in $GLOBALS['ai_admin_assistant_test'] so each test can reset it.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

$GLOBALS['ai_admin_assistant_test'] = array(
	'options'  => array(),
	'filters'  => array(),
	'caps'     => array(),
	'http'     => array(),
	'requests' => array(),
);

function ai_admin_assistant_test_reset(): void {
	$GLOBALS['ai_admin_assistant_test'] = array(
		'options'  => array(),
		'filters'  => array(),
		'caps'     => array(),
		'http'     => array(),
		'requests' => array(),
	);
}

class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = 'default' ) {
	return $text;
}

function esc_html__( $text, $domain = 'default' ) {
	return $text;
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function wp_specialchars_decode( $text, $quote_style = ENT_NOQUOTES ) {
	return htmlspecialchars_decode( (string) $text, $quote_style );
}

function wp_json_encode( $data, $options = 0, $depth = 512 ) {
	return json_encode( $data, $options, $depth );
}

function apply_filters( $hook_name, $value, ...$args ) {
	if ( isset( $GLOBALS['ai_admin_assistant_test']['filters'][ $hook_name ] ) ) {
		return call_user_func( $GLOBALS['ai_admin_assistant_test']['filters'][ $hook_name ], $value, ...$args );
	}
	return $value;
}

function do_action( $hook_name, ...$args ) {
	if ( isset( $GLOBALS['ai_admin_assistant_test']['filters'][ $hook_name ] ) ) {
		call_user_func( $GLOBALS['ai_admin_assistant_test']['filters'][ $hook_name ], ...$args );
	}
}

function get_option( $option, $default_value = false ) {
	return $GLOBALS['ai_admin_assistant_test']['options'][ $option ] ?? $default_value;
}

function update_option( $option, $value, $autoload = null ) {
	$GLOBALS['ai_admin_assistant_test']['options'][ $option ] = $value;
	return true;
}

function wp_parse_args( $args, $defaults = array() ) {
	return array_merge( $defaults, (array) $args );
}

function current_user_can( $capability, ...$args ) {
	return in_array( $capability, $GLOBALS['ai_admin_assistant_test']['caps'], true );
}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function sanitize_text_field( $str ) {
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $str ) ) );
}

function sanitize_textarea_field( $str ) {
	return trim( strip_tags( (string) $str ) );
}

function absint( $maybeint ) {
	return abs( (int) $maybeint );
}

function get_bloginfo( $show = '' ) {
	return 'name' === $show ? 'Test Site' : '';
}

function home_url( $path = '' ) {
	return 'https://example.test' . $path;
}

function wp_roles() {
	return new class() {
		public function get_names() {
			return array(
				'administrator' => 'Administrator',
				'editor'        => 'Editor',
				'shop_manager'  => 'Shop manager',
			);
		}
	};
}

function translate_user_role( $name ) {
	return $name;
}

function get_user_locale( $user = 0 ) {
	return 'de_DE';
}

function wp_date( $format, $timestamp = null ) {
	return gmdate( $format, $timestamp ?? time() );
}

/**
 * Records the request and answers it from the queue in $GLOBALS['ai_admin_assistant_test']['http'].
 * Each queued item is either a WP_Error or array( 'code' => int, 'body' => array|string ).
 */
function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['ai_admin_assistant_test']['requests'][] = array(
		'url'  => $url,
		'args' => $args,
		'body' => json_decode( $args['body'] ?? '', true ),
	);

	$next = array_shift( $GLOBALS['ai_admin_assistant_test']['http'] );

	if ( null === $next ) {
		return new WP_Error( 'http_request_failed', 'No queued test response.' );
	}

	if ( $next instanceof WP_Error ) {
		return $next;
	}

	return array(
		'response' => array( 'code' => $next['code'] ?? 200 ),
		'body'     => is_string( $next['body'] ) ? $next['body'] : json_encode( $next['body'] ),
	);
}

function wp_remote_get( $url, $args = array() ) {
	return wp_remote_post( $url, $args );
}

function wp_remote_retrieve_response_code( $response ) {
	return $response['response']['code'] ?? '';
}

function wp_remote_retrieve_body( $response ) {
	return $response['body'] ?? '';
}

function untrailingslashit( $value ) {
	return rtrim( $value, '/\\' );
}

function esc_url_raw( $url, $protocols = null ) {
	$scheme = strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) );

	return ( null === $protocols || in_array( $scheme, $protocols, true ) ) ? $url : '';
}

function sanitize_email( $email ) {
	return trim( (string) $email );
}

function is_email( $email ) {
	return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
}

function get_current_user_id() {
	return (int) ( $GLOBALS['ai_admin_assistant_test']['user_id'] ?? 0 );
}
