<?php
/**
 * Comments tool.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only comment counts and recent comments.
 *
 * Commenter e-mail and IP addresses are left out.
 */
class GetCommentsTool implements ToolInterface {

	private const STATUSES = array( 'all', 'hold', 'approve', 'spam', 'trash' );

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'get_comments';
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'Get comment counts (approved, pending moderation, spam, trash) and a list of recent comments with author name, post title and a short excerpt. Use status "hold" for comments awaiting moderation.';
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
					'description' => 'Which comments to list. Defaults to "all".',
					'enum'        => self::STATUSES,
				),
				'limit'  => array(
					'type'        => 'integer',
					'description' => 'How many comments to list, 0-50, newest first. Use 0 for counts only. Defaults to 10.',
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
		return 'moderate_comments';
	}

	/**
	 * Run the tool.
	 *
	 * @param array $arguments Arguments.
	 *
	 * @return array
	 */
	public function execute( array $arguments = array() ): array {
		$counts = wp_count_comments();
		$status = Arguments::choice( $arguments, 'status', self::STATUSES, 'all' );
		$limit  = Arguments::int( $arguments, 'limit', 10, 0, 50 );

		$result = array(
			'counts' => array(
				'approved' => (int) $counts->approved,
				'pending'  => (int) $counts->moderated,
				'spam'     => (int) $counts->spam,
				'trash'    => (int) $counts->trash,
				'total'    => (int) $counts->total_comments,
			),
		);

		if ( 0 === $limit ) {
			return $result;
		}

		$comments = array();

		foreach ( get_comments(
			array(
				'status'  => $status,
				'number'  => $limit,
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
			)
		) as $comment ) {
			$comments[] = array(
				'id'         => (int) $comment->comment_ID,
				'author'     => $comment->comment_author,
				'post_id'    => (int) $comment->comment_post_ID,
				'post_title' => html_entity_decode( get_the_title( (int) $comment->comment_post_ID ), ENT_QUOTES, 'UTF-8' ),
				'status'     => wp_get_comment_status( $comment ),
				'type'       => $comment->comment_type,
				'date'       => mysql2date( 'c', $comment->comment_date, false ),
				'excerpt'    => wp_trim_words( wp_strip_all_tags( $comment->comment_content ), 30 ),
			);
		}

		$result['status']   = $status;
		$result['comments'] = $comments;

		return $result;
	}
}
