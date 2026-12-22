<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Unit\Settings;

use AIAdminAssistant\AI\AIProviderFactory;
use AIAdminAssistant\AI\AnthropicProvider;
use AIAdminAssistant\AI\GeminiProvider;
use AIAdminAssistant\AI\LocalProvider;
use AIAdminAssistant\AI\OpenAIProvider;
use AIAdminAssistant\Settings\Settings;
use AIAdminAssistant\Settings\SettingsPage;
use AIAdminAssistant\Tests\Unit\TestCase;

final class SettingsTest extends TestCase {

	private function store( array $values ): void {
		$GLOBALS['ai_admin_assistant_test']['options'][ Settings::OPTION_NAME ] = $values;
	}

	public function test_defaults(): void {
		$settings = new Settings();

		$this->assertSame( 'openrouter', $settings->get_provider() );
		$this->assertSame( OpenAIProvider::DEFAULT_MODEL, $settings->get_model( 'openai' ) );
		$this->assertNull( $settings->get_temperature() );
		$this->assertFalse( $settings->is_configured() );
	}

	public function test_invalid_stored_provider_falls_back(): void {
		$this->store( array( 'provider' => 'evil' ) );
		$this->assertSame( 'openrouter', ( new Settings() )->get_provider() );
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
		if ( ! defined( 'AI_ADMIN_ASSISTANT_GEMINI_API_KEY' ) ) {
			define( 'AI_ADMIN_ASSISTANT_GEMINI_API_KEY', 'from-config' );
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

		// Form submissions: the key field is "{id}_api_key_new".
		$output = $page->sanitize(
			array(
				'provider'           => 'openai',
				'openai_api_key_new' => '',
			)
		);
		$this->assertSame( 'sk-saved', $output['openai_api_key'] );

		$output = $page->sanitize( array( 'openai_api_key_new' => '  sk-new  ' ) );
		$this->assertSame( 'sk-new', $output['openai_api_key'] );

		$output = $page->sanitize(
			array(
				'openai_api_key_new'   => '',
				'clear_openai_api_key' => '1',
			)
		);
		$this->assertSame( '', $output['openai_api_key'] );
	}

	public function test_sanitize_stores_programmatic_values_as_given(): void {
		$this->store( array( 'openai_api_key' => 'sk-saved' ) );
		$page = new SettingsPage( new Settings() );

		$output = $page->sanitize( array( 'openai_api_key' => '' ) );
		$this->assertSame( '', $output['openai_api_key'], 'An explicit empty key clears it.' );

		$output = $page->sanitize( array( 'openai_api_key' => 'sk-code' ) );
		$this->assertSame( $output, $page->sanitize( $output ), 'Sanitizing twice changes nothing.' );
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

		$this->assertSame( 'openrouter', $output['provider'] );
		$this->assertSame( 'gpt-6', $output['openai_model'] );
		$this->assertSame( GeminiProvider::DEFAULT_MODEL, $output['gemini_model'] );
		$this->assertSame( '2', $output['temperature'] );

		$this->assertSame( '', $page->sanitize( array( 'temperature' => 'abc' ) )['temperature'] );
		$this->assertSame( '', $page->sanitize( array( 'temperature' => '' ) )['temperature'] );
	}

	public function test_sanitize_keeps_only_assignable_roles(): void {
		$page   = new SettingsPage( new Settings() );
		$output = $page->sanitize( array( 'roles' => array( 'editor', 'administrator', 'made_up', array( 'x' ), 'Shop_Manager' ) ) );

		$this->assertSame( array( 'editor', 'shop_manager' ), $output['roles'] );
		$this->assertSame( array(), $page->sanitize( array() )['roles'], 'No boxes ticked means no extra roles.' );
		$this->assertSame( $output, $page->sanitize( $output ), 'Sanitizing twice changes nothing.' );
	}

	public function test_sanitize_local_server_address(): void {
		$page = new SettingsPage( new Settings() );

		$this->assertSame( 'http://localhost:11434/v1', $page->sanitize( array( 'local_base_url' => ' http://localhost:11434/v1/ ' ) )['local_base_url'] );
		$this->assertSame( '', $page->sanitize( array( 'local_base_url' => 'file:///etc/passwd' ) )['local_base_url'] );

		$this->store( array( 'local_base_url' => 'http://ollama:11434/v1' ) );
		$this->assertSame( 'http://ollama:11434/v1', $page->sanitize( array() )['local_base_url'], 'A form without the field keeps the saved address.' );
	}

	public function test_local_provider_is_ready_with_an_address_and_no_key(): void {
		$settings = new Settings();
		$this->assertFalse( $settings->is_provider_ready( 'local' ) );

		$this->store(
			array(
				'provider'       => 'local',
				'local_base_url' => 'http://localhost:1234/v1',
			)
		);

		$this->assertTrue( $settings->is_provider_ready( 'local' ) );
		$this->assertTrue( $settings->is_configured() );
		$this->assertInstanceOf( LocalProvider::class, ( new AIProviderFactory( $settings ) )->make() );
	}

	public function test_sanitize_accepts_non_array_input(): void {
		$output = ( new SettingsPage( new Settings() ) )->sanitize( null );

		$this->assertSame( 'openrouter', $output['provider'] );
	}
}
