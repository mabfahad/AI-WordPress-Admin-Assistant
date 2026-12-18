<?php

declare(strict_types=1);

namespace AIWordPressAssistant\Tests\Unit\Settings;

use AIWordPressAssistant\AI\AIProviderFactory;
use AIWordPressAssistant\AI\AnthropicProvider;
use AIWordPressAssistant\AI\GeminiProvider;
use AIWordPressAssistant\AI\OpenAIProvider;
use AIWordPressAssistant\Settings\Settings;
use AIWordPressAssistant\Settings\SettingsPage;
use AIWordPressAssistant\Tests\Unit\TestCase;

final class SettingsTest extends TestCase {

	private function store( array $values ): void {
		$GLOBALS['ai_wp_assistant_test']['options'][ Settings::OPTION_NAME ] = $values;
	}

	public function test_defaults(): void {
		$settings = new Settings();

		$this->assertSame( 'openai', $settings->get_provider() );
		$this->assertSame( OpenAIProvider::DEFAULT_MODEL, $settings->get_model( 'openai' ) );
		$this->assertNull( $settings->get_temperature() );
		$this->assertFalse( $settings->is_configured() );
	}

	public function test_invalid_stored_provider_falls_back(): void {
		$this->store( array( 'provider' => 'evil' ) );
		$this->assertSame( 'openai', ( new Settings() )->get_provider() );
	}

	public function test_factory_builds_selected_provider_with_options(): void {
		$this->store(
			array(
				'provider'          => 'anthropic',
				'anthropic_api_key' => 'sk-ant',
				'anthropic_model'   => 'claude-sonnet-5-5',
				'temperature'       => '0.4',
			)
		);

		$factory = new AIProviderFactory( new Settings() );

		$this->assertInstanceOf( AnthropicProvider::class, $factory->make() );
		$this->assertSame(
			array(
				'model'       => 'claude-sonnet-5-5',
				'temperature' => 0.4,
			),
			$factory->options()
		);

		$this->store( array( 'provider' => 'gemini' ) );
		$this->assertInstanceOf( GeminiProvider::class, $factory->make() );
	}

	public function test_constant_key_takes_precedence(): void {
		if ( ! defined( 'AI_WP_ASSISTANT_GEMINI_API_KEY' ) ) {
			define( 'AI_WP_ASSISTANT_GEMINI_API_KEY', 'from-config' );
		}

		$this->store( array( 'gemini_api_key' => 'from-db' ) );
		$settings = new Settings();

		$this->assertSame( 'from-config', $settings->get_api_key( 'gemini' ) );
		$this->assertTrue( $settings->is_api_key_constant( 'gemini' ) );
		$this->assertFalse( $settings->is_api_key_constant( 'openai' ) );
	}

	public function test_sanitize_keeps_saved_key_when_field_is_empty(): void {
		$this->store( array( 'openai_api_key' => 'sk-saved' ) );
		$page = new SettingsPage( new Settings() );

		$output = $page->sanitize(
			array(
				'provider'       => 'openai',
				'openai_api_key' => '',
			)
		);
		$this->assertSame( 'sk-saved', $output['openai_api_key'] );

		$output = $page->sanitize( array( 'openai_api_key' => '  sk-new  ' ) );
		$this->assertSame( 'sk-new', $output['openai_api_key'] );

		$output = $page->sanitize(
			array(
				'openai_api_key'       => '',
				'clear_openai_api_key' => '1',
			)
		);
		$this->assertSame( '', $output['openai_api_key'] );
	}

	public function test_sanitize_validates_values(): void {
		$page   = new SettingsPage( new Settings() );
		$output = $page->sanitize(
			array(
				'provider'     => 'not-a-provider',
				'openai_model' => 'gpt-6<script>',
				'gemini_model' => '',
				'temperature'  => '5',
			)
		);

		$this->assertSame( 'openai', $output['provider'] );
		$this->assertSame( 'gpt-6', $output['openai_model'] );
		$this->assertSame( GeminiProvider::DEFAULT_MODEL, $output['gemini_model'] );
		$this->assertSame( '2', $output['temperature'] );

		$this->assertSame( '', $page->sanitize( array( 'temperature' => 'abc' ) )['temperature'] );
		$this->assertSame( '', $page->sanitize( array( 'temperature' => '' ) )['temperature'] );
	}

	public function test_sanitize_accepts_non_array_input(): void {
		$output = ( new SettingsPage( new Settings() ) )->sanitize( null );

		$this->assertSame( 'openai', $output['provider'] );
	}
}
