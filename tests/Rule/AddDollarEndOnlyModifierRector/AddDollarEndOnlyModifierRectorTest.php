<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests\Rule\AddDollarEndOnlyModifierRector;

use Bluenostrum\Rector\Rule\AddDollarEndOnlyModifierRector;
use Bluenostrum\Rector\Tests\Rule\CodeSamples;
use Bluenostrum\Rector\Tests\TemporaryProject;
use Override;
use PhpParser\Node\Const_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassConst;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Testing\PHPUnit\AbstractRectorTestCase;

use function assert;
use function basename;
use function glob;

#[CoversClass(AddDollarEndOnlyModifierRector::class)]
final class AddDollarEndOnlyModifierRectorTest extends AbstractRectorTestCase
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

    /** @return iterable<string, array{int, string, string}> */
    public static function provideQuotedPatterns(): iterable
    {
        yield 'single-quoted' => [String_::KIND_SINGLE_QUOTED, "'/^a\$/'", "'/^a\$/D'"];
        yield 'double-quoted' => [String_::KIND_DOUBLE_QUOTED, '"/^a$/"', '"/^a$/D"'];
    }

    /**
     * The printer ignores the source text of a pattern, so the fixtures cannot pin it; a rule that
     * runs after, such as RegexDashEscapeRector, rewrites the pattern from it.
     */
    #[DataProvider('provideQuotedPatterns')]
    #[TestDox('The rewritten literal keeps its source text and quotes, gaining the D')]
    public function testKeepsTheSourceTextOfThePattern(int $kind, string $source, string $expected): void
    {
        $pattern = new String_('/^a$/', [AttributeKey::KIND => $kind, AttributeKey::RAW_VALUE => $source]);

        $this->make(AddDollarEndOnlyModifierRector::class)->refactor(
            new ClassConst([new Const_('PATTERN', $pattern)]),
        );

        Assert::assertSame($expected, $pattern->getAttribute(AttributeKey::RAW_VALUE));
    }

    #[TestDox('A node of another type is left alone')]
    public function testLeavesAnotherNodeAlone(): void
    {
        Assert::assertNull($this->make(AddDollarEndOnlyModifierRector::class)->refactor(new String_('/^a$/')));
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

        $rule = $this->make(AddDollarEndOnlyModifierRector::class);

        foreach (CodeSamples::fixtures($rule, $project) as $fixture) {
            $this->doTestFile($fixture);
        }
    }
}
