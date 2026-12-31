<?php

namespace Fixture\Feature;

use PHPUnit\Framework\TestCase;

class SecondSuiteTest extends TestCase
{
    /** @dataProvider numbers */
    public function testOnlyDataSets($number)
    {
        $this->assertGreaterThan(0, $number);
    }

    public function numbers()
    {
        return array(array(1), array(2), array(3));
    }
}
