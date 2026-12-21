<?php
/**
 * Activity screen.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Admin;

use AIAdminAssistant\Data\ActivityLog;
use AIAdminAssistant\Data\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the tools the assistant ran, newest first.
 */
class ActivityPage {

	private const PER_PAGE = 50;

	/**
	 * Constructor.
	 *
	 * @param ActivityLog $log Activity log.
	 */
	public function __construct( private readonly ActivityLog $log ) {
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'ai-admin-assistant' ) );
		}

		// Display only: pagination.
		$page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$data = $this->log->page( $page, self::PER_PAGE );
		$days = Schema::retention_days();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AI Assistant Activity', 'ai-admin-assistant' ); ?></h1>
			<p>
				<?php
				esc_html_e( 'Every tool the assistant ran to answer a question, with who asked and the arguments the model chose. Questions and answers are not logged here.', 'ai-admin-assistant' );
				echo ' ';
				echo esc_html(
					0 === $days
						? __( 'Entries are kept until you delete the plugin.', 'ai-admin-assistant' )
						/* translators: %d: number of days. */
						: sprintf( _n( 'Entries are deleted after %d day.', 'Entries are deleted after %d days.', $days, 'ai-admin-assistant' ), $days )
				);
				?>
			</p>

			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Date', 'ai-admin-assistant' ); ?></th>
						<th scope="col"><?php esc_html_e( 'User', 'ai-admin-assistant' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Tool', 'ai-admin-assistant' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Arguments', 'ai-admin-assistant' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Result', 'ai-admin-assistant' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $data['rows'] ) ) : ?>
						<tr><td colspan="5"><?php esc_html_e( 'No activity yet.', 'ai-admin-assistant' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $data['rows'] as $row ) : ?>
						<?php $user = get_userdata( (int) $row['user_id'] ); ?>
						<tr>
							<td><?php echo esc_html( get_date_from_gmt( $row['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
							<td><?php echo esc_html( $user ? $user->display_name : __( '(deleted user)', 'ai-admin-assistant' ) ); ?></td>
							<td><code><?php echo esc_html( $row['tool'] ); ?></code></td>
							<td>
								<?php if ( '[]' !== $row['arguments'] ) : ?>
									<code><?php echo esc_html( $row['arguments'] ); ?></code>
								<?php endif; ?>
							</td>
							<td><?php echo $row['is_error'] ? esc_html__( 'Failed', 'ai-admin-assistant' ) : esc_html__( 'OK', 'ai-admin-assistant' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php
			$links = paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $page,
					'total'   => (int) ceil( $data['total'] / self::PER_PAGE ),
				)
			);

			if ( $links ) {
				echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>';
			}
			?>
		</div>
		<?php
	}
}
