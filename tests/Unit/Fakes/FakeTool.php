<?php

declare(strict_types=1);

namespace AIWordPressAssistant\Tests\Unit\Fakes;

use AIWordPressAssistant\Tools\ToolInterface;

final class FakeTool implements ToolInterface {

	public array $calls = array();

	public function __construct(
		private string $name = 'fake_tool',
		private string $capability = 'manage_options',
		private array $parameters = array(
			'type'       => 'object',
			'properties' => array(),
		),
		private ?\Throwable $throws = null
	) {
	}

	public function get_name(): string {
		return $this->name;
	}

	public function get_description(): string {
		return 'A fake tool.';
	}

	public function get_parameters(): array {
		return $this->parameters;
	}

	public function get_capability(): string {
		return $this->capability;
	}

	public function execute( array $arguments = array() ): array {
		$this->calls[] = $arguments;

		if ( $this->throws ) {
			throw $this->throws;
		}

		return array(
			'ok'        => true,
			'arguments' => $arguments,
		);
	}
}
