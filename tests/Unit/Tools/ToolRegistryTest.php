<?php

declare(strict_types=1);

namespace AIWordPressAssistant\Tests\Unit\Tools;

use AIWordPressAssistant\Tests\Unit\Fakes\FakeTool;
use AIWordPressAssistant\Tests\Unit\TestCase;
use AIWordPressAssistant\Tools\ToolException;
use AIWordPressAssistant\Tools\ToolRegistry;

final class ToolRegistryTest extends TestCase {

	public function test_definitions_only_include_permitted_tools(): void {
		$this->grant( 'edit_posts' );

		$registry = new ToolRegistry();
		$registry->register( new FakeTool( 'posts', 'edit_posts' ) );
		$registry->register( new FakeTool( 'users', 'list_users' ) );

		$this->assertSame( array( 'posts' ), array_column( $registry->get_definitions(), 'name' ) );
	}

	public function test_empty_properties_encode_as_object(): void {
		$this->grant( 'manage_options' );

		$registry = new ToolRegistry();
		$registry->register(
			new FakeTool(
				'a',
				'manage_options',
				array(
					'properties' => array(),
					'required'   => array(),
				)
			)
		);

		$json = wp_json_encode( $registry->get_definitions()[0]['parameters'] );

		$this->assertSame( '{"properties":{},"type":"object"}', $json );
	}

	public function test_execute_checks_capability(): void {
		$registry = new ToolRegistry();
		$tool     = new FakeTool( 'users', 'list_users' );
		$registry->register( $tool );

		try {
			$registry->execute( 'users' );
			$this->fail( 'Expected ToolException.' );
		} catch ( ToolException $e ) {
			$this->assertSame( array(), $tool->calls, 'Tool must not run.' );
		}

		$this->grant( 'list_users' );
		$this->assertTrue( $registry->execute( 'users', array( 'x' => 1 ) )['ok'] );
	}

	public function test_unknown_tool_throws(): void {
		$this->expectException( ToolException::class );
		( new ToolRegistry() )->execute( 'missing' );
	}

	public function test_register_and_unregister(): void {
		$registry = new ToolRegistry();
		$registry->register( new FakeTool( 'a' ) );

		$this->assertTrue( $registry->has( 'a' ) );
		$registry->unregister( 'a' );
		$this->assertFalse( $registry->has( 'a' ) );
	}
}
