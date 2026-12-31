<?php

namespace Fixture\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SecondSuiteTest extends TestCase
{
    #[DataProvider('numbers')]
    public function testOnlyDataSets(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    public static function numbers(): array
    {
        return [[1], [2], [3]];
    }
}
