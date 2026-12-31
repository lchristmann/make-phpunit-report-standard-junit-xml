<?php

namespace Fixture\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;

final class OutcomesTest extends TestCase
{
    public function testPasses(): void
    {
        $this->assertTrue(true);
    }

    #[DataProvider('numbers')]
    public function testWithDataSets(int $number): void
    {
        $this->assertSame(1, $number);
    }

    public static function numbers(): array
    {
        return ['one "quoted" <tag>' => [1], 'two' => [2]];
    }

    public function testErrors(): void
    {
        throw new \LogicException('expected error');
    }

    #[Depends('testErrors')]
    public function testDependsOnError(): void
    {
        $this->assertTrue(true);
    }

    public function testSkipped(): void
    {
        $this->markTestSkipped('not today');
    }

    public function testIncomplete(): void
    {
        $this->markTestIncomplete('later');
    }

    public function testPrints(): void
    {
        echo 'hello';
        $this->assertTrue(true);
    }
}
