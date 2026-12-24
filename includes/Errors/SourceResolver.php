<?php
/**
 * Finds what an error belongs to.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Errors;

defined( 'ABSPATH' ) || exit;

/**
 * Names the plugin, theme or WordPress itself behind a file path.
 */
class SourceResolver {

	/**
	 * Names of installed plugins by folder, loaded when first needed.
	 *
	 * @var array<string, string>|null
	 */
	private ?array $plugin_names = null;

	/**
	 * Constructor.
	 *
	 * @param string[]                $roots       Paths of the WordPress folder.
	 * @param array<string, string[]> $directories Paths per source type: plugin, mu-plugin, theme.
	 */
	public function __construct( private readonly array $roots, private readonly array $directories ) {
	}

	/**
	 * Resolver for this site.
	 *
	 * @return self
	 */
	public static function for_site(): self {
		return new self(
			self::variants( ABSPATH, WP_CONTENT_DIR ),
			array(
				'plugin'    => self::variants( WP_PLUGIN_DIR ),
				'mu-plugin' => self::variants( WPMU_PLUGIN_DIR ),
				'theme'     => self::variants( get_theme_root() ),
			)
		);
	}

	/**
	 * The given folders with a trailing slash, as written and with symlinks resolved.
	 *
	 * @param string ...$paths Folders.
	 *
	 * @return string[]
	 */
	private static function variants( string ...$paths ): array {
		$all = array();

		foreach ( $paths as $path ) {
			$all[] = rtrim( $path, '/\\' ) . '/';
			$real  = realpath( $path );

			if ( false !== $real ) {
				$all[] = rtrim( $real, '/\\' ) . '/';
			}
		}

		return array_values( array_unique( $all ) );
	}

	/**
	 * Paths of the WordPress folder.
	 *
	 * @return string[]
	 */
	public function roots(): array {
		return $this->roots;
	}

	/**
	 * Whether a text mentions a path inside this site.
	 *
	 * @param string $text Text.
	 *
	 * @return bool
	 */
	public function mentions_site( string $text ): bool {
		foreach ( $this->roots as $root ) {
			if ( str_contains( $text, $root ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * What an error belongs to: the plugin or theme of its file, else the
	 * first one in the stack trace, else WordPress.
	 *
	 * @param string   $file   File the error was raised in.
	 * @param string[] $frames Files of the stack trace, innermost first.
	 *
	 * @return array{0: string, 1: string} Type (plugin, mu-plugin, theme, core or other) and folder name.
	 */
	public function resolve( string $file, array $frames = array() ): array {
		foreach ( array_merge( array( $file ), $frames ) as $path ) {
			foreach ( $this->directories as $type => $directories ) {
				foreach ( $directories as $directory ) {
					if ( str_starts_with( $path, $directory ) ) {
						return array( $type, (string) strtok( substr( $path, strlen( $directory ) ), '/\\' ) );
					}
				}
			}
		}

		foreach ( $this->roots as $root ) {
			if ( str_starts_with( $file, $root . 'wp-includes/' ) || str_starts_with( $file, $root . 'wp-admin/' ) ) {
				return array( 'core', '' );
			}
		}

		return array( 'other', '' );
	}

	/**
	 * Readable name of a source.
	 *
	 * @param string $type Source type.
	 * @param string $slug Folder or log name.
	 *
	 * @return string Empty when unknown.
	 */
	public function label( string $type, string $slug ): string {
		if ( 'core' === $type ) {
			return 'WordPress';
		}

		if ( 'theme' === $type ) {
			$theme = wp_get_theme( $slug );

			return $theme->exists() ? wp_strip_all_tags( (string) $theme->get( 'Name' ) ) : $slug;
		}

		if ( 'plugin' === $type ) {
			return $this->plugin_names()[ $slug ] ?? $slug;
		}

		return $slug;
	}

	/**
	 * Whether a plugin folder is installed.
	 *
	 * @param string $slug Folder name.
	 *
	 * @return bool
	 */
	public function is_plugin( string $slug ): bool {
		return isset( $this->plugin_names()[ $slug ] );
	}

	/**
	 * Plugin names by folder (or file, for single-file plugins).
	 *
	 * @return array<string, string>
	 */
	private function plugin_names(): array {
		if ( null === $this->plugin_names ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$this->plugin_names = array();

			foreach ( get_plugins() as $file => $data ) {
				$this->plugin_names[ (string) strtok( $file, '/' ) ] = wp_strip_all_tags( (string) ( $data['Name'] ?? $file ) );
			}
		}

		return $this->plugin_names;
	}
}
