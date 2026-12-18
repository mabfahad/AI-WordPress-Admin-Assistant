<?php

declare(strict_types=1);

namespace AIWordPressAssistant\Tests\Unit\Fakes;

use AIWordPressAssistant\AI\AIProviderInterface;
use AIWordPressAssistant\AI\AIResponse;

/**
 * Returns queued responses and records what it was sent.
 */
final class FakeProvider implements AIProviderInterface {

	/** @var AIResponse[] */
	public array $queue          = array();
	public array $chat_calls     = array();
	public array $continue_calls = array();

	public function chat( array $messages, array $options = array() ): AIResponse {
		$this->chat_calls[] = compact( 'messages', 'options' );
		return array_shift( $this->queue );
	}

	public function continue_with_tool_results( AIResponse $response, array $tool_results, array $options = array() ): AIResponse {
		$this->continue_calls[] = compact( 'response', 'tool_results', 'options' );
		return array_shift( $this->queue );
	}

	public function get_id(): string {
		return 'fake';
	}

	public function get_name(): string {
		return 'Fake';
	}
}
