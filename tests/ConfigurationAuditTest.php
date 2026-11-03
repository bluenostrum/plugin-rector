<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests;

use Bluenostrum\Rector\ConfigurationAudit;
use Bluenostrum\Rector\ConfigurationReference;
use Bluenostrum\Rector\Rule\AddDollarEndOnlyModifierRector;
use Bluenostrum\Rector\Rule\CastFunctionToCastRector;
use Bluenostrum\Rector\Rule\InterpolatedStringToSprintfRector;
use Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector;
use Generator;
use PhpParser\Node\Expr\Cast\Double;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Rector\Configuration\Option;
use Rector\Contract\Rector\RectorInterface;
use Rector\DependencyInjection\LazyContainerFactory;
use Rector\FileSystem\FilePathHelper;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;
use Rector\PHPUnit\CodeQuality\Rector\ClassMethod\NoSetupWithParentCallOverrideRector;
use Rector\Rector\AbstractRector;
use Rector\Renaming\Rector\Cast\RenameCastRector;
use Rector\Renaming\ValueObject\RenameCast;
use Rector\ValueObject\PhpVersion;

use function array_combine;
use function array_filter;
use function array_keys;
use function array_map;
use function array_replace;
use function array_values;
use function chdir;
use function getcwd;
use function is_array;
use function is_string;
use function str_replace;

/**
 * Each case changes the parameters of the reference, which stands for what Preset::for() gives a
 * project with src/ and tests/, and compares the result with it. The reference's FilePathHelper is
 * Rector's own, taken from a container built without touching the running configuration.
 */
#[CoversClass(ConfigurationAudit::class)]
final class ConfigurationAuditTest extends TestCase
{
    private const string ROOT = '%root%';

    /** A rule configuration that is no object, next to RenameCastRector's. */
    private const string CONFIGURED = 'Acme\\ConfiguredRector';

    /** @return Generator<string, array{array<string, mixed>}> */
    public static function accepted(): Generator
    {
        yield 'the reference itself' => [[]];

        yield "more rules, list entries, paths and the run's own settings" => [
            [
                Option::REGISTERED_RECTOR_RULES => [...self::rules(), RenameCastRector::class],
                Option::FILE_EXTENSIONS => ['php', 'phtml'],
                Option::PATHS => [
                    self::ROOT . '/src',
                    self::ROOT . '/tests',
                    self::ROOT . '-outside.php',
                    self::ROOT . '/bin',
                    self::ROOT . '/rector.php',
                ],
                Option::CACHE_DIR => '/tmp/rector',
                Option::PARALLEL => false,
            ],
        ];

        yield 'skips of part of src/ and tests/, for every rule and for some' => [
            [
                Option::SKIP => self::skip(
                    [self::ROOT . '/tests/Fixture', '*/tests/*/Fixture/*'],
                    [
                        IsNullToIdenticalNullRector::class => [self::ROOT . '/src/Legacy'],
                        RectorInterface::class => ['*/src/Legacy/*'],
                        AbstractRector::class => [self::ROOT . '/tests/Fixture'],
                    ],
                ),
            ],
        ];

        yield 'skips Rector ignores: a path neither there nor a glob, an unknown class, an entry of no shape' => [
            [
                Option::SKIP => self::skip(
                    ['missing', self::ROOT . '/src/gone/..', 'Acme\\NoSuchRector', [self::ROOT . '/src']],
                    ['Acme\\NoSuchRector' => ['*/src/*'], 'Acme\\OtherRector' => null],
                ),
            ],
        ];

        yield 'a rule skipped everywhere that the preset does not register' => [
            [Option::SKIP => self::skip([ReadOnlyPropertyRector::class], [])],
        ];

        yield 'the project analysed from a directory above its paths' => [
            [Option::PATHS => [self::ROOT, self::ROOT . '-outside.php']],
        ];

        yield 'the project analysed from the filesystem root' => [[Option::PATHS => ['/']]];

        yield 'paths keyed by name' => [
            [
                Option::PATHS => [
                    'src' => self::ROOT . '/src',
                    'tests' => self::ROOT . '/tests',
                    'outside' => self::ROOT . '-outside.php',
                    'configuration' => self::ROOT . '/rector.php',
                ],
            ],
        ];

        yield 'Rector changing more: imports and final classes' => [
            [Option::AUTO_IMPORT_NAMES => true, Option::TREAT_CLASSES_AS_FINAL => true],
        ];

        yield 'the PHP version left to composer.json' => [[Option::PHP_VERSION_FEATURES => null]];

        yield 'rules configured the same, in other objects' => [
            [Option::RULE_CONFIGURATIONS => self::configurations(true)],
        ];
    }

    /**
     * RenameCastRector's configuration, and another rule's with its option.
     *
     * @return array<string, mixed>
     */
    private static function configurations(bool $option): array
    {
        return [
            RenameCastRector::class => [new RenameCast(Double::class, 1, 2)],
            self::CONFIGURED => ['option' => $option],
        ];
    }

    /**
     * The parameters of the reference with $changes applied, ROOT standing for the project root;
     * a null change removes the parameter.
     *
     * @param array<string, mixed> $changes
     *
     * @return array<array-key, mixed>
     */
    private function parameters(TemporaryProject $project, array $changes): array
    {
        return array_filter(
            array_replace($this->reference($project)->parameters, $this->rooted($changes, $project->root)),
            static fn (mixed $value): bool => $value !== null,
        );
    }

    /**
     * A project with files in src/, tests/ and directories below them, and in test/, whose name
     * starts tests/'s.
     */
    private function project(): TemporaryProject
    {
        $project = new TemporaryProject();

        $project->write('src/A.php');

        $project->write('src/Legacy/B.php');

        $project->write('src/notes.txt');

        $project->write('tests/ATest.php');

        $project->write('tests/Fixture/C.php');

        $project->write('test/D.php');

        $project->write('rector.php');

        return $project;
    }

    /**
     * What Preset::for() gives the project, in short: its rules, skips and rule configurations,
     * its paths (one outside the project that does not exist, one spelled with a trailing slash, a
     * root file),
     * PHP version, two lists and a few plain settings.
     */
    private function reference(TemporaryProject $project): ConfigurationReference
    {
        return new ConfigurationReference(
            $this->rooted([
                Option::REGISTERED_RECTOR_RULES => self::rules(),
                Option::SKIP => self::skip([], []),
                Option::RULE_CONFIGURATIONS => self::configurations(true),
                Option::PATHS => [
                    self::ROOT . '-outside.php',
                    self::ROOT . '/src',
                    self::ROOT . '/tests/',
                    self::ROOT . '/rector.php',
                ],
                Option::PHP_VERSION_FEATURES => PhpVersion::PHP_85,
                Option::POLYFILL_PACKAGES => ['symfony/polyfill-php86'],
                Option::FILE_EXTENSIONS => ['php'],
                Option::AUTO_IMPORT_NAMES => false,
                Option::TREAT_CLASSES_AS_FINAL => false,
                Option::INDENT_SIZE => 4,
                Option::CACHE_DIR => self::ROOT . '/var/rector',
                Option::PARALLEL => true,
            ], $project->root),
            ConfigurationReference::isolated(
                static fn (): FilePathHelper => new LazyContainerFactory()->create()->make(FilePathHelper::class),
            ),
        );
    }

    /**
     * $value with ROOT replaced by $root, in keys and nested values alike.
     *
     * @param array<array-key, mixed> $value
     *
     * @return array<array-key, mixed>
     */
    private function rooted(array $value, string $root): array
    {
        $keys = array_map(
            static fn (int|string $key): int|string => is_string($key) ? str_replace(self::ROOT, $root, $key) : $key,
            array_keys($value),
        );

        $items = array_map(
            fn (mixed $item): mixed => match (true) {
                is_string($item) => str_replace(self::ROOT, $root, $item),
                is_array($item) => $this->rooted($item, $root),
                default => $item,
            },
            array_values($value),
        );

        return array_combine($keys, $items);
    }

    /** @return list<string> */
    private static function rules(): array
    {
        return [
            AddDollarEndOnlyModifierRector::class,
            CastFunctionToCastRector::class,
            InterpolatedStringToSprintfRector::class,
            IsNullToIdenticalNullRector::class,
            NoSetupWithParentCallOverrideRector::class,
            RenameCastRector::class,
        ];
    }

    /**
     * The reference's skips, then more skips of paths, then the reference's skip of a rule for all
     * of tests/, which is the preset's to answer for and not the project's, then more rule skips.
     *
     * @param list<mixed>          $paths
     * @param array<string, mixed> $rules
     *
     * @return array<array-key, mixed>
     */
    private static function skip(array $paths, array $rules): array
    {
        return [...self::skips(), ...$paths] + [CastFunctionToCastRector::class => [self::ROOT . '/tests']] + $rules;
    }

    /**
     * The reference's skips: a rule everywhere, and a directory below src/, which leaves the
     * preset's own part of src/ out of every rule.
     *
     * @return list<string>
     */
    private static function skips(): array
    {
        return [NoSetupWithParentCallOverrideRector::class, self::ROOT . '/src/Legacy'];
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('accepted')]
    #[TestDox('accepts $_dataName')]
    public function testAccepts(array $changes): void
    {
        $project = $this->project();

        $audit = new ConfigurationAudit($this->reference($project));

        Assert::assertSame([], $audit->weakenings($this->parameters($project, $changes), $project->root));
    }

    /**
     * @param array<string, mixed> $changes
     * @param list<string>         $weakenings
     */
    #[DataProvider('weakened')]
    #[TestDox('reports $_dataName')]
    public function testReports(array $changes, array $weakenings): void
    {
        $project = $this->project();

        $audit = new ConfigurationAudit($this->reference($project));

        Assert::assertSame(
            $this->rooted($weakenings, $project->root),
            $audit->weakenings($this->parameters($project, $changes), $project->root . '/'),
        );
    }

    #[TestDox('resolves a relative skip from the directory Rector runs in')]
    public function testResolvesRelativeSkipsFromTheWorkingDirectory(): void
    {
        $workingDirectory = getcwd();

        Assert::assertIsString($workingDirectory);

        $project = $this->project();

        $audit = new ConfigurationAudit($this->reference($project));

        chdir($project->root);

        try {
            $weakenings = $audit->weakenings(
                $this->parameters(
                    $project,
                    [Option::SKIP => self::skip(['tests'], [IsNullToIdenticalNullRector::class => ['src']])],
                ),
                $project->root,
            );
        } finally {
            chdir($workingDirectory);
        }

        Assert::assertSame(
            [
                'withSkip() skips all of src for 1 rules (among them'
                . ' Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector): skip each only for the files or directories'
                . ' that need it.',
                'withSkip() skips all of tests: skip only the files or directories that need it.',
            ],
            $weakenings,
        );
    }

    /** @return Generator<string, array{array<string, mixed>, list<string>}> */
    public static function weakened(): Generator
    {
        yield 'a rule skipped everywhere, by name and with no list of paths' => [
            [
                Option::SKIP => self::skip(
                    [IsNullToIdenticalNullRector::class],
                    [InterpolatedStringToSprintfRector::class => self::ROOT . '/src'],
                ),
            ],
            [
                '2 of the rules bluenostrum/plugin-rector runs do not run here, among them'
                . ' Bluenostrum\Rector\Rule\InterpolatedStringToSprintfRector,'
                . ' Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector:'
                . " skip a rule only for the paths that need it, Rule::class => [__DIR__ . '/path'].",
            ],
        ];

        yield 'every rule skipped through the interface they share, three of them named' => [
            [Option::SKIP => [RectorInterface::class]],
            [
                '5 of the rules bluenostrum/plugin-rector runs do not run here, among them'
                . ' Bluenostrum\Rector\Rule\AddDollarEndOnlyModifierRector,'
                . ' Bluenostrum\Rector\Rule\CastFunctionToCastRector,'
                . ' Bluenostrum\Rector\Rule\InterpolatedStringToSprintfRector:'
                . " skip a rule only for the paths that need it, Rule::class => [__DIR__ . '/path'].",
            ],
        ];

        yield 'every rule skipped through the class they extend' => [
            [Option::SKIP => [AbstractRector::class]],
            [
                '5 of the rules bluenostrum/plugin-rector runs do not run here, among them'
                . ' Bluenostrum\Rector\Rule\AddDollarEndOnlyModifierRector,'
                . ' Bluenostrum\Rector\Rule\CastFunctionToCastRector,'
                . ' Bluenostrum\Rector\Rule\InterpolatedStringToSprintfRector:'
                . " skip a rule only for the paths that need it, Rule::class => [__DIR__ . '/path'].",
            ],
        ];

        yield 'a rule configured differently' => [
            [Option::RULE_CONFIGURATIONS => self::configurations(false)],
            [
                '1 rules are configured differently from bluenostrum/plugin-rector (among them'
                . ' Acme\ConfiguredRector): remove the withConfiguredRule() overrides.',
            ],
        ];

        yield 'a rule the reference runs with its defaults, configured' => [
            [Option::RULE_CONFIGURATIONS => [...self::configurations(true), CastFunctionToCastRector::class => ['x']]],
            [
                '1 rules are configured differently from bluenostrum/plugin-rector (among them'
                . ' Bluenostrum\Rector\Rule\CastFunctionToCastRector): remove the withConfiguredRule() overrides.',
            ],
        ];

        yield 'a rule skipped everywhere and the rule configurations dropped' => [
            [Option::SKIP => self::skip([IsNullToIdenticalNullRector::class], []), Option::RULE_CONFIGURATIONS => null],
            [
                '1 of the rules bluenostrum/plugin-rector runs do not run here, among them'
                . ' Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector:'
                . " skip a rule only for the paths that need it, Rule::class => [__DIR__ . '/path'].",
                '2 rules are configured differently from bluenostrum/plugin-rector (among them'
                . ' Rector\Renaming\Rector\Cast\RenameCastRector, Acme\ConfiguredRector):'
                . ' remove the withConfiguredRule() overrides.',
            ],
        ];

        yield 'a setting changed or removed' => [
            [Option::INDENT_SIZE => 2, Option::AUTO_IMPORT_NAMES => null],
            [
                'Parameter auto_import_names is null, but bluenostrum/plugin-rector runs with false:'
                . ' remove the override.',
                'Parameter indent-size is 2, but bluenostrum/plugin-rector runs with 4: remove the override.',
            ],
        ];

        yield 'an older PHP version' => [
            [Option::PHP_VERSION_FEATURES => PhpVersion::PHP_74],
            [
                'Parameter php_version_features is 70400, but bluenostrum/plugin-rector runs with 80500:'
                . ' remove the override.',
            ],
        ];

        yield 'a newer PHP version' => [
            [Option::PHP_VERSION_FEATURES => PhpVersion::PHP_86],
            [
                'Parameter php_version_features is 80600, but bluenostrum/plugin-rector runs with 80500:'
                . ' remove the override.',
            ],
        ];

        yield 'a list replaced, after one kept' => [
            [Option::FILE_EXTENSIONS => ['phtml']],
            [
                'Parameter file_extensions drops entries bluenostrum/plugin-rector sets (1, among them "php"):'
                . ' add to it instead of replacing it.',
            ],
        ];

        yield 'lists replaced and classes guarded from type changes' => [
            [
                Option::POLYFILL_PACKAGES => [],
                Option::FILE_EXTENSIONS => ['phtml'],
                Option::TYPE_GUARDED_CLASSES => ['Acme\\A', 'Acme\\B'],
            ],
            [
                'Parameter polyfill_packages drops entries bluenostrum/plugin-rector sets (1, among them'
                . ' "symfony/polyfill-php86"): add to it instead of replacing it.',
                'Parameter file_extensions drops entries bluenostrum/plugin-rector sets (1, among them "php"):'
                . ' add to it instead of replacing it.',
                'Parameter type_guarded_classes adds entries that spare code from Rector (2, among them "Acme\\\\A",'
                . ' "Acme\\\\B"): remove them.',
            ],
        ];

        yield 'skips of all of src/ and tests/, as a glob and as a directory' => [
            [Option::SKIP => self::skip(['*/src/*', self::ROOT . '/tests'], [])],
            [
                'withSkip() skips all of src: skip only the files or directories that need it.',
                'withSkip() skips all of tests: skip only the files or directories that need it.',
            ],
        ];

        yield 'a skip of the filesystem root' => [
            [Option::SKIP => self::skip(['/'], [])],
            [
                'withSkip() skips all of src: skip only the files or directories that need it.',
                'withSkip() skips all of tests: skip only the files or directories that need it.',
                'withSkip() skips all of rector.php: skip only the files or directories that need it.',
            ],
        ];

        yield 'a skip of a root file the preset analyses' => [
            [Option::SKIP => self::skip([self::ROOT . '/rector.php'], [])],
            ['withSkip() skips all of rector.php: skip only the files or directories that need it.'],
        ];

        yield 'skips of rules for all of src/ and tests/, one rule and every rule of an interface' => [
            [
                Option::SKIP => self::skip(
                    [],
                    [
                        IsNullToIdenticalNullRector::class => [self::ROOT . '/src/A.php'],
                        RectorInterface::class => ['tests/*'],
                    ],
                ),
            ],
            [
                'withSkip() skips all of src for 1 rules (among them'
                . ' Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector): skip each only for the files or directories'
                . ' that need it.',
                'withSkip() skips all of tests for 4 rules (among them'
                . ' Bluenostrum\Rector\Rule\AddDollarEndOnlyModifierRector,'
                . ' Bluenostrum\Rector\Rule\InterpolatedStringToSprintfRector,'
                . ' Rector\Renaming\Rector\Cast\RenameCastRector): skip each only for the files or'
                . ' directories that need it.',
            ],
        ];

        yield 'a path of the reference left out, after one kept' => [
            [Option::PATHS => [self::ROOT . '-outside.php', self::ROOT . '/src']],
            [
                'Parameter paths no longer holds tests, which bluenostrum/plugin-rector analyses:'
                . ' return Preset::for(__DIR__) without withPaths().',
                'Parameter paths no longer holds rector.php, which bluenostrum/plugin-rector analyses:'
                . ' return Preset::for(__DIR__) without withPaths().',
            ],
        ];

        yield 'the paths of the reference left out, for one whose name starts theirs' => [
            [Option::PATHS => [self::ROOT . '/test', '/nowhere', 3]],
            [
                'Parameter paths no longer holds %root%-outside.php, which bluenostrum/plugin-rector analyses:'
                . ' return Preset::for(__DIR__) without withPaths().',
                'Parameter paths no longer holds src, which bluenostrum/plugin-rector analyses:'
                . ' return Preset::for(__DIR__) without withPaths().',
                'Parameter paths no longer holds tests, which bluenostrum/plugin-rector analyses:'
                . ' return Preset::for(__DIR__) without withPaths().',
                'Parameter paths no longer holds rector.php, which bluenostrum/plugin-rector analyses:'
                . ' return Preset::for(__DIR__) without withPaths().',
            ],
        ];
    }
}
