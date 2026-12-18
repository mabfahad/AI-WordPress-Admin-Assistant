<?php

declare(strict_types=1);

namespace AIAdminAssistant\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class SmokeTest extends TestCase {

	public function test_plugin_classes_autoload(): void {
		$this->assertTrue( class_exists( \AIAdminAssistant\Plugin::class ) );
		$this->assertTrue( interface_exists( \AIAdminAssistant\AI\AIProviderInterface::class ) );
	}
}
