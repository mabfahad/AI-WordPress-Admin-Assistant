<?php
/**
 * Result of a tool call.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\AI;

defined( 'ABSPATH' ) || exit;

/**
 * The result of running a WordPress tool, ready to send back to the model.
 *
 * Each provider converts this into its own wire format.
 */
class AIToolResult {

	/**
	 * Constructor.
	 *
	 * @param string $call_id  ID of the tool call this answers.
	 * @param string $name     Tool name.
	 * @param array  $result   Tool output, or array( 'error' => message ).
	 * @param bool   $is_error Whether the tool failed or was refused.
	 */
	public function __construct(
		private readonly string $call_id,
		private readonly string $name,
		private readonly array $result,
		private readonly bool $is_error = false
	) {
	}

	/**
	 * Get the tool call ID.
	 *
	 * @return string
	 */
	public function get_call_id(): string {
		return $this->call_id;
	}

	/**
	 * Get the tool name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return $this->name;
	}

	/**
	 * Get the tool output.
	 *
	 * @return array
	 */
	public function get_result(): array {
		return $this->result;
	}

	/**
	 * Whether the tool failed or was refused.
	 *
	 * @return bool
	 */
	public function is_error(): bool {
		return $this->is_error;
	}

	/**
	 * Get the output encoded as JSON, for providers that take a string.
	 *
	 * @return string
	 */
	public function to_json(): string {
		$json = wp_json_encode( $this->result );

		return false === $json ? '{}' : $json;
	}
}
