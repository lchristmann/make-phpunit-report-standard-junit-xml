<?php

namespace Fixture\Feature;

use PHPUnit\Framework\TestCase;

final class SkippedClassTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        self::markTestSkipped('whole class skipped');
    }

    public function testNeverRuns(): void
    {
        $this->assertTrue(true);
    }
}
