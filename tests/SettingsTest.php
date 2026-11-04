<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests;

use Bluenostrum\Composer\InvalidSettings;
use Bluenostrum\Rector\AutoloadPaths;
use Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector;
use Bluenostrum\Rector\Rule\SensitiveParameterMarker;
use Bluenostrum\Rector\Settings;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;

use function array_map;
use function array_replace;
use function implode;
use function mkdir;

#[CoversClass(Settings::class)]
final class SettingsTest extends TestCase
{
    private const string AT = 'extra.bluenostrum.rector';

    private const string NO_RULE = '", which is no Rector rule: name the class of a rule the preset runs.';

    private const string NO_REASON = '.reason must say why Rector cannot change the code there: '
        . 'no skip goes without one.';

    private const string EXCLUDE = 'extra.bluenostrum.exclude';

    private const string NO_EXCLUSION_REASON = '.reason must say why the paths hold no code to check: '
        . 'no exclusion goes without one.';

    private const array VALID = [
        'paths' => ['tests/Fixture'],
        'reason' => 'Fixtures hold input and expected output.',
    ];

    private const array VALID_EXCLUSION = [
        'paths' => ['docs'],
        'reason' => 'The examples are no code of the project.',
    ];

    /** @param list<string> $problems */
    private function assertRefused(AutoloadPaths $project, array $problems): void
    {
        try {
            Settings::of($project);
        } catch (InvalidSettings $invalidSettings) {
            // The whole message, so a problem too many or too few fails the test.
            Assert::assertSame(
                $project->project->file() . " weakens the Rector configuration:\n- " . implode("\n- ", $problems),
                $invalidSettings->getMessage(),
            );

            return;
        }

        Assert::fail('The settings were taken.');
    }

    /**
     * The valid skip with the fields replaced.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private static function entry(array $fields): array
    {
        return array_replace(self::VALID, $fields);
    }

    /**
     * The project of project() with bin/ holding a file, public/ a file and a dotfile, and fixtures
     * of two rules, whose composer.json holds the exclusions besides the settings.
     */
    private function excluding(TemporaryProject $directory, mixed $exclude, mixed $settings = null): AutoloadPaths
    {
        $files = [
            'bin/console',
            'public/index.php',
            'public/.htaccess',
            'tests/Rule/A/Fixture/a.php.inc',
            'tests/Rule/B/Fixture/b.php.inc',
            'docs/a[1].php',
        ];

        foreach ($files as $file) {
            $directory->write($file);
        }

        return $this->project($directory, $settings, ['exclude' => $exclude]);
    }

    /**
     * The valid exclusion with the fields replaced.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private static function exclusion(array $fields): array
    {
        return array_replace(self::VALID_EXCLUSION, $fields);
    }

    /**
     * A project with src/, tests/, config/ and resources/migrations/ analysed, and a docs/ directory
     * that is not, whose composer.json holds the settings, and $bluenostrum besides them.
     *
     * @param array<string, mixed> $bluenostrum
     */
    private function project(TemporaryProject $directory, mixed $settings, array $bluenostrum = []): AutoloadPaths
    {
        $directory->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/', 'Migrations\\' => 'resources/migrations/']],
            'autoload-dev' => ['psr-4' => ['Acme\\Tests\\' => 'tests/']],
            'extra' => ['bluenostrum' => ['rector' => $settings, ...$bluenostrum]],
        ]);

        $files = [
            'src/A.php',
            'src/Legacy/B.php',
            'tests/ATest.php',
            'tests/Fixture/C.php',
            'config/services.php',
            'resources/migrations/V1.php',
            'resources/migr/V2.php',
            'docs/example.php',
            'srcx/D.php',
        ];

        foreach ($files as $file) {
            $directory->write($file);
        }

        return AutoloadPaths::at($directory->root);
    }

    /** @return iterable<string, array{0: mixed, 1: list<string>, 2?: mixed}> */
    public static function provideRefusedExclusions(): iterable
    {
        foreach (['a string' => 'docs', 'a map' => ['first' => self::VALID_EXCLUSION]] as $name => $exclude) {
            yield 'exclusions that are ' . $name => [
                $exclude,
                [self::EXCLUDE . ' must be a list of exclusions, each an object of paths and reason.'],
            ];
        }

        foreach (['a string' => 'docs', 'an empty list' => [], 'a list' => ['docs']] as $name => $entry) {
            yield 'an exclusion that is ' . $name => [
                [self::VALID_EXCLUSION, $entry],
                [self::EXCLUDE . '[1] must be an object of paths and reason.'],
            ];
        }

        yield 'an unknown field' => [
            [self::exclusion(['rules' => ['X']])],
            [self::EXCLUDE . '[0].rules is no setting: an exclusion holds paths and reason.'],
        ];

        $malformed = ['missing' => null, 'empty' => [], 'a string' => 'docs', 'a map' => ['a' => 'docs']];

        foreach ($malformed as $name => $paths) {
            yield 'paths ' . $name => [
                [self::exclusion(['paths' => $paths])],
                [self::EXCLUDE . '[0].paths must list at least one path.'],
            ];
        }

        foreach (['an empty path' => ['docs', ''], 'a blank path' => [" \t"], 'a number' => [1]] as $name => $paths) {
            yield 'paths with ' . $name => [
                [self::exclusion(['paths' => $paths])],
                [self::EXCLUDE . '[0].paths must hold paths only.'],
            ];
        }

        foreach (['missing' => null, 'empty' => '', 'blank' => " \t", 'a number' => 1] as $name => $reason) {
            yield 'a reason ' . $name => [
                [self::exclusion(['reason' => $reason])],
                [self::EXCLUDE . '[0]' . self::NO_EXCLUSION_REASON],
            ];
        }

        foreach (['/docs', '../shared', 'docs/../src', '..'] as $path) {
            yield 'the path ' . $path => [
                [self::exclusion(['paths' => [$path]])],
                [
                    self::EXCLUDE . '[0].paths holds "' . $path . '", which is no path inside the project: name one '
                    . 'relative to the root, without "..".',
                ],
            ];
        }

        foreach (['.', './', './/.'] as $path) {
            yield 'the root as ' . $path => [
                [self::exclusion(['paths' => [$path]])],
                [
                    self::EXCLUDE . '[0].paths holds "' . $path . '", which is the whole project: name the files or '
                    . 'directories in it that hold no code to check.',
                ],
            ];
        }

        foreach (['docs/missing.php', 'docs/*.txt', 'tests/*/a.php.inc', 'docs/a?1].php'] as $path) {
            yield 'the path ' . $path . ' matching nothing' => [
                [self::exclusion(['paths' => [$path]])],
                [self::EXCLUDE . '[0].paths holds "' . $path . '", which matches nothing.'],
            ];
        }

        $layout = [
            'bin' => 'bin',
            'public/' => 'public',
            'src' => 'src',
            './tests/' => 'tests',
            's*' => 'src',
            'bin/*' => 'bin',
            'bin/c*' => 'bin',
            'src/*' => 'src',
            'tests/*' => 'tests',
        ];

        foreach ($layout as $path => $covered) {
            yield 'the path ' . $path . ' covering ' . $covered => [
                [self::exclusion(['paths' => [$path]])],
                [
                    self::EXCLUDE . '[0].paths holds "' . $path . '", which covers all of ' . $covered . '/: name the '
                    . 'files or directories inside it that hold no code to check.',
                ],
            ];
        }

        yield 'a pattern covering every layout directory' => [
            [self::exclusion(['paths' => ['*']])],
            array_map(
                static fn (string $covered): string => self::EXCLUDE . '[0].paths holds "*", which covers all of '
                    . $covered . '/: name the files or directories inside it that hold no code to check.',
                ['bin', 'public', 'src', 'tests'],
            ),
        ];

        yield 'every problem of every skip and exclusion at once, the skips first' => [
            [
                self::VALID_EXCLUSION,
                ['paths' => ['../docs', 'docs', 'docs/gone'], 'reason' => '', 'rules' => []],
                'docs',
                self::exclusion(['paths' => ['tests']]),
            ],
            [
                self::AT . '.skip[0]' . self::NO_REASON,
                self::EXCLUDE . '[1].rules is no setting: an exclusion holds paths and reason.',
                self::EXCLUDE . '[1].paths holds "../docs", which is no path inside the project: name one relative '
                . 'to the root, without "..".',
                self::EXCLUDE . '[1].paths holds "docs/gone", which matches nothing.',
                self::EXCLUDE . '[1]' . self::NO_EXCLUSION_REASON,
                self::EXCLUDE . '[2] must be an object of paths and reason.',
                self::EXCLUDE . '[3].paths holds "tests", which covers all of tests/: name the files or directories '
                . 'inside it that hold no code to check.',
            ],
            ['skip' => [self::entry(['reason' => ''])]],
        ];
    }

    /**
     * Exclusions, with skips of extra.bluenostrum.rector, and the paths skipped for every rule,
     * relative to the root; a directory as "<directory>/*".
     *
     * @return iterable<string, array{mixed, mixed, list<string>}>
     */
    public static function provideValidExclusions(): iterable
    {
        yield 'none' => [null, null, []];

        yield 'an empty list' => [[], null, []];

        yield 'a directory, a file, a pattern and a bracket' => [
            [
                ['paths' => ['./docs/'], 'reason' => 'R.'],
                ['paths' => ['tests/Rule/*/Fixture', 'srcx/D.php', 'docs/a[1].php'], 'reason' => 'R.'],
            ],
            null,
            ['docs/*', 'tests/Rule/A/Fixture/*', 'tests/Rule/B/Fixture/*', 'srcx/D.php', 'docs/a[1].php'],
        ];

        yield 'a pattern within one segment' => [
            [self::exclusion(['paths' => ['docs/*.php', 'resources/mig*']])],
            null,
            ['docs/a[1].php', 'docs/example.php', 'resources/migr/*', 'resources/migrations/*'],
        ];

        yield 'patterns leaving an entry of a layout directory out' => [
            [self::exclusion(['paths' => ['src/*.php', 'public/*', 'tests/F*']])],
            null,
            ['src/A.php', 'public/index.php', 'tests/Fixture/*'],
        ];

        yield 'skips, then exclusions' => [
            [self::VALID_EXCLUSION],
            ['skip' => [self::VALID]],
            ['tests/Fixture', 'docs/*'],
        ];
    }

    /**
     * Settings, and the skips they make: the paths skipped for every rule, and the paths skipped
     * for each rule, relative to the root.
     *
     * @return iterable<string, array{mixed, list<string>, array<class-string, list<string>>}>
     */
    public static function provideValidSettings(): iterable
    {
        yield 'none' => [null, [], []];

        yield 'empty' => [[], [], []];

        yield 'no skips' => [['skip' => []], [], []];

        yield 'every shape' => [
            [
                'skip' => [
                    self::VALID,
                    ['paths' => ['./src/Legacy/', 'tests/Fixture/*', 'src/Legacy/*/B.php'], 'reason' => 'R.'],
                    [
                        'rules' => [IsNullToIdenticalNullRector::class, ReadOnlyPropertyRector::class],
                        'paths' => ['src/A.php'],
                        'reason' => 'R.',
                    ],
                    [
                        'rules' => [IsNullToIdenticalNullRector::class],
                        'paths' => ['config/services.php'],
                        'reason' => 'R.',
                    ],
                    ['paths' => ['resources/migrations/V1.php'], 'reason' => 'R.'],
                    [
                        'rules' => [ReadOnlyPropertyRector::class],
                        'paths' => ['src/Legacy/B.php', 'tests/ATest.php'],
                        'reason' => 'R.',
                    ],
                ],
            ],
            ['tests/Fixture', 'src/Legacy', 'tests/Fixture/*', 'src/Legacy/*/B.php', 'resources/migrations/V1.php'],
            [
                IsNullToIdenticalNullRector::class => ['src/A.php', 'config/services.php'],
                ReadOnlyPropertyRector::class => ['src/A.php', 'src/Legacy/B.php', 'tests/ATest.php'],
            ],
        ];
    }

    /** @return iterable<string, array{mixed, list<string>}> */
    public static function provideWeakenedSettings(): iterable
    {
        yield 'settings that are no object' => ['skip', [self::AT . ' must be an object holding "skip".']];

        yield 'settings that are a list' => [['tests'], [self::AT . ' must be an object holding "skip".']];

        yield 'an unknown setting' => [['skips' => []], [self::AT . '.skips is no setting: the only one is "skip".']];

        yield 'skips that are no list' => [
            ['skip' => ['first' => self::VALID]],
            [self::AT . '.skip must be a list of skips.'],
        ];

        yield 'skips that are a string' => [['skip' => 'tests'], [self::AT . '.skip must be a list of skips.']];

        yield 'a skip that is no object' => [
            ['skip' => ['tests/Fixture']],
            [self::AT . '.skip[0] must be an object of paths, rules and reason.'],
        ];

        yield 'a skip that is an empty list' => [
            ['skip' => [[]]],
            [self::AT . '.skip[0] must be an object of paths, rules and reason.'],
        ];

        yield 'an unknown field' => [
            ['skip' => [self::entry(['path' => 'tests'])]],
            [self::AT . '.skip[0].path is no setting: a skip holds paths, rules and reason.'],
        ];

        foreach (['missing' => null, 'blank' => " \t", 'a number' => 1] as $name => $reason) {
            yield 'a reason ' . $name => [
                ['skip' => [self::entry(['reason' => $reason])]],
                [self::AT . '.skip[0]' . self::NO_REASON],
            ];
        }

        $malformed = [
            'missing' => null,
            'empty' => [],
            'a string' => 'tests/Fixture',
            'a map' => ['a' => 'tests/Fixture'],
        ];

        foreach ($malformed as $name => $paths) {
            yield 'paths ' . $name => [
                ['skip' => [self::entry(['paths' => $paths])]],
                [self::AT . '.skip[0].paths must list at least one path.'],
            ];
        }

        $notPaths = ['an empty path' => ['tests/Fixture', ''], 'a blank path' => [" \t"], 'a number' => [1]];

        foreach ($notPaths as $name => $paths) {
            yield 'paths with ' . $name => [
                ['skip' => [self::entry(['paths' => $paths])]],
                [self::AT . '.skip[0].paths must hold paths only.'],
            ];
        }

        foreach (['empty' => [], 'a string' => IsNullToIdenticalNullRector::class] as $name => $rules) {
            yield 'rules ' . $name => [
                ['skip' => [self::entry(['rules' => $rules])]],
                [self::AT . '.skip[0].rules must list at least one rule.'],
            ];
        }

        yield 'rules with a number' => [
            ['skip' => [self::entry(['rules' => [1]])]],
            [self::AT . '.skip[0].rules must hold class names only.'],
        ];

        yield 'a rule that is no Rector rule' => [
            [
                'skip' => [
                    self::entry([
                        'rules' => [
                            IsNullToIdenticalNullRector::class,
                            SensitiveParameterMarker::class,
                            AutoloadPaths::class,
                        ],
                    ]),
                ],
            ],
            [
                self::AT . '.skip[0].rules holds "' . SensitiveParameterMarker::class . self::NO_RULE,
                self::AT . '.skip[0].rules holds "' . AutoloadPaths::class . self::NO_RULE,
            ],
        ];

        foreach (['../shared', '/tmp/src', '.', 'src/..', './'] as $path) {
            yield 'the path ' . $path => [
                ['skip' => [self::entry(['paths' => [$path]])]],
                [
                    self::AT . '.skip[0].paths holds "' . $path . '", which is no path inside the project: name one '
                    . 'relative to the root, without "..".',
                ],
            ];
        }

        foreach (['*Probe.php', '*/Fixture'] as $path) {
            yield 'the pattern ' . $path => [
                ['skip' => [self::entry(['paths' => [$path]])]],
                [
                    self::AT . '.skip[0].paths holds "' . $path . '", which matches the whole project: start the '
                    . 'pattern inside a path Rector analyses, such as tests/Fixture/*.',
                ],
            ];
        }

        foreach (['src/Missing', 'src/Missing/*', 'tests/Fixture/Gone.php'] as $path) {
            yield 'the missing path ' . $path => [
                ['skip' => [self::entry(['paths' => [$path]])]],
                [self::AT . '.skip[0].paths holds "' . $path . '", which does not exist.'],
            ];
        }

        foreach (['src' => 'src', './tests/' => 'tests', 'resources' => 'resources/migrations'] as $path => $covered) {
            yield 'a path covering ' . $path => [
                ['skip' => [self::entry(['paths' => [$path]])]],
                [
                    self::AT . '.skip[0].paths holds "' . $path . '", which covers all of ' . $covered . '/: name the '
                    . 'files or directories inside it that need the skip.',
                ],
            ];
        }

        $patterns = [
            'src/*' => 'src',
            'config/*.php' => 'config',
            'src/*/B.php' => 'src',
            'resources/*/V1.php' => 'resources/migrations',
        ];

        foreach ($patterns as $path => $covered) {
            yield 'a pattern starting at ' . $path => [
                ['skip' => [self::entry(['paths' => [$path]])]],
                [
                    self::AT . '.skip[0].paths holds "' . $path . '", whose pattern starts at all of ' . $covered
                    . '/: start it inside a directory of ' . $covered . '/, such as ' . $covered . '/Legacy/*.',
                ],
            ];
        }

        $outside = [
            'docs/example.php' => 'outside the analysed ones',
            'srcx/D.php' => 'whose name only starts like an analysed one',
            'resources/migr' => 'that only starts like an analysed one',
        ];

        foreach ($outside as $path => $name) {
            yield 'a path ' . $name => [
                ['skip' => [self::entry(['paths' => [$path]])]],
                [
                    self::AT . '.skip[0].paths holds "' . $path . '", which lies in no path Rector analyses (src, '
                    . 'resources/migrations, tests, config): name one inside them.',
                ],
            ];
        }

        yield 'every bad path of one skip' => [
            ['skip' => [self::entry(['paths' => ['../shared', 'src', 'tests', 'src/Legacy']])]],
            [
                self::AT . '.skip[0].paths holds "../shared", which is no path inside the project: name one '
                . 'relative to the root, without "..".',
                self::AT . '.skip[0].paths holds "src", which covers all of src/: name the files or directories '
                . 'inside it that need the skip.',
                self::AT . '.skip[0].paths holds "tests", which covers all of tests/: name the files or directories '
                . 'inside it that need the skip.',
            ],
        ];

        yield 'every problem of every skip at once' => [
            [
                'skip' => [
                    self::VALID,
                    ['paths' => ['src', 'src/Legacy'], 'reason' => ''],
                    'tests',
                    ['rules' => [AutoloadPaths::class], 'paths' => ['tests/Fixture'], 'reason' => 'R.'],
                ],
                'strict' => false,
            ],
            [
                self::AT . '.strict is no setting: the only one is "skip".',
                self::AT . '.skip[1].paths holds "src", which covers all of src/: name the files or directories '
                . 'inside it that need the skip.',
                self::AT . '.skip[1]' . self::NO_REASON,
                self::AT . '.skip[2] must be an object of paths, rules and reason.',
                self::AT . '.skip[3].rules holds "' . AutoloadPaths::class . self::NO_RULE,
            ],
        ];
    }

    /** @param list<string> $problems */
    #[DataProvider('provideRefusedExclusions')]
    #[TestDox('Exclusions that are invalid are refused with every problem: $_dataName')]
    public function testRefusesInvalidExclusions(mixed $exclude, array $problems, mixed $settings = null): void
    {
        $directory = new TemporaryProject();

        $this->assertRefused($this->excluding($directory, $exclude, $settings), $problems);
    }

    /** @param list<string> $problems */
    #[DataProvider('provideWeakenedSettings')]
    #[TestDox('Settings that weaken the preset are refused with every problem: $_dataName')]
    public function testRefusesWeakenedSettings(mixed $settings, array $problems): void
    {
        $directory = new TemporaryProject();

        $this->assertRefused($this->project($directory, $settings), $problems);
    }

    #[TestDox('An empty or missing layout directory is covered by no exclusion')]
    public function testTakesAnExclusionBesideAnEmptyOrMissingLayoutDirectory(): void
    {
        $directory = new TemporaryProject();

        $project = $this->project($directory, null, ['exclude' => [self::VALID_EXCLUSION]]);

        mkdir($directory->root . '/public');

        Assert::assertSame([$directory->root . '/docs/*'], Settings::of($project));
    }

    /** @param list<string> $paths relative to the root */
    #[DataProvider('provideValidExclusions')]
    #[TestDox('Exclusions are skipped for every rule, before the skips: $_dataName')]
    public function testTakesExclusions(mixed $exclude, mixed $settings, array $paths): void
    {
        $directory = new TemporaryProject();

        Assert::assertSame(
            array_map(static fn (string $path): string => $directory->root . '/' . $path, $paths),
            Settings::of($this->excluding($directory, $exclude, $settings)),
        );
    }

    /**
     * @param list<string>                      $paths relative to the root
     * @param array<class-string, list<string>> $rules relative to the root
     */
    #[DataProvider('provideValidSettings')]
    #[TestDox('Scoped skips with a reason are taken as withSkip() takes them: $_dataName')]
    public function testTakesScopedSkips(mixed $settings, array $paths, array $rules): void
    {
        $directory = new TemporaryProject();

        $absolute = static fn (string $path): string => $directory->root . '/' . $path;

        $expected = array_map($absolute, $paths);

        foreach ($rules as $rule => $rulePaths) {
            $expected[$rule] = array_map($absolute, $rulePaths);
        }

        Assert::assertEquals($expected, Settings::of($this->project($directory, $settings)));
    }
}
