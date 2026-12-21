<?php
/**
 * Scheduled events tool.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Lists WP-Cron events and flags overdue ones. Event arguments are left
 * out: they can hold personal data and are rarely needed.
 */
class GetCronEventsTool implements ToolInterface {

	/**
	 * Seconds past due before an event counts as overdue.
	 */
	private const GRACE = 600;

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'get_cron_events';
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'List scheduled WP-Cron events (hook, next run, recurrence) and flag overdue ones, with whether WP-Cron is disabled. Use it for questions about scheduled tasks, missed schedules, or why something did not run.';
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
				'overdue_only' => array(
					'type'        => 'boolean',
					'description' => 'Only list overdue events. Defaults to false.',
				),
				'search'       => array(
					'type'        => 'string',
					'description' => 'Optional text the hook name must contain, e.g. "woocommerce".',
				),
				'limit'        => array(
					'type'        => 'integer',
					'description' => 'How many events to list, 1-100, soonest first. Defaults to 30.',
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
		$overdue_only = ! empty( $arguments['overdue_only'] );
		$search       = Arguments::text( $arguments, 'search', 100 );
		$limit        = Arguments::int( $arguments, 'limit', 30, 1, 100 );
		$now          = time();
		$schedules    = wp_get_schedules();
		$events       = array();
		$total        = 0;
		$overdue      = 0;

		foreach ( (array) _get_cron_array() as $timestamp => $hooks ) {
			foreach ( (array) $hooks as $hook => $instances ) {
				foreach ( (array) $instances as $event ) {
					++$total;
					$is_overdue = $timestamp < $now - self::GRACE;

					if ( $is_overdue ) {
						++$overdue;
					}

					if ( ( $overdue_only && ! $is_overdue ) || ( '' !== $search && false === stripos( (string) $hook, $search ) ) ) {
						continue;
					}

					$schedule = $event['schedule'] ?? false;
					$events[] = array(
						'hook'           => (string) $hook,
						'next_run'       => gmdate( 'c', (int) $timestamp ),
						'seconds'        => (int) $timestamp - $now,
						'overdue'        => $is_overdue,
						'recurrence'     => $schedule ? (string) ( $schedules[ $schedule ]['display'] ?? $schedule ) : 'once',
						'argument_count' => count( (array) ( $event['args'] ?? array() ) ),
					);
				}//end foreach
			}//end foreach
		}//end foreach

		return array(
			'wp_cron_disabled'  => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'alternate_wp_cron' => defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON,
			'total_events'      => $total,
			'overdue_events'    => $overdue,
			'note'              => 'An event is overdue when its run time passed more than 10 minutes ago. "seconds" is negative for events in the past.',
			'events'            => array_slice( $events, 0, $limit ),
		);
	}
}
