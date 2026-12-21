<?php
/**
 * Per-user limit on chat requests.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\REST;

defined( 'ABSPATH' ) || exit;

/**
 * Counts each user's chat requests in a fixed one-hour window, so one account
 * cannot run up the site's AI provider bill.
 *
 * The count lives in a transient that expires with its window. It holds only
 * a number and a time for a user ID, and is removed on uninstall.
 */
class RateLimiter {

	/**
	 * Default requests per user per window.
	 */
	public const DEFAULT_LIMIT = 60;

	/**
	 * Window length in seconds.
	 */
	public const WINDOW = HOUR_IN_SECONDS;

	private const TRANSIENT = 'ai_admin_assistant_rate_';

	/**
	 * Requests allowed per window for a user. 0 means unlimited.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return int
	 */
	public function limit( int $user_id ): int {
		/**
		 * Filters how many chat requests a user may send per hour.
		 *
		 * @param int $limit   Requests per hour. 0 disables the limit.
		 * @param int $user_id User ID.
		 */
		return max( 0, (int) apply_filters( 'ai_admin_assistant_rate_limit', self::DEFAULT_LIMIT, $user_id ) );
	}

	/**
	 * Count a request, unless the user is over the limit.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return int 0 when the request is allowed, else seconds until the window resets.
	 */
	public function hit( int $user_id ): int {
		$limit = $this->limit( $user_id );

		if ( 0 === $limit ) {
			return 0;
		}

		$key    = self::TRANSIENT . $user_id;
		$now    = time();
		$window = get_transient( $key );

		if ( ! is_array( $window ) || ! isset( $window['start'], $window['count'] ) || $now - (int) $window['start'] >= self::WINDOW ) {
			$window = array(
				'start' => $now,
				'count' => 0,
			);
		}

		if ( (int) $window['count'] >= $limit ) {
			return max( 1, (int) $window['start'] + self::WINDOW - $now );
		}

		++$window['count'];
		set_transient( $key, $window, (int) $window['start'] + self::WINDOW - $now );

		return 0;
	}
}
