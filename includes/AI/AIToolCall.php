<?php
/**
 * Tool call requested by a model.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\AI;

defined( 'ABSPATH' ) || exit;

/**
 * A tool call requested by an AI provider.
 */
class AIToolCall {

	/**
	 * Constructor.
	 *
	 * @param string $id        Provider tool call ID.
	 * @param string $name      Tool name.
	 * @param array  $arguments Decoded tool arguments.
	 */
	public function __construct(
		private readonly string $id,
		private readonly string $name,
		private readonly array $arguments
	) {
	}

	/**
	 * Get the tool call ID.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return $this->id;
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
	 * Get the tool arguments.
	 *
	 * @return array
	 */
	public function get_arguments(): array {
		return $this->arguments;
	}
}
