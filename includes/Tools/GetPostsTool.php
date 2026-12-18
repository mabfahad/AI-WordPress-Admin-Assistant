<?php
/**
 * Posts tool.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only counts and lists of posts, pages and other public post types.
 */
class GetPostsTool implements ToolInterface {

	private const STATUSES = array( 'any', 'publish', 'draft', 'pending', 'future', 'private', 'trash' );

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'get_posts';
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'Get counts by status and a list of posts, pages or other public content types. Supports filtering by status, searching by keyword, and choosing how many to return (newest first, or by last modified).';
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
					'description' => 'Content type, e.g. "post", "page" or a custom post type. Defaults to "post".',
				),
				'status'    => array(
					'type'        => 'string',
					'description' => 'Status to list. Defaults to "any" (everything except trash).',
					'enum'        => self::STATUSES,
				),
				'search'    => array(
					'type'        => 'string',
					'description' => 'Optional keyword to search titles and content.',
				),
				'orderby'   => array(
					'type'        => 'string',
					'description' => 'Sort order, newest first. Defaults to "date".',
					'enum'        => array( 'date', 'modified' ),
				),
				'limit'     => array(
					'type'        => 'integer',
					'description' => 'How many items to list, 0-50. Use 0 for counts only. Defaults to 10.',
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
		return 'edit_posts';
	}

	/**
	 * Run the tool.
	 *
	 * @param array $arguments Arguments.
	 *
	 * @return array
	 *
	 * @throws ToolException When the post type is unknown or not allowed.
	 */
	public function execute( array $arguments = array() ): array {
		$post_type = sanitize_key( Arguments::text( $arguments, 'post_type', 40 ) );
		$post_type = '' !== $post_type ? $post_type : 'post';
		$object    = get_post_type_object( $post_type );

		if ( null === $object || ! $object->show_ui ) {
			throw new ToolException(
				esc_html(
					sprintf(
						'Unknown post type "%s". Available: %s.',
						$post_type,
						implode( ', ', get_post_types( array( 'show_ui' => true ) ) )
					)
				)
			);
		}

		if ( ! current_user_can( $object->cap->edit_posts ) ) {
			throw new ToolException( esc_html( sprintf( 'The current user cannot view %s.', $post_type ) ) );
		}

		$status = Arguments::choice( $arguments, 'status', self::STATUSES, 'any' );
		$limit  = Arguments::int( $arguments, 'limit', 10, 0, 50 );
		$search = Arguments::text( $arguments, 'search', 100 );

		$counts = array();

		foreach ( (array) wp_count_posts( $post_type, 'readable' ) as $count_status => $count ) {
			if ( (int) $count > 0 ) {
				$counts[ $count_status ] = (int) $count;
			}
		}

		$result = array(
			'post_type' => $post_type,
			'counts'    => $counts,
		);

		if ( 0 === $limit ) {
			return $result;
		}

		$query = new \WP_Query(
			array(
				'post_type'           => $post_type,
				'post_status'         => $status,
				's'                   => $search,
				'orderby'             => Arguments::choice( $arguments, 'orderby', array( 'date', 'modified' ), 'date' ),
				'order'               => 'DESC',
				'posts_per_page'      => $limit,
				'ignore_sticky_posts' => true,
				'no_found_rows'       => false,
				'perm'                => 'readable',
			)
		);

		$items = array();

		foreach ( $query->posts as $post ) {
			if ( ! current_user_can( 'read_post', $post->ID ) ) {
				continue;
			}

			$items[] = array(
				'id'        => $post->ID,
				'title'     => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				'status'    => $post->post_status,
				'author'    => get_the_author_meta( 'display_name', (int) $post->post_author ),
				'date'      => get_post_time( 'c', false, $post ),
				'modified'  => get_post_modified_time( 'c', false, $post ),
				'url'       => 'publish' === $post->post_status ? get_permalink( $post ) : null,
				'edit_link' => get_edit_post_link( $post->ID, 'raw' ),
			);
		}

		$result['matching'] = (int) $query->found_posts;
		$result['items']    = $items;

		return $result;
	}
}
