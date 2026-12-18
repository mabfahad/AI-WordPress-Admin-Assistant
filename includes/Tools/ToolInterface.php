<?php
/**
 * Tool contract.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * A WordPress operation the model may call.
 *
 * Tools return structured data, never prose: the model decides how to
 * present it. Tools must not return secrets (passwords, keys, salts) and
 * should avoid personal data the question does not need.
 */
interface ToolInterface {

	/**
	 * Unique tool name (letters, digits and underscores).
	 *
	 * @return string
	 */
	public function get_name(): string;

	/**
	 * Description that tells the model when to use the tool.
	 *
	 * @return string
	 */
	public function get_description(): string;

	/**
	 * JSON schema for the tool arguments.
	 *
	 * @return array
	 */
	public function get_parameters(): array;

	/**
	 * Capability the current user needs to run the tool.
	 *
	 * @return string
	 */
	public function get_capability(): string;

	/**
	 * Run the tool.
	 *
	 * @param array $arguments Arguments supplied by the model. Treat as untrusted.
	 *
	 * @return array
	 */
	public function execute( array $arguments = array() ): array;
}
