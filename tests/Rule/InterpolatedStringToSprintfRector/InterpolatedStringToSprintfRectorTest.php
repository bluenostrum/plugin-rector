<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests\Rule\InterpolatedStringToSprintfRector;

use Bluenostrum\Rector\Rule\InterpolatedStringToSprintfRector;
use Bluenostrum\Rector\Tests\Rule\CodeSamples;
use Bluenostrum\Rector\Tests\TemporaryProject;
use Override;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Rector\Testing\PHPUnit\AbstractRectorTestCase;

use function assert;
use function basename;
use function glob;

#[CoversClass(InterpolatedStringToSprintfRector::class)]
final class InterpolatedStringToSprintfRectorTest extends AbstractRectorTestCase
{
    #[Override]
    public function provideConfigFilePath(): string
    {
        return __DIR__ . '/config/configured_rule.php';
    }

    /** @return iterable<string, array{string}> */
    public static function provideFixtures(): iterable
    {
        $fixtures = glob(__DIR__ . '/Fixture/*.php.inc');

        assert($fixtures !== false);

        foreach ($fixtures as $fixture) {
            yield basename($fixture) => [$fixture];
        }
    }

    /**
     * The fixtures cannot pin this: Rector compares a fixture's output as a format when it is not
     * identical, and there %% matches a single %.
     */
    #[TestDox('A literal % is doubled in the format, so sprintf() prints it back')]
    public function testDoublesALiteralPercentSign(): void
    {
        $funcCall = $this->make(InterpolatedStringToSprintfRector::class)->refactor(new InterpolatedString([
            new InterpolatedStringPart('100% of '),
            new Variable('name'),
        ]));

        Assert::assertInstanceOf(FuncCall::class, $funcCall);

        $format = $funcCall->getArgs()[0]->value ?? null;

        Assert::assertInstanceOf(String_::class, $format);

        Assert::assertSame('100%% of %s', $format->value);
    }

    #[TestDox('A node of another type is left alone')]
    public function testLeavesAnotherNodeAlone(): void
    {
        Assert::assertNull($this->make(InterpolatedStringToSprintfRector::class)->refactor(new String_('Hello')));
    }

    #[DataProvider('provideFixtures')]
    #[TestDox('Rewrites the fixture to its expected output')]
    public function testRefactorsFixture(string $filePath): void
    {
        $this->doTestFile($filePath);
    }

    #[TestDox('Rewrites each code sample of its definition as the sample shows')]
    public function testRewritesItsCodeSamples(): void
    {
        $project = new TemporaryProject();

        $rule = $this->make(InterpolatedStringToSprintfRector::class);

        foreach (CodeSamples::fixtures($rule, $project) as $fixture) {
            $this->doTestFile($fixture);
        }
    }
}
