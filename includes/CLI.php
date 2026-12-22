<?php
/**
 * WP-CLI commands.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant;

use AIAdminAssistant\AI\AIOrchestrator;
use Closure;
use Throwable;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Ask the AI assistant about the site from the command line.
 *
 * The assistant uses the same read-only, capability-checked tools as in the
 * admin, so run it as a user who can use it with the global --user flag.
 */
class CLI {

	/**
	 * Constructor.
	 *
	 * @param Closure      $orchestrator_factory Returns an AIOrchestrator.
	 * @param WeeklyReport $report               Weekly report.
	 */
	public function __construct(
		private readonly Closure $orchestrator_factory,
		private readonly WeeklyReport $report
	) {
	}

	/**
	 * Ask the assistant a question about the site.
	 *
	 * ## OPTIONS
	 *
	 * <question>
	 * : The question.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: text
	 * options:
	 *   - text
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai-assistant ask "Which plugins have updates?" --user=admin
	 *     wp ai-assistant ask "Low-stock products?" --user=shopmanager --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 *
	 * @return void
	 */
	public function ask( array $args, array $assoc_args ): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			WP_CLI::error( 'Run this as a user who can use the assistant, for example with --user=admin.' );
		}

		try {
			$orchestrator = ( $this->orchestrator_factory )();
			$reply        = $orchestrator instanceof AIOrchestrator ? $orchestrator->respond( (string) $args[0] ) : null;
		} catch ( Throwable $exception ) {
			WP_CLI::error( wp_specialchars_decode( $exception->getMessage(), ENT_QUOTES ) );
		}

		if ( null === $reply ) {
			WP_CLI::error( 'The assistant is not available.' );
		}

		if ( 'json' === ( $assoc_args['format'] ?? 'text' ) ) {
			WP_CLI::line( (string) wp_json_encode( $reply->to_array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			return;
		}

		WP_CLI::line( $reply->content );
	}

	/**
	 * Write the weekly report and e-mail it to its recipients now.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai-assistant report
	 *
	 * @return void
	 */
	public function report(): void {
		$result = $this->report->send();

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		WP_CLI::success( 'The weekly report was sent.' );
	}
}
