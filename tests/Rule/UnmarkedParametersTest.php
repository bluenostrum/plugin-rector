<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests\Rule;

use Bluenostrum\Rector\Rule\UnmarkedParameters;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Param;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * The rule test runs it too, but loads it only after PHPStan has read the fixture, which restores
 * PHP's own file stream wrapper and so lets Infection's mutant of it go unloaded there.
 */
#[CoversClass(UnmarkedParameters::class)]
final class UnmarkedParametersTest extends TestCase
{
    #[TestDox('Finds a parameter by name until it is removed, counting those left')]
    public function testFindsAParameterUntilItIsRemoved(): void
    {
        $password = new Param(new Variable('password'));

        $pin = new Param(new Variable('pin'));

        $unmarked = new UnmarkedParameters(['password' => $password, 'pin' => $pin]);

        Assert::assertSame(2, $unmarked->count());

        Assert::assertSame($password, $unmarked->find('password'));

        $unmarked->remove('password');

        Assert::assertSame(1, $unmarked->count());

        Assert::assertNull($unmarked->find('password'));

        Assert::assertSame($pin, $unmarked->find('pin'));
    }
}
