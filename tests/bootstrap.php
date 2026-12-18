<?php
/**
 * Test bootstrap.
 *
 * Unit tests run without WordPress; the WordPress functions the classes call
 * are stubbed in tests/stubs.php.
 *
 * Integration tests (AI_ADMIN_ASSISTANT_INTEGRATION=1) load a real site through
 * wp-load.php. They create their own fixtures and delete them afterwards, and
 * never call a real AI provider: HTTP requests are answered by a filter.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

if ( getenv( 'AI_ADMIN_ASSISTANT_INTEGRATION' ) ) {
	$ai_admin_assistant_wp_load = getenv( 'WP_LOAD_PATH' ) ? getenv( 'WP_LOAD_PATH' ) : dirname( __DIR__, 4 ) . '/wp-load.php';
	// wp-load.php reads these when run from the command line.
	$_SERVER['HTTP_HOST']   = 'localhost';
	$_SERVER['REQUEST_URI'] = '/';
	require_once $ai_admin_assistant_wp_load;
	return;
}

require_once __DIR__ . '/stubs.php';
