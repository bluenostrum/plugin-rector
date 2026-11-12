<?php

namespace Bluenostrum\Rector\Tests\Rule\InheritedAssertCallToAssertRector\Fixture;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\TestCase;

final class SkipsOwnHelpersAndAssertTest extends TestCase
{
    public function testIt(): void
    {
        Assert::assertSame(1, 1);
        $this->assertValidState();
        self::assertValidState();
        $this->expectNotToPerformAssertions();
        $constraint = self::isTrue();
        $callable = $this->assertTrue(...);
        $other = new self('other');
        $other->assertTrue(true); // left to PHPStan
        $this->{'assert' . 'True'}(true);
    }

    private function assertValidState(): void
    {
    }
}

?>
