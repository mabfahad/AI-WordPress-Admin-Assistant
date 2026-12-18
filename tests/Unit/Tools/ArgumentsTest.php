<?php

declare(strict_types=1);

namespace AIWordPressAssistant\Tests\Unit\Tools;

use AIWordPressAssistant\Tests\Unit\TestCase;
use AIWordPressAssistant\Tools\Arguments;

final class ArgumentsTest extends TestCase {

	public function test_int_is_clamped_and_defaulted(): void {
		$this->assertSame( 50, Arguments::int( array( 'limit' => 9999 ), 'limit', 10, 0, 50 ) );
		$this->assertSame( 0, Arguments::int( array( 'limit' => -5 ), 'limit', 10, 0, 50 ) );
		$this->assertSame( 10, Arguments::int( array( 'limit' => 'abc' ), 'limit', 10, 0, 50 ) );
		$this->assertSame( 10, Arguments::int( array(), 'limit', 10, 0, 50 ) );
		$this->assertSame( 7, Arguments::int( array( 'limit' => '7' ), 'limit', 10, 0, 50 ) );
	}

	public function test_choice_rejects_values_outside_allow_list(): void {
		$this->assertSame( 'draft', Arguments::choice( array( 's' => 'draft' ), 's', array( 'draft', 'publish' ), 'any' ) );
		$this->assertSame( 'any', Arguments::choice( array( 's' => "draft' OR 1=1" ), 's', array( 'draft' ), 'any' ) );
		$this->assertSame( 'any', Arguments::choice( array( 's' => array( 'draft' ) ), 's', array( 'draft' ), 'any' ) );
	}

	public function test_text_is_sanitized_and_truncated(): void {
		$this->assertSame( 'hello', Arguments::text( array( 'q' => '<b>hello</b>' ), 'q' ) );
		$this->assertSame( 'abc', Arguments::text( array( 'q' => 'abcdef' ), 'q', 3 ) );
		$this->assertSame( '', Arguments::text( array( 'q' => array( 1 ) ), 'q' ) );
	}
}
