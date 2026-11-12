<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests\Rule\AddForwardedSensitiveParameterRector;

use Bluenostrum\Rector\Rule\AddForwardedSensitiveParameterRector;
use Bluenostrum\Rector\Rule\SensitiveParameterMarker;
use Bluenostrum\Rector\Rule\UnmarkedParameters;
use Bluenostrum\Rector\Tests\Rule\CodeSamples;
use Bluenostrum\Rector\Tests\TemporaryProject;
use Override;
use PhpParser\Node\Scalar\String_;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Rector\Testing\PHPUnit\AbstractRectorTestCase;

use function assert;
use function basename;
use function glob;

#[CoversClass(AddForwardedSensitiveParameterRector::class)]
#[CoversClass(UnmarkedParameters::class)]
#[CoversClass(SensitiveParameterMarker::class)]
final class AddForwardedSensitiveParameterRectorTest extends AbstractRectorTestCase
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

    #[TestDox('A node of another type is left alone')]
    public function testLeavesAnotherNodeAlone(): void
    {
        $rule = $this->make(AddForwardedSensitiveParameterRector::class);

        Assert::assertNull($rule->refactor(new String_('password')));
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

        $rule = $this->make(AddForwardedSensitiveParameterRector::class);

        foreach (CodeSamples::fixtures($rule, $project) as $fixture) {
            $this->doTestFile($fixture);
        }
    }
}
