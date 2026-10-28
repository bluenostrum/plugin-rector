<?php

namespace Bluenostrum\Rector\Tests\Rule\InheritedAssertCallToAssertRector\Fixture;

use PHPUnit\Framework\TestCase;

final class RewritesInheritedCallsTest extends TestCase
{
    public function testIt(): void
    {
        $this->assertSame(1, 1);
        self::assertTrue(true);
        static::assertCount(0, []);
        parent::assertNull(null);
        TestCase::assertFalse(false);
    }

    public static function staticHelper(): void
    {
        self::assertIsString('a');
    }
}

?>
-----
<?php

namespace Bluenostrum\Rector\Tests\Rule\InheritedAssertCallToAssertRector\Fixture;

use PHPUnit\Framework\TestCase;

final class RewritesInheritedCallsTest extends TestCase
{
    public function testIt(): void
    {
        \PHPUnit\Framework\Assert::assertSame(1, 1);
        \PHPUnit\Framework\Assert::assertTrue(true);
        \PHPUnit\Framework\Assert::assertCount(0, []);
        \PHPUnit\Framework\Assert::assertNull(null);
        \PHPUnit\Framework\Assert::assertFalse(false);
    }

    public static function staticHelper(): void
    {
        \PHPUnit\Framework\Assert::assertIsString('a');
    }
}

?>
