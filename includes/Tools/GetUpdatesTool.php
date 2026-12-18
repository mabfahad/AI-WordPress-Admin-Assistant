<?php
/**
 * Updates tool.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only summary of pending core, plugin, theme and translation updates.
 *
 * Uses the update data WordPress already cached; it does not contact
 * WordPress.org.
 */
class GetUpdatesTool implements ToolInterface {

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'get_updates';
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'Get available WordPress core, plugin, theme and translation updates, from the update data WordPress last fetched, with the time of that last check.';
	}

	/**
	 * Argument schema.
	 *
	 * @return array
	 */
	public function get_parameters(): array {
		return array(
			'type'       => 'object',
			'properties' => array(),
		);
	}

	/**
	 * Required capability.
	 *
	 * @return string
	 */
	public function get_capability(): string {
		return 'update_plugins';
	}

	/**
	 * Run the tool.
	 *
	 * @param array $arguments Unused.
	 *
	 * @return array
	 */
	public function execute( array $arguments = array() ): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$core         = get_site_transient( 'update_core' );
		$plugins      = get_site_transient( 'update_plugins' );
		$themes       = get_site_transient( 'update_themes' );
		$core_updates = array();

		if ( is_object( $core ) && ! empty( $core->updates ) ) {
			foreach ( $core->updates as $update ) {
				if ( isset( $update->response ) && 'upgrade' === $update->response ) {
					$core_updates[] = $update->current ?? $update->version ?? '';
				}
			}
		}

		$installed      = get_plugins();
		$plugin_updates = array();

		if ( is_object( $plugins ) && ! empty( $plugins->response ) ) {
			foreach ( $plugins->response as $file => $update ) {
				$plugin_updates[] = array(
					'name'            => $installed[ $file ]['Name'] ?? $file,
					'current_version' => $installed[ $file ]['Version'] ?? null,
					'new_version'     => $update->new_version ?? null,
				);
			}
		}

		$theme_updates = array();

		if ( is_object( $themes ) && ! empty( $themes->response ) ) {
			foreach ( $themes->response as $slug => $update ) {
				$theme = wp_get_theme( $slug );

				$theme_updates[] = array(
					'name'            => $theme->exists() ? $theme->get( 'Name' ) : $slug,
					'current_version' => $theme->exists() ? $theme->get( 'Version' ) : null,
					'new_version'     => $update['new_version'] ?? null,
				);
			}
		}

		$translations = count( wp_get_translation_updates() );
		$last_checked = is_object( $plugins ) && isset( $plugins->last_checked ) ? (int) $plugins->last_checked : 0;

		return array(
			'wordpress_version'   => get_bloginfo( 'version' ),
			'core_update'         => $core_updates[0] ?? null,
			'plugin_updates'      => $plugin_updates,
			'theme_updates'       => $theme_updates,
			'translation_updates' => $translations,
			'last_checked'        => $last_checked ? gmdate( 'c', $last_checked ) : null,
		);
	}
}
