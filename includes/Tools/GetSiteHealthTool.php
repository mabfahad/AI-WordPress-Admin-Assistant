<?php
/**
 * Site Health tool.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the Site Health checks WordPress runs on page load (the "direct"
 * tests) and reports the ones that need attention.
 *
 * The slower "async" tests (loopback, REST API, background updates) are not
 * run; their last result from the Site Health screen is included as counts.
 */
class GetSiteHealthTool implements ToolInterface {

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'get_site_health';
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'Run the WordPress Site Health checks and return the issues found (critical or recommended), each with a short explanation, plus the counts from the last full Site Health run. Use it for questions about site problems, security or performance recommendations.';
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
				'include_passed' => array(
					'type'        => 'boolean',
					'description' => 'Also list the checks that passed. Defaults to false.',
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
		return 'view_site_health_checks';
	}

	/**
	 * Run the tool.
	 *
	 * @param array $arguments Arguments.
	 *
	 * @return array
	 *
	 * @throws ToolException When Site Health is not available.
	 */
	public function execute( array $arguments = array() ): array {
		if ( ! class_exists( 'WP_Site_Health' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
		}

		// The direct tests use admin helpers that are not loaded on REST requests.
		require_once ABSPATH . 'wp-admin/includes/admin.php';

		$include_passed = ! empty( $arguments['include_passed'] );
		$health         = \WP_Site_Health::get_instance();
		$checks         = array();

		foreach ( \WP_Site_Health::get_tests()['direct'] ?? array() as $test ) {
			$result = $this->run_test( $health, $test );

			if ( ! is_array( $result ) || empty( $result['status'] ) ) {
				continue;
			}

			if ( 'good' === $result['status'] && ! $include_passed ) {
				continue;
			}

			$checks[] = array(
				'id'          => sanitize_key( (string) ( $result['test'] ?? '' ) ),
				'status'      => (string) $result['status'],
				'label'       => $this->plain( (string) ( $result['label'] ?? '' ) ),
				'category'    => $this->plain( (string) ( $result['badge']['label'] ?? '' ) ),
				'description' => wp_trim_words( $this->plain( (string) ( $result['description'] ?? '' ) ), 60, '…' ),
			);
		}

		// Critical first, then recommended.
		usort(
			$checks,
			static fn( $a, $b ) => array_search( $a['status'], array( 'critical', 'recommended', 'good' ), true )
				<=> array_search( $b['status'], array( 'critical', 'recommended', 'good' ), true )
		);

		$last_run = json_decode( (string) get_transient( 'health-check-site-status-result' ), true );

		return array(
			'checks'        => $checks,
			'last_full_run' => is_array( $last_run ) ? array_map( 'intval', $last_run ) : null,
			'note'          => 'Loopback, REST API and background update checks are only run on the Tools > Site Health screen.',
			'screen_url'    => admin_url( 'site-health.php' ),
		);
	}

	/**
	 * Plain text from Site Health HTML: tags become spaces, entities are decoded.
	 *
	 * @param string $html HTML.
	 *
	 * @return string
	 */
	private function plain( string $html ): string {
		$text = wp_strip_all_tags( str_replace( '<', ' <', $html ) );

		return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) );
	}

	/**
	 * Run one direct test the way the Site Health screen does.
	 *
	 * @param \WP_Site_Health $health Site Health instance.
	 * @param array           $test   Test definition.
	 *
	 * @return mixed Test result.
	 */
	private function run_test( \WP_Site_Health $health, array $test ) {
		$callback = $test['test'] ?? null;

		try {
			if ( is_string( $callback ) ) {
				$method = 'get_test_' . $callback;

				return method_exists( $health, $method ) ? $health->$method() : null;
			}

			return is_callable( $callback ) ? call_user_func( $callback ) : null;
		} catch ( \Throwable $exception ) {
			// One failing check (often from another plugin) must not hide the rest.
			return null;
		}
	}
}
