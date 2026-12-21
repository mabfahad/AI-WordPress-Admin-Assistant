<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Integration;

use AIAdminAssistant\REST\RateLimiter;

/**
 * Per-user hourly limit on chat requests.
 */
final class RateLimiterTest extends IntegrationTestCase {

	private int $user_id;
	private $limit_filter;

	protected function setUp(): void {
		parent::setUp();

		$this->user_id      = $this->make_user( 'administrator' );
		$this->limit_filter = static fn() => 2;
		add_filter( 'ai_admin_assistant_rate_limit', $this->limit_filter );
	}

	protected function tearDown(): void {
		remove_filter( 'ai_admin_assistant_rate_limit', $this->limit_filter );
		delete_transient( 'ai_admin_assistant_rate_' . $this->user_id );

		parent::tearDown();
	}

	public function test_blocks_after_the_limit_until_the_window_ends(): void {
		$limiter = new RateLimiter();

		$this->assertSame( 0, $limiter->hit( $this->user_id ) );
		$this->assertSame( 0, $limiter->hit( $this->user_id ) );

		$retry_after = $limiter->hit( $this->user_id );

		$this->assertGreaterThan( 0, $retry_after );
		$this->assertLessThanOrEqual( RateLimiter::WINDOW, $retry_after );
	}

	public function test_limit_is_per_user(): void {
		$limiter = new RateLimiter();
		$other   = $this->make_user( 'administrator' );

		$limiter->hit( $this->user_id );
		$limiter->hit( $this->user_id );

		$this->assertSame( 0, $limiter->hit( $other ) );
		delete_transient( 'ai_admin_assistant_rate_' . $other );
	}

	public function test_expired_window_starts_over(): void {
		set_transient(
			'ai_admin_assistant_rate_' . $this->user_id,
			array(
				'start' => time() - RateLimiter::WINDOW - 1,
				'count' => 99,
			),
			60
		);

		$this->assertSame( 0, ( new RateLimiter() )->hit( $this->user_id ) );
	}

	public function test_zero_disables_the_limit(): void {
		$unlimited = static fn() => 0;
		add_filter( 'ai_admin_assistant_rate_limit', $unlimited, 20 );

		$limiter = new RateLimiter();

		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertSame( 0, $limiter->hit( $this->user_id ) );
		}

		remove_filter( 'ai_admin_assistant_rate_limit', $unlimited, 20 );
		$this->assertFalse( get_transient( 'ai_admin_assistant_rate_' . $this->user_id ), 'Nothing is stored when unlimited.' );
	}
}
