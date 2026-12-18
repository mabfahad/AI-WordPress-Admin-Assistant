<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Unit;

abstract class TestCase extends \PHPUnit\Framework\TestCase {

	protected function setUp(): void {
		parent::setUp();
		ai_admin_assistant_test_reset();
	}

	/**
	 * Queue an HTTP response for the next wp_remote_post().
	 */
	protected function queue_http( array|string $body, int $code = 200 ): void {
		$GLOBALS['ai_admin_assistant_test']['http'][] = array(
			'code' => $code,
			'body' => $body,
		);
	}

	/**
	 * Requests sent through wp_remote_post().
	 */
	protected function requests(): array {
		return $GLOBALS['ai_admin_assistant_test']['requests'];
	}

	protected function grant( string ...$caps ): void {
		$GLOBALS['ai_admin_assistant_test']['caps'] = $caps;
	}

	protected function tools(): array {
		return array(
			array(
				'type'        => 'function',
				'name'        => 'get_plugins',
				'description' => 'List plugins.',
				'parameters'  => array(
					'type'       => 'object',
					'properties' => new \stdClass(),
				),
			),
		);
	}
}
