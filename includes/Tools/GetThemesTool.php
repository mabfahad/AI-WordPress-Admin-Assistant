<?php
/**
 * Themes tool.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only list of installed themes.
 */
class GetThemesTool implements ToolInterface {

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'get_themes';
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'List installed WordPress themes with version, author, parent theme, whether each is active, whether it is a block theme, and whether an update is available.';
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
		return 'switch_themes';
	}

	/**
	 * Run the tool.
	 *
	 * @param array $arguments Unused.
	 *
	 * @return array
	 */
	public function execute( array $arguments = array() ): array {
		$active  = get_stylesheet();
		$updates = get_site_transient( 'update_themes' );
		$updates = is_object( $updates ) && isset( $updates->response ) ? (array) $updates->response : array();
		$themes  = array();

		foreach ( wp_get_themes() as $slug => $theme ) {
			$themes[] = array(
				'slug'             => $slug,
				'name'             => $theme->get( 'Name' ),
				'version'          => $theme->get( 'Version' ),
				'author'           => wp_strip_all_tags( $theme->get( 'Author' ) ),
				'parent'           => $theme->parent() ? $theme->parent()->get_stylesheet() : null,
				'active'           => $slug === $active,
				'block_theme'      => $theme->is_block_theme(),
				'update_available' => $updates[ $slug ]['new_version'] ?? null,
			);
		}

		return array(
			'total'        => count( $themes ),
			'active_theme' => $active,
			'themes'       => $themes,
		);
	}
}
