<?php
/**
 * Users tool.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only user counts and lists.
 *
 * E-mail addresses are deliberately left out: they are personal data the
 * model does not need, and the conversation is sent to a third party.
 */
class GetUsersTool implements ToolInterface {

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'get_users';
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'Get the number of users per role and a list of users (display name, username, roles, registration date, post count). Can filter by role and search by name. E-mail addresses are never returned.';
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
				'role'   => array(
					'type'        => 'string',
					'description' => 'Optional role slug to filter by, e.g. "administrator", "editor", "customer".',
				),
				'search' => array(
					'type'        => 'string',
					'description' => 'Optional text to match against username or display name.',
				),
				'limit'  => array(
					'type'        => 'integer',
					'description' => 'How many users to list, 0-50, newest first. Use 0 for counts only. Defaults to 10.',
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
		return 'list_users';
	}

	/**
	 * Run the tool.
	 *
	 * @param array $arguments Arguments.
	 *
	 * @return array
	 */
	public function execute( array $arguments = array() ): array {
		$counts = count_users();
		$limit  = Arguments::int( $arguments, 'limit', 10, 0, 50 );
		$role   = sanitize_key( Arguments::text( $arguments, 'role', 60 ) );
		$search = Arguments::text( $arguments, 'search', 60 );

		$result = array(
			'total'           => (int) $counts['total_users'],
			'roles'           => array_filter( array_map( 'intval', $counts['avail_roles'] ) ),
			'available_roles' => array_keys( wp_roles()->get_names() ),
		);

		if ( 0 === $limit ) {
			return $result;
		}

		$query_args = array(
			'number'  => $limit,
			'orderby' => 'registered',
			'order'   => 'DESC',
			'fields'  => 'all',
		);

		if ( '' !== $role ) {
			$query_args['role'] = $role;
		}

		if ( '' !== $search ) {
			$query_args['search']         = '*' . $search . '*';
			$query_args['search_columns'] = array( 'user_login', 'user_nicename', 'display_name' );
		}

		$users = array();

		foreach ( get_users( $query_args ) as $user ) {
			$users[] = array(
				'id'           => $user->ID,
				'display_name' => $user->display_name,
				'username'     => $user->user_login,
				'roles'        => array_values( $user->roles ),
				'registered'   => mysql2date( 'c', $user->user_registered, false ),
				'post_count'   => (int) count_user_posts( $user->ID ),
			);
		}

		$result['users'] = $users;

		return $result;
	}
}
