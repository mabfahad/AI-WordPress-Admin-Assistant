<?php
/**
 * Site information tool.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only overview of the WordPress installation and server environment.
 */
class GetSiteInfoTool implements ToolInterface {

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'get_site_info';
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'Get information about this WordPress installation: site name, URLs, WordPress/PHP/database versions, language, timezone, multisite status, active theme, debug mode, memory and upload limits, HTTPS, permalink structure, object cache and cron status.';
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
		return 'manage_options';
	}

	/**
	 * Run the tool.
	 *
	 * @param array $arguments Unused.
	 *
	 * @return array
	 */
	public function execute( array $arguments = array() ): array {
		global $wpdb;

		$theme = wp_get_theme();

		return array(
			'site_name'                  => get_bloginfo( 'name' ),
			'tagline'                    => get_bloginfo( 'description' ),
			'site_url'                   => site_url(),
			'home_url'                   => home_url(),
			'wordpress_version'          => get_bloginfo( 'version' ),
			'php_version'                => PHP_VERSION,
			'database_version'           => $wpdb->db_version(),
			'language'                   => get_locale(),
			'timezone'                   => wp_timezone_string(),
			'is_multisite'               => is_multisite(),
			'environment_type'           => wp_get_environment_type(),
			'active_theme'               => array(
				'name'    => $theme->get( 'Name' ),
				'version' => $theme->get( 'Version' ),
				'parent'  => $theme->parent() ? $theme->parent()->get( 'Name' ) : null,
			),
			'debug_mode'                 => defined( 'WP_DEBUG' ) && WP_DEBUG,
			'memory_limit'               => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : ini_get( 'memory_limit' ),
			'max_upload_size'            => size_format( wp_max_upload_size() ),
			'https'                      => wp_is_using_https(),
			'permalink_structure'        => get_option( 'permalink_structure' ) ? get_option( 'permalink_structure' ) : 'plain',
			'search_engines_discouraged' => '0' === (string) get_option( 'blog_public' ),
			'object_cache'               => wp_using_ext_object_cache(),
			'cron_disabled'              => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
		);
	}
}
