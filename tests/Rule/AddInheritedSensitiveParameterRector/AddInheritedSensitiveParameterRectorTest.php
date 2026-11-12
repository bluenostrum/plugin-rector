<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests\Rule\AddInheritedSensitiveParameterRector;

use Bluenostrum\Rector\Rule\AddInheritedSensitiveParameterRector;
use Bluenostrum\Rector\Rule\SensitiveParameterMarker;
use Bluenostrum\Rector\Tests\Rule\CodeSamples;
use Bluenostrum\Rector\Tests\TemporaryProject;
use Override;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Reflection\ReflectionProvider;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\NodeTypeResolver\PHPStan\Scope\ScopeFactory;
use Rector\Testing\PHPUnit\AbstractRectorTestCase;

use function assert;
use function basename;
use function glob;

#[CoversClass(AddInheritedSensitiveParameterRector::class)]
#[CoversClass(SensitiveParameterMarker::class)]
final class AddInheritedSensitiveParameterRectorTest extends AbstractRectorTestCase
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

    #[TestDox('A method without a scope, as another rule may create it, is left alone')]
    public function testLeavesAMethodWithoutScopeAlone(): void
    {
        $rule = $this->make(AddInheritedSensitiveParameterRector::class);

        Assert::assertNull($rule->refactor(new ClassMethod('login')));
    }

    #[TestDox('A node of another type is left alone, inside a class too')]
    public function testLeavesAnotherNodeAlone(): void
    {
        $scope = $this->make(ScopeFactory::class)->createFromFile(__FILE__)->enterClass(
            $this->make(ReflectionProvider::class)->getClass(self::class),
        );

        $rule = $this->make(AddInheritedSensitiveParameterRector::class);

        Assert::assertNull($rule->refactor(new String_('password', [AttributeKey::SCOPE => $scope])));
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

        $rule = $this->make(AddInheritedSensitiveParameterRector::class);

        foreach (CodeSamples::fixtures($rule, $project) as $fixture) {
            $this->doTestFile($fixture);
        }
    }
}
