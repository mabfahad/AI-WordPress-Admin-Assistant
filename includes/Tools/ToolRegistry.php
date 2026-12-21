<?php
/**
 * Tool registry.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the tools the model may call and runs them on its behalf.
 *
 * Only registered tools can run, and only for a user who has each tool's
 * capability: the model never gets more access than the person chatting.
 */
class ToolRegistry {

	/**
	 * Registered tools.
	 *
	 * @var array<string, ToolInterface>
	 */
	private array $tools = array();

	/**
	 * Register the built-in tools and let other code add more.
	 *
	 * @return void
	 */
	public function register_defaults(): void {
		$tools = array(
			new GetSiteInfoTool(),
			new GetPostsTool(),
			new GetPluginsTool(),
			new GetThemesTool(),
			new GetUpdatesTool(),
			new GetUsersTool(),
			new GetCommentsTool(),
			new GetSiteHealthTool(),
			new GetErrorLogTool(),
			new GetCronEventsTool(),
			new GetSeoOverviewTool(),
		);

		if ( class_exists( 'WooCommerce' ) ) {
			$tools[] = new WooCommerce\GetStoreStatsTool();
			$tools[] = new WooCommerce\GetOrdersTool();
			$tools[] = new WooCommerce\GetProductsTool();
		}

		foreach ( $tools as $tool ) {
			$this->register( $tool );
		}

		/**
		 * Fires after the built-in tools are registered.
		 *
		 * Use $registry->register() to add tools that implement ToolInterface.
		 *
		 * @param ToolRegistry $registry Tool registry.
		 */
		do_action( 'ai_admin_assistant_register_tools', $this );
	}

	/**
	 * Register a tool, replacing any tool with the same name.
	 *
	 * @param ToolInterface $tool Tool.
	 *
	 * @return void
	 */
	public function register( ToolInterface $tool ): void {
		$this->tools[ $tool->get_name() ] = $tool;
	}

	/**
	 * Remove a tool.
	 *
	 * @param string $name Tool name.
	 *
	 * @return void
	 */
	public function unregister( string $name ): void {
		unset( $this->tools[ $name ] );
	}

	/**
	 * Whether a tool is registered.
	 *
	 * @param string $name Tool name.
	 *
	 * @return bool
	 */
	public function has( string $name ): bool {
		return isset( $this->tools[ $name ] );
	}

	/**
	 * Get a tool.
	 *
	 * @param string $name Tool name.
	 *
	 * @return ToolInterface|null
	 */
	public function get( string $name ): ?ToolInterface {
		return $this->tools[ $name ] ?? null;
	}

	/**
	 * Whether the current user may run a tool.
	 *
	 * @param string $name Tool name.
	 *
	 * @return bool
	 */
	public function current_user_can_use( string $name ): bool {
		$tool = $this->get( $name );

		return null !== $tool && current_user_can( $tool->get_capability() );
	}

	/**
	 * Run a tool for the current user.
	 *
	 * @param string $name      Tool name.
	 * @param array  $arguments Arguments.
	 *
	 * @return array
	 *
	 * @throws ToolException When the tool is unknown or not allowed.
	 */
	public function execute( string $name, array $arguments = array() ): array {
		$tool = $this->get( $name );

		if ( null === $tool ) {
			throw new ToolException(
				esc_html(
					/* translators: %s: tool name. */
					sprintf( __( 'Unknown tool: %s', 'ai-admin-assistant' ), $name )
				)
			);
		}

		if ( ! current_user_can( $tool->get_capability() ) ) {
			throw new ToolException(
				esc_html(
					/* translators: %s: tool name. */
					sprintf( __( 'The current user is not allowed to use the %s tool.', 'ai-admin-assistant' ), $name )
				)
			);
		}

		return $tool->execute( $arguments );
	}

	/**
	 * Tool definitions for the tools the current user may run.
	 *
	 * @return array List of array( type, name, description, parameters ).
	 */
	public function get_definitions(): array {
		$definitions = array();

		foreach ( $this->tools as $name => $tool ) {
			if ( ! $this->current_user_can_use( $name ) ) {
				continue;
			}

			$definitions[] = array(
				'type'        => 'function',
				'name'        => $tool->get_name(),
				'description' => $tool->get_description(),
				'parameters'  => $this->normalize_schema( $tool->get_parameters() ),
			);
		}

		return $definitions;
	}

	/**
	 * Get all registered tools.
	 *
	 * @return array<string, ToolInterface>
	 */
	public function all(): array {
		return $this->tools;
	}

	/**
	 * Make an argument schema safe to JSON-encode.
	 *
	 * An empty PHP array encodes as a JSON list, but providers require
	 * "properties" to be an object.
	 *
	 * @param array $schema Schema.
	 *
	 * @return array
	 */
	private function normalize_schema( array $schema ): array {
		$schema['type'] = 'object';

		if ( empty( $schema['properties'] ) ) {
			$schema['properties'] = new \stdClass();
		}

		if ( isset( $schema['required'] ) && empty( $schema['required'] ) ) {
			unset( $schema['required'] );
		}

		return $schema;
	}
}
