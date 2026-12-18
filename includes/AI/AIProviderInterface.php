<?php
/**
 * AI provider contract.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Translates between the plugin's provider-independent objects and one
 * AI provider's HTTP API.
 *
 * Messages are arrays of array( 'role' => system|user|assistant, 'content' => string ).
 *
 * Options understood by every provider:
 * - model       (string) Model identifier.
 * - tools       (array)  Tool definitions from ToolRegistry::get_definitions().
 * - temperature (float)  Optional sampling temperature; providers that do not
 *                        accept one ignore it.
 * - max_tokens  (int)    Optional output token limit.
 */
interface AIProviderInterface {

	/**
	 * Send a conversation to the provider.
	 *
	 * @param array $messages Conversation messages.
	 * @param array $options  Provider options.
	 *
	 * @return AIResponse
	 *
	 * @throws ProviderException When the request fails.
	 */
	public function chat( array $messages, array $options = array() ): AIResponse;

	/**
	 * Continue a conversation after its tool calls were executed.
	 *
	 * @param AIResponse     $response     The response that requested the tools.
	 * @param AIToolResult[] $tool_results Results, one per requested call.
	 * @param array          $options      Provider options.
	 *
	 * @return AIResponse
	 *
	 * @throws ProviderException When the request fails.
	 */
	public function continue_with_tool_results( AIResponse $response, array $tool_results, array $options = array() ): AIResponse;

	/**
	 * Get provider identifier.
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Get provider name.
	 *
	 * @return string
	 */
	public function get_name(): string;
}
