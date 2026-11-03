<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests;

use Bluenostrum\PhpStan\Rule\NoCastFunctionRule;
use Bluenostrum\PhpStan\Rule\NoInheritedAssertCallRule;
use Bluenostrum\PhpStan\Rule\NoIsNullRule;
use Bluenostrum\PhpStan\Rule\NoStringInterpolationRule;
use Bluenostrum\PhpStan\Rule\RequiredDollarEndOnlyRule;
use Bluenostrum\PhpStan\Rule\SensitiveParameterForwardingRule;
use Bluenostrum\PhpStan\Rule\SensitiveParameterInheritanceRule;
use Bluenostrum\Rector\Rule\AddDollarEndOnlyModifierRector;
use Bluenostrum\Rector\Rule\AddForwardedSensitiveParameterRector;
use Bluenostrum\Rector\Rule\AddInheritedSensitiveParameterRector;
use Bluenostrum\Rector\Rule\CastFunctionToCastRector;
use Bluenostrum\Rector\Rule\InheritedAssertCallToAssertRector;
use Bluenostrum\Rector\Rule\InterpolatedStringToSprintfRector;
use Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector;
use LogicException;
use Override;
use PHPStan\Analyser\Error;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

use function array_diff;
use function array_filter;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function assert;
use function basename;
use function count;
use function explode;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function is_dir;
use function is_string;
use function mkdir;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function sort;
use function spl_autoload_register;
use function sprintf;
use function str_contains;
use function str_replace;
use function unlink;

/**
 * Runs the plugin-phpstan rule each fixer repairs over that fixer's fixtures, so the two cannot
 * drift apart unnoticed.
 *
 * A rewrite fixture's input must be reported and its expected output must not. In a fixture the
 * fixer leaves unchanged, every line the rule reports must end in the LEFT_TO_PHPSTAN comment and
 * every line ending in it must be reported, so each case a fixer deliberately skips is named.
 *
 * @extends RuleTestCase<
 *     NoCastFunctionRule
 *     |NoInheritedAssertCallRule
 *     |NoIsNullRule
 *     |NoStringInterpolationRule
 *     |RequiredDollarEndOnlyRule
 *     |SensitiveParameterForwardingRule
 *     |SensitiveParameterInheritanceRule
 * >
 */
#[CoversNamespace('Bluenostrum\Rector\Rule')]
final class PhpStanParityTest extends RuleTestCase
{
    private const string LEFT_TO_PHPSTAN = '// left to PHPStan';

    private const string SEPARATOR = "\n-----\n";

    private const string WORK_DIRECTORY = __DIR__ . '/../var/parity';

    private const array RULES = [
        AddDollarEndOnlyModifierRector::class => RequiredDollarEndOnlyRule::class,
        AddForwardedSensitiveParameterRector::class => SensitiveParameterForwardingRule::class,
        AddInheritedSensitiveParameterRector::class => SensitiveParameterInheritanceRule::class,
        CastFunctionToCastRector::class => NoCastFunctionRule::class,
        InheritedAssertCallToAssertRector::class => NoInheritedAssertCallRule::class,
        InterpolatedStringToSprintfRector::class => NoStringInterpolationRule::class,
        IsNullToIdenticalNullRector::class => NoIsNullRule::class,
    ];

    private string $ruleClass = NoIsNullRule::class;

    #[Override]
    protected function getRule(): Rule
    {
        return match ($this->ruleClass) {
            NoCastFunctionRule::class => new NoCastFunctionRule(),
            NoInheritedAssertCallRule::class => new NoInheritedAssertCallRule($this->createReflectionProvider()),
            NoIsNullRule::class => new NoIsNullRule(),
            NoStringInterpolationRule::class => new NoStringInterpolationRule(),
            RequiredDollarEndOnlyRule::class => new RequiredDollarEndOnlyRule(),
            SensitiveParameterForwardingRule::class => new SensitiveParameterForwardingRule(
                $this->createReflectionProvider(),
            ),
            SensitiveParameterInheritanceRule::class => new SensitiveParameterInheritanceRule(),
            default => throw new LogicException(sprintf('No construction for %s.', $this->ruleClass)),
        };
    }

    /** @return list<int> */
    private function markedLines(string $file): array
    {
        $code = file_get_contents($file);

        assert(is_string($code));

        $lines = array_filter(
            explode("\n", $code),
            static fn (string $line): bool => str_contains($line, self::LEFT_TO_PHPSTAN),
        );

        return array_map(static fn (int $index): int => $index + 1, array_keys($lines));
    }

    /**
     * Writes each fixture half to its own file under WORK_DIRECTORY, in its own sub-namespace, so
     * the input and output declarations of a class do not meet.
     *
     * PHPStan's test reflection finds a class only through Composer or a PHP autoloader, so an
     * autoloader maps the classes a half declares to its file; PHPStan intercepts the include and
     * reads the file without running it.
     *
     * @return iterable<string, array{string, string, string|null}>
     */
    public static function provideFixtures(): iterable
    {
        if (! is_dir(self::WORK_DIRECTORY)) {
            mkdir(self::WORK_DIRECTORY, 0777, true);
        }

        $stale = glob(self::WORK_DIRECTORY . '/*.php');

        assert($stale !== false);
        array_map(unlink(...), $stale);

        $classFiles = new FixtureClassFiles();

        spl_autoload_register(static function (string $class) use ($classFiles): void {
            $file = $classFiles->fileOf($class);

            if ($file === null) {
                return;
            }

            require_once $file;
        });

        foreach (self::RULES as $fixerClass => $ruleClass) {
            $fixer = self::shortName($fixerClass);

            $fixtures = glob(sprintf('%s/Rule/%s/Fixture/*.php.inc', __DIR__, $fixer));

            assert($fixtures !== false && $fixtures !== []);

            foreach ($fixtures as $fixture) {
                $name = sprintf('%s-%s', $fixer, basename($fixture, '.php.inc'));

                $content = file_get_contents($fixture);

                assert(is_string($content));

                $halves = explode(self::SEPARATOR, $content, 2);

                $output = count($halves) === 2 ? self::writeHalf($name, 'Output', $halves[1], $classFiles) : null;

                yield sprintf('%s %s', $fixer, basename($fixture)) => [
                    $ruleClass,
                    self::writeHalf($name, 'Input', $halves[0], $classFiles),
                    $output,
                ];
            }
        }
    }

    /** @return list<int> */
    private function reportedLines(string $file): array
    {
        $lines = array_map(
            static fn (Error $error): int => (int) $error->getLine(),
            $this->gatherAnalyserErrors([$file]),
        );

        $lines = array_values(array_unique($lines));

        sort($lines);

        return $lines;
    }

    /** @param class-string $class */
    private static function shortName(string $class): string
    {
        return basename(str_replace('\\', '/', $class));
    }

    #[TestDox('Pairs every fixer with the plugin-phpstan rule it repairs')]
    public function testEveryFixerHasARule(): void
    {
        $fixers = glob(__DIR__ . '/../src/Rule/*Rector.php');

        assert($fixers !== false);

        $fixerNames = array_map(static fn (string $fixer): string => basename($fixer, '.php'), $fixers);

        $pairedNames = array_map(self::shortName(...), array_keys(self::RULES));

        Assert::assertSame([], array_values(array_diff($fixerNames, $pairedNames)), 'A fixer has no rule in RULES.');

        Assert::assertSame([], array_values(array_diff($pairedNames, $fixerNames)), 'RULES names a missing fixer.');
    }

    #[DataProvider('provideFixtures')]
    #[TestDox('Fixes exactly what the PHPStan rule reports in the fixture')]
    public function testFixtureMatchesRule(string $ruleClass, string $input, string|null $output): void
    {
        $this->ruleClass = $ruleClass;

        if ($output === null) {
            Assert::assertSame(
                $this->markedLines($input),
                $this->reportedLines($input),
                sprintf(
                    'The lines %s reports must be exactly those ending in "%s".',
                    $ruleClass,
                    self::LEFT_TO_PHPSTAN,
                ),
            );

            return;
        }

        Assert::assertNotSame([], $this->reportedLines($input), 'The rule reports nothing the fixer rewrites.');

        Assert::assertSame([], $this->reportedLines($output), 'The rule still reports the fixed code.');
    }

    private static function writeHalf(
        string $name,
        string $subNamespace,
        string $code,
        FixtureClassFiles $classFiles,
    ): string {
        $file = sprintf('%s/%s-%s.php', self::WORK_DIRECTORY, $name, $subNamespace);

        $code = preg_replace('/^namespace ([^;]+);/m', sprintf('namespace $1\\\\%s;', $subNamespace), $code, 1);

        assert(is_string($code));
        file_put_contents($file, $code);

        preg_match('/^namespace ([^;]+);/m', $code, $namespace);
        preg_match_all('/^(?:(?:final|abstract|readonly) )*(?:class|interface|trait|enum) (\w+)/m', $code, $declared);

        foreach ($declared[1] as $className) {
            $classFiles->add(($namespace[1] ?? '') . '\\' . $className, $file);
        }

        return $file;
    }
}
