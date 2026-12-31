<?php

namespace Fixture\Unit;

use PHPUnit\Framework\TestCase;

class OutcomesTest extends TestCase
{
    public function testPasses()
    {
        $this->assertTrue(true);
    }

    /** @dataProvider numbers */
    public function testWithDataSets($number)
    {
        $this->assertSame(1, $number);
    }

    public function numbers()
    {
        return array('one' => array(1), 'two' => array(2));
    }

    public function testErrors()
    {
        throw new \LogicException('expected error');
    }

    public function testSkipped()
    {
        $this->markTestSkipped('not today');
    }

    public function testIncomplete()
    {
        $this->markTestIncomplete('later');
    }
}
