<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests;

use Bluenostrum\Rector\InvalidSettings;
use Bluenostrum\Rector\Project;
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

#[CoversClass(Settings::class)]
#[CoversClass(InvalidSettings::class)]
final class SettingsTest extends TestCase
{
    private const string AT = 'extra.bluenostrum.rector';

    private const string NO_RULE = '", which is no Rector rule: name the class of a rule the preset runs.';

    private const string NO_REASON = '.reason must say why Rector cannot change the code there: '
        . 'no skip goes without one.';

    private const array VALID = [
        'paths' => ['tests/Fixture'],
        'reason' => 'Fixtures hold input and expected output.',
    ];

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
     * A project with src/, tests/, config/ and resources/migrations/ analysed, and a docs/ directory
     * that is not, whose composer.json holds the settings.
     */
    private function project(TemporaryProject $directory, mixed $settings): Project
    {
        $directory->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/', 'Migrations\\' => 'resources/migrations/']],
            'autoload-dev' => ['psr-4' => ['Acme\\Tests\\' => 'tests/']],
            'extra' => ['bluenostrum' => ['rector' => $settings]],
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

        return Project::at($directory->root);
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
                            Project::class,
                        ],
                    ]),
                ],
            ],
            [
                self::AT . '.skip[0].rules holds "' . SensitiveParameterMarker::class . self::NO_RULE,
                self::AT . '.skip[0].rules holds "' . Project::class . self::NO_RULE,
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
                    ['rules' => [Project::class], 'paths' => ['tests/Fixture'], 'reason' => 'R.'],
                ],
                'strict' => false,
            ],
            [
                self::AT . '.strict is no setting: the only one is "skip".',
                self::AT . '.skip[1].paths holds "src", which covers all of src/: name the files or directories '
                . 'inside it that need the skip.',
                self::AT . '.skip[1]' . self::NO_REASON,
                self::AT . '.skip[2] must be an object of paths, rules and reason.',
                self::AT . '.skip[3].rules holds "' . Project::class . self::NO_RULE,
            ],
        ];
    }

    /** @param list<string> $problems */
    #[DataProvider('provideWeakenedSettings')]
    #[TestDox('Settings that weaken the preset are refused with every problem: $_dataName')]
    public function testRefusesWeakenedSettings(mixed $settings, array $problems): void
    {
        $directory = new TemporaryProject();

        $project = $this->project($directory, $settings);

        try {
            Settings::of($project);
        } catch (InvalidSettings $invalidSettings) {
            // The whole message, so a problem too many or too few fails the test.
            Assert::assertSame(
                $project->file() . " weakens the Rector configuration:\n- " . implode("\n- ", $problems),
                $invalidSettings->getMessage(),
            );

            return;
        }

        Assert::fail('The settings were taken.');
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
