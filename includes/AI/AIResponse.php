<?php
/**
 * Provider-independent AI response.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\AI;

defined( 'ABSPATH' ) || exit;

/**
 * A single response from an AI provider.
 *
 * Besides the text and any requested tool calls, a response carries the
 * provider's own continuation state: whatever that provider needs to send
 * tool results back in the same conversation.
 */
class AIResponse {

	/**
	 * Constructor.
	 *
	 * @param string       $content        Text produced by the model.
	 * @param string       $provider       Provider identifier.
	 * @param string|null  $model          Model identifier.
	 * @param array        $raw_response   Decoded provider response.
	 * @param AIToolCall[] $tool_calls     Tool calls the model requested.
	 * @param string|null  $interaction_id Provider-side conversation ID, if any.
	 * @param array        $state          Provider continuation state.
	 */
	public function __construct(
		private readonly string $content,
		private readonly string $provider,
		private readonly ?string $model = null,
		private readonly array $raw_response = array(),
		private readonly array $tool_calls = array(),
		private readonly ?string $interaction_id = null,
		private readonly array $state = array()
	) {
	}

	/**
	 * Get response text.
	 *
	 * @return string
	 */
	public function get_content(): string {
		return $this->content;
	}

	/**
	 * Get provider identifier.
	 *
	 * @return string
	 */
	public function get_provider(): string {
		return $this->provider;
	}

	/**
	 * Get model identifier.
	 *
	 * @return string|null
	 */
	public function get_model(): ?string {
		return $this->model;
	}

	/**
	 * Get the decoded provider response.
	 *
	 * @return array
	 */
	public function get_raw_response(): array {
		return $this->raw_response;
	}

	/**
	 * Get requested tool calls.
	 *
	 * @return AIToolCall[]
	 */
	public function get_tool_calls(): array {
		return $this->tool_calls;
	}

	/**
	 * Whether the model requested tool execution.
	 *
	 * @return bool
	 */
	public function has_tool_calls(): bool {
		return ! empty( $this->tool_calls );
	}

	/**
	 * Get the provider-side interaction ID (used by Gemini).
	 *
	 * @return string|null
	 */
	public function get_interaction_id(): ?string {
		return $this->interaction_id;
	}

	/**
	 * Get the provider continuation state.
	 *
	 * @return array
	 */
	public function get_state(): array {
		return $this->state;
	}
}
