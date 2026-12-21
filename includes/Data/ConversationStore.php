<?php
/**
 * Saved conversations.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Stores each user's conversations. Every method is scoped to a user ID, so
 * a user can only ever read or change their own conversations.
 *
 * Messages are kept as one JSON list per conversation:
 * array( array( role => user|assistant, content => string, tools => array ) ).
 */
class ConversationStore {

	/**
	 * Most messages kept per conversation; older ones are dropped.
	 */
	public const MAX_MESSAGES = 200;

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'deleted_user', array( $this, 'delete_for_user' ) );
	}

	/**
	 * A user's conversations, most recently updated first, without messages.
	 *
	 * @param int $user_id User ID.
	 * @param int $limit   Most conversations.
	 * @param int $offset  Rows to skip.
	 *
	 * @return array<int, array{id: int, title: string, updated_at: string}>
	 */
	public function list_for_user( int $user_id, int $limit = 50, int $offset = 0 ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, title, created_at, updated_at FROM %i WHERE user_id = %d ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d',
				Schema::conversations_table(),
				$user_id,
				$limit,
				$offset
			),
			ARRAY_A
		);

		return array_map(
			static fn( $row ) => array(
				'id'         => (int) $row['id'],
				'title'      => (string) $row['title'],
				'created_at' => (string) $row['created_at'],
				'updated_at' => (string) $row['updated_at'],
			),
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * One conversation with its messages.
	 *
	 * @param int $id      Conversation ID.
	 * @param int $user_id Owner.
	 *
	 * @return array{id: int, title: string, messages: array, updated_at: string}|null Null when missing or not owned.
	 */
	public function get( int $id, int $user_id ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND user_id = %d', Schema::conversations_table(), $id, $user_id ),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		$messages = json_decode( (string) $row['messages'], true );

		return array(
			'id'         => (int) $row['id'],
			'title'      => (string) $row['title'],
			'messages'   => is_array( $messages ) ? $messages : array(),
			'updated_at' => (string) $row['updated_at'],
		);
	}

	/**
	 * Append messages, creating the conversation when $id is 0.
	 *
	 * @param int   $id       Conversation ID, or 0 for a new one.
	 * @param int   $user_id  Owner.
	 * @param array $messages Messages to append.
	 *
	 * @return int Conversation ID, or 0 when $id is not the user's.
	 */
	public function append( int $id, int $user_id, array $messages ): int {
		global $wpdb;

		$now = current_time( 'mysql', true );

		if ( 0 === $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
			$wpdb->insert(
				Schema::conversations_table(),
				array(
					'user_id'    => $user_id,
					'title'      => self::title_from( $messages ),
					'messages'   => (string) wp_json_encode( array_slice( $messages, -self::MAX_MESSAGES ) ),
					'created_at' => $now,
					'updated_at' => $now,
				),
				array( '%d', '%s', '%s', '%s', '%s' )
			);

			return (int) $wpdb->insert_id;
		}

		$conversation = $this->get( $id, $user_id );

		if ( null === $conversation ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$wpdb->update(
			Schema::conversations_table(),
			array(
				'messages'   => (string) wp_json_encode( array_slice( array_merge( $conversation['messages'], $messages ), -self::MAX_MESSAGES ) ),
				'updated_at' => $now,
			),
			array(
				'id'      => $id,
				'user_id' => $user_id,
			),
			array( '%s', '%s' ),
			array( '%d', '%d' )
		);

		return $id;
	}

	/**
	 * Delete one conversation.
	 *
	 * @param int $id      Conversation ID.
	 * @param int $user_id Owner.
	 *
	 * @return bool Whether a conversation was deleted.
	 */
	public function delete( int $id, int $user_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		return (bool) $wpdb->delete(
			Schema::conversations_table(),
			array(
				'id'      => $id,
				'user_id' => $user_id,
			),
			array( '%d', '%d' )
		);
	}

	/**
	 * Delete all of a user's conversations.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return int Conversations deleted.
	 */
	public function delete_for_user( int $user_id ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		return (int) $wpdb->delete( Schema::conversations_table(), array( 'user_id' => $user_id ), array( '%d' ) );
	}

	/**
	 * Title from the first user message.
	 *
	 * @param array $messages Messages.
	 *
	 * @return string
	 */
	public static function title_from( array $messages ): string {
		foreach ( $messages as $message ) {
			if ( 'user' === ( $message['role'] ?? '' ) && is_string( $message['content'] ?? null ) ) {
				$title = trim( (string) preg_replace( '/\s+/', ' ', $message['content'] ) );

				return mb_strlen( $title ) > 80 ? rtrim( mb_substr( $title, 0, 79 ) ) . '…' : $title;
			}
		}

		return '';
	}
}
