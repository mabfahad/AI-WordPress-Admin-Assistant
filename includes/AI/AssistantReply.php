<?php
/**
 * Final assistant reply.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\AI;

defined( 'ABSPATH' ) || exit;

/**
 * The answer to one user message, with the tools used to produce it.
 */
class AssistantReply {

	/**
	 * Constructor.
	 *
	 * @param string      $content    Answer text (Markdown).
	 * @param string      $provider   Provider identifier.
	 * @param string|null $model      Model identifier.
	 * @param string[]    $tools_used Names of tools that ran.
	 * @param array       $tool_calls Each call in order: array( name, arguments, error ).
	 */
	public function __construct(
		public readonly string $content,
		public readonly string $provider,
		public readonly ?string $model,
		public readonly array $tools_used = array(),
		public readonly array $tool_calls = array()
	) {
	}

	/**
	 * Data for the REST response.
	 *
	 * @return array
	 */
	public function to_array(): array {
		return array(
			'message'    => $this->content,
			'provider'   => $this->provider,
			'model'      => $this->model,
			'tools_used' => $this->tools_used,
			'tool_calls' => $this->tool_calls,
		);
	}
}
