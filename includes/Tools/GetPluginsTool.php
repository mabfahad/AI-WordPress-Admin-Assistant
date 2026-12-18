<?php
/**
 * Plugins tool.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only list of installed plugins.
 */
class GetPluginsTool implements ToolInterface {

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'get_plugins';
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'List installed WordPress plugins with name, version, author, whether each is active, and whether an update is available. Can filter by status.';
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
				'status' => array(
					'type'        => 'string',
					'description' => 'Which plugins to list. Defaults to all.',
					'enum'        => array( 'all', 'active', 'inactive', 'update_available' ),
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
		return 'activate_plugins';
	}

	/**
	 * Run the tool.
	 *
	 * @param array $arguments Arguments.
	 *
	 * @return array
	 */
	public function execute( array $arguments = array() ): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$status  = Arguments::choice( $arguments, 'status', array( 'all', 'active', 'inactive', 'update_available' ), 'all' );
		$updates = get_site_transient( 'update_plugins' );
		$updates = is_object( $updates ) && isset( $updates->response ) ? (array) $updates->response : array();

		$list   = array();
		$active = 0;

		foreach ( get_plugins() as $file => $data ) {
			$is_active = is_plugin_active( $file );
			$update    = isset( $updates[ $file ]->new_version ) ? (string) $updates[ $file ]->new_version : null;

			if ( $is_active ) {
				++$active;
			}

			if (
				( 'active' === $status && ! $is_active ) ||
				( 'inactive' === $status && $is_active ) ||
				( 'update_available' === $status && null === $update )
			) {
				continue;
			}

			$list[] = array(
				'file'             => $file,
				'name'             => $data['Name'] ?? '',
				'version'          => $data['Version'] ?? '',
				'author'           => wp_strip_all_tags( $data['Author'] ?? '' ),
				'active'           => $is_active,
				'network_active'   => is_multisite() && is_plugin_active_for_network( $file ),
				'update_available' => $update,
			);
		}//end foreach

		$total = count( get_plugins() );

		return array(
			'total_installed' => $total,
			'active'          => $active,
			'inactive'        => $total - $active,
			'filter'          => $status,
			'plugins'         => $list,
		);
	}
}
