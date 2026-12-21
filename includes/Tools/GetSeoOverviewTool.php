<?php
/**
 * SEO overview tool.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Reports search visibility and, for Yoast SEO or Rank Math, which published
 * content lacks a meta description or focus keyword, or is set to noindex.
 */
class GetSeoOverviewTool implements ToolInterface {

	/**
	 * Meta keys per SEO plugin.
	 */
	private const PLUGINS = array(
		'yoast'     => array(
			'name'        => 'Yoast SEO',
			'description' => '_yoast_wpseo_metadesc',
			'keyword'     => '_yoast_wpseo_focuskw',
		),
		'rank_math' => array(
			'name'        => 'Rank Math',
			'description' => 'rank_math_description',
			'keyword'     => 'rank_math_focus_keyword',
		),
	);

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'get_seo_overview';
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'SEO overview: whether search engines are discouraged, which SEO plugin is active (Yoast SEO or Rank Math), and how many published items lack a meta description or focus keyword or are set to noindex, with a list of items missing a meta description and their edit links.';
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
				'post_type' => array(
					'type'        => 'string',
					'description' => 'Content type to check, e.g. "post", "page" or "product". Defaults to "post".',
				),
				'limit'     => array(
					'type'        => 'integer',
					'description' => 'How many items missing a meta description to list, 0-50, newest first. Defaults to 10.',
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
		return 'edit_others_posts';
	}

	/**
	 * Run the tool.
	 *
	 * @param array $arguments Arguments.
	 *
	 * @return array
	 *
	 * @throws ToolException For an unknown or private content type.
	 */
	public function execute( array $arguments = array() ): array {
		$post_type = sanitize_key( Arguments::text( $arguments, 'post_type', 40 ) );
		$post_type = '' !== $post_type ? $post_type : 'post';
		$limit     = Arguments::int( $arguments, 'limit', 10, 0, 50 );
		$object    = get_post_type_object( $post_type );

		if ( null === $object || ! $object->public ) {
			throw new ToolException( esc_html( sprintf( 'Unknown or non-public content type: %s', $post_type ) ) );
		}

		$result = array(
			'search_engines_discouraged' => '0' === (string) get_option( 'blog_public' ),
			'post_type'                  => $post_type,
			'published'                  => (int) ( wp_count_posts( $post_type )->publish ?? 0 ),
			'seo_plugins'                => array(),
		);

		foreach ( $this->active_plugins() as $id ) {
			$keys    = self::PLUGINS[ $id ];
			$summary = array(
				'name'                     => $keys['name'],
				'missing_meta_description' => $this->count_missing( $post_type, $keys['description'] ),
				'missing_focus_keyword'    => $this->count_missing( $post_type, $keys['keyword'] ),
				'noindex'                  => $this->count_noindex( $post_type, $id ),
			);

			if ( $limit > 0 ) {
				$summary['items_missing_meta_description'] = $this->list_missing( $post_type, $keys['description'], $limit );
			}

			$result['seo_plugins'][] = $summary;
		}

		if ( empty( $result['seo_plugins'] ) ) {
			$result['note'] = 'No supported SEO plugin (Yoast SEO, Rank Math) is active, so meta descriptions cannot be checked.';
		}

		return $result;
	}

	/**
	 * Supported SEO plugins that are active.
	 *
	 * @return string[]
	 */
	private function active_plugins(): array {
		$active = array();

		if ( defined( 'WPSEO_VERSION' ) ) {
			$active[] = 'yoast';
		}

		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$active[] = 'rank_math';
		}

		return $active;
	}

	/**
	 * Query args for published items whose meta key is missing or empty.
	 *
	 * @param string $post_type Post type.
	 * @param string $meta_key  Meta key.
	 *
	 * @return array
	 */
	private function missing_query( string $post_type, string $meta_key ): array {
		return array(
			'post_type'              => $post_type,
			'post_status'            => 'publish',
			'no_found_rows'          => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Read-only report run on request.
			'meta_query'             => array(
				'relation' => 'OR',
				array(
					'key'     => $meta_key,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'   => $meta_key,
					'value' => '',
				),
			),
		);
	}

	/**
	 * Count published items without a value for a meta key.
	 *
	 * @param string $post_type Post type.
	 * @param string $meta_key  Meta key.
	 *
	 * @return int
	 */
	private function count_missing( string $post_type, string $meta_key ): int {
		$query = new \WP_Query(
			array(
				'posts_per_page' => 1,
				'fields'         => 'ids',
			) + $this->missing_query( $post_type, $meta_key )
		);

		return (int) $query->found_posts;
	}

	/**
	 * Newest published items without a value for a meta key.
	 *
	 * @param string $post_type Post type.
	 * @param string $meta_key  Meta key.
	 * @param int    $limit     Most items.
	 *
	 * @return array
	 */
	private function list_missing( string $post_type, string $meta_key, int $limit ): array {
		$query = new \WP_Query(
			array(
				'posts_per_page' => $limit,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			) + $this->missing_query( $post_type, $meta_key )
		);
		$items = array();

		foreach ( $query->posts as $id ) {
			$items[] = array(
				'id'        => (int) $id,
				'title'     => html_entity_decode( get_the_title( (int) $id ), ENT_QUOTES, 'UTF-8' ),
				'edit_link' => (string) get_edit_post_link( (int) $id, 'raw' ),
			);
		}

		return $items;
	}

	/**
	 * Count published items set to noindex.
	 *
	 * @param string $post_type Post type.
	 * @param string $plugin    Plugin ID.
	 *
	 * @return int
	 */
	private function count_noindex( string $post_type, string $plugin ): int {
		$meta = 'yoast' === $plugin
			? array(
				'key'   => '_yoast_wpseo_meta-robots-noindex',
				'value' => '1',
			)
			: array(
				'key'     => 'rank_math_robots',
				'value'   => 'noindex',
				'compare' => 'LIKE',
			);

		$query = new \WP_Query(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Read-only report run on request.
				'meta_query'             => array( $meta ),
			)
		);

		return (int) $query->found_posts;
	}
}
