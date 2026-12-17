<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests;

use Bluenostrum\PhpStan\Rule\BuildingBlock\ForbiddenFunctionRule;
use Bluenostrum\PhpStan\Rule\Construct\NoStringInterpolationRule;
use Bluenostrum\PhpStan\Rule\Security\SensitiveParameterForwardingRule;
use Bluenostrum\PhpStan\Rule\Security\SensitiveParameterInheritanceRule;
use Bluenostrum\PhpStan\Rule\Test\NoInheritedAssertCallRule;
use Bluenostrum\PhpStan\Rule\Type\RequiredDollarEndOnlyRule;
use Bluenostrum\Rector\Rule\AddDollarEndOnlyModifierRector;
use Bluenostrum\Rector\Rule\AddForwardedSensitiveParameterRector;
use Bluenostrum\Rector\Rule\AddInheritedSensitiveParameterRector;
use Bluenostrum\Rector\Rule\CastFunctionToCastRector;
use Bluenostrum\Rector\Rule\InheritedAssertCallToAssertRector;
use Bluenostrum\Rector\Rule\InterpolatedStringToSprintfRector;
use Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector;
use Composer\Autoload\ClassLoader;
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
 * RULES names each rule by the error identifier it reports, since plugin-phpstan registers
 * ForbiddenFunctionRule once per forbidden function set; getRule() builds it with the arguments
 * of that registration in plugin-phpstan's extension.neon.
 *
 * @extends RuleTestCase<
 *     ForbiddenFunctionRule
 *     |NoInheritedAssertCallRule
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

    private const string CAST_FUNCTION = 'bluenostrum.function.castFunction';

    private const string IS_NULL = 'bluenostrum.function.isNull';

    private const string INHERITED_ASSERT_CALL = 'bluenostrum.test.inheritedAssertCall';

    private const string STRING_INTERPOLATION = 'bluenostrum.construct.stringInterpolation';

    private const string DOLLAR_END_ONLY = 'bluenostrum.type.dollarEndOnly';

    private const string SENSITIVE_PARAMETER_FORWARDED = 'bluenostrum.security.sensitiveParameterForwarded';

    private const string SENSITIVE_PARAMETER_INHERITED = 'bluenostrum.security.sensitiveParameterInherited';

    private const array RULES = [
        AddDollarEndOnlyModifierRector::class => self::DOLLAR_END_ONLY,
        AddForwardedSensitiveParameterRector::class => self::SENSITIVE_PARAMETER_FORWARDED,
        AddInheritedSensitiveParameterRector::class => self::SENSITIVE_PARAMETER_INHERITED,
        CastFunctionToCastRector::class => self::CAST_FUNCTION,
        InheritedAssertCallToAssertRector::class => self::INHERITED_ASSERT_CALL,
        InterpolatedStringToSprintfRector::class => self::STRING_INTERPOLATION,
        IsNullToIdenticalNullRector::class => self::IS_NULL,
    ];

    private string $ruleIdentifier = self::IS_NULL;

    #[Override]
    protected function getRule(): Rule
    {
        return match ($this->ruleIdentifier) {
            self::CAST_FUNCTION => new ForbiddenFunctionRule(
                ['intval', 'floatval', 'strval', 'boolval', 'settype'],
                self::CAST_FUNCTION,
                'Use of %s() is not allowed. Use explicit type casting instead.',
            ),
            self::INHERITED_ASSERT_CALL => new NoInheritedAssertCallRule($this->createReflectionProvider()),
            self::IS_NULL => new ForbiddenFunctionRule(
                ['is_null'],
                self::IS_NULL,
                'Use of %s() is not allowed. Use === null instead.',
            ),
            self::STRING_INTERPOLATION => new NoStringInterpolationRule(),
            self::DOLLAR_END_ONLY => new RequiredDollarEndOnlyRule(),
            self::SENSITIVE_PARAMETER_FORWARDED => new SensitiveParameterForwardingRule(
                $this->createReflectionProvider(),
            ),
            self::SENSITIVE_PARAMETER_INHERITED => new SensitiveParameterInheritanceRule(),
            default => throw new LogicException(sprintf('No construction for %s.', $this->ruleIdentifier)),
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
     * PHPStan's test reflection finds a class only through Composer or a PHP autoloader, so a
     * Composer class loader maps the classes a half declares to its file, under the case the half
     * declares them in; PHPStan intercepts the include and reads the file without running it.
     *
     * @return iterable<string, array{string, string, string|null}>
     */
    public static function provideFixtures(): iterable
    {
        if (! is_dir(self::WORK_DIRECTORY)) {
            mkdir(self::WORK_DIRECTORY, 0750, true);
        }

        $stale = glob(self::WORK_DIRECTORY . '/*.php');

        assert($stale !== false);
        array_map(unlink(...), $stale);

        $classLoader = new ClassLoader();

        $classLoader->register();

        foreach (self::RULES as $fixerClass => $ruleIdentifier) {
            $fixer = self::shortName($fixerClass);

            $fixtures = glob(sprintf('%s/Rule/%s/Fixture/*.php.inc', __DIR__, $fixer));

            assert($fixtures !== false && $fixtures !== []);

            foreach ($fixtures as $fixture) {
                $name = sprintf('%s-%s', $fixer, basename($fixture, '.php.inc'));

                $content = file_get_contents($fixture);

                assert(is_string($content));

                $halves = explode(self::SEPARATOR, $content, 2);

                $output = count($halves) === 2 ? self::writeHalf($name, 'Output', $halves[1], $classLoader) : null;

                yield sprintf('%s %s', $fixer, basename($fixture)) => [
                    $ruleIdentifier,
                    self::writeHalf($name, 'Input', $halves[0], $classLoader),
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
    public function testFixtureMatchesRule(string $ruleIdentifier, string $input, string|null $output): void
    {
        $this->ruleIdentifier = $ruleIdentifier;

        if ($output === null) {
            Assert::assertSame(
                $this->markedLines($input),
                $this->reportedLines($input),
                sprintf(
                    'The lines %s reports must be exactly those ending in "%s".',
                    $ruleIdentifier,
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
        ClassLoader $classLoader,
    ): string {
        $file = sprintf('%s/%s-%s.php', self::WORK_DIRECTORY, $name, $subNamespace);

        $code = preg_replace('/^namespace ([^;]+);/m', sprintf('namespace $1\\\\%s;', $subNamespace), $code, 1);

        assert(is_string($code));
        file_put_contents($file, $code);

        preg_match('/^namespace ([^;]+);/m', $code, $namespace);
        preg_match_all('/^(?:(?:final|abstract|readonly) )*(?:class|interface|trait|enum) (\w+)/m', $code, $declared);

        foreach ($declared[1] as $className) {
            $classLoader->addClassMap([($namespace[1] ?? '') . '\\' . $className => $file]);
        }

        return $file;
    }
}
