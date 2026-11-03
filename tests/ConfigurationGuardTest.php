<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests;

use Bluenostrum\Rector\ConfigurationAudit;
use Bluenostrum\Rector\ConfigurationGuard;
use Bluenostrum\Rector\ConfigurationReference;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Rector\Config\RectorConfig;
use Rector\DependencyInjection\LazyContainerFactory;
use Rector\Exception\Configuration\InvalidConfigurationException;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\Process\Process;

use function chdir;
use function dirname;
use function getcwd;
use function implode;
use function mkdir;
use function preg_replace;
use function rmdir;
use function sprintf;
use function trim;

use const PHP_BINARY;

/**
 * Each test gives a project a rector.php and applies it the way Rector does, then runs the check
 * the preset's bootstrap file runs, against the reference the preset really gives the project.
 * Rector keeps its configuration in static state, which inProject() swaps out and puts back. One
 * test runs Rector itself, to show the bootstrap file in place.
 */
#[CoversClass(ConfigurationGuard::class)]
#[CoversClass(ConfigurationReference::class)]
#[CoversClass(ConfigurationAudit::class)]
final class ConfigurationGuardTest extends TestCase
{
    private const string WEAKENED = <<<'PHP_WRAP'
    use Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector;
    use Rector\ValueObject\PhpVersion;
    
    return Preset::for(__DIR__)
        ->withSkip([IsNullToIdenticalNullRector::class, __DIR__ . '/tests'])
        ->withPhpVersion(PhpVersion::PHP_74);
    PHP_WRAP;

    private const string REPORT = "The Rector configuration is weaker than bluenostrum/plugin-rector's:\n"
        . ' - 1 of the rules bluenostrum/plugin-rector runs do not run here, among them'
        . ' Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector: skip a rule only for the paths that need it,'
        . " Rule::class => [__DIR__ . '/path'].\n"
        . ' - Parameter php_version_features is 70400, but bluenostrum/plugin-rector runs with 80500:'
        . " remove the override.\n"
        . ' - withSkip() skips all of tests: skip only the files or directories that need it.';

    /** @return iterable<string, array{string}> */
    public static function accepted(): iterable
    {
        yield 'the preset alone' => ['return Preset::for(__DIR__);'];

        yield 'skips of files and of a directory below src/, for every rule and for one' => [
            <<<'PHP'
                use Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector;

                return Preset::for(__DIR__)->withSkip([
                    __DIR__ . '/src/Health',
                    __DIR__ . '/tests/ATest.php',
                    IsNullToIdenticalNullRector::class => [__DIR__ . '/src/A.php', __DIR__ . '/tests/BTest.php'],
                ]);
                PHP,
        ];

        yield 'a glob that happens to match a name like the probe the guard once used' => [
            <<<'PHP'
                return Preset::for(__DIR__)->withSkip(['*Probe.php']);
                PHP,
        ];

        yield 'more sets' => ['return Preset::for(__DIR__)->withPreparedSets(earlyReturn: true);'];
    }

    /** @return iterable<string, array{bool|null}> */
    public static function builderStates(): iterable
    {
        yield 'no builder created yet' => [null];

        yield 'one builder created' => [false];

        yield 'a builder created again' => [true];
    }

    /**
     * $test run from the project's root, on a Rector with the project's rector.php applied as
     * Rector applies it and nothing else; Rector's configuration and the working directory are put
     * back after, so the test runs in the shared process.
     *
     * @param callable(): void $test
     */
    private function inProject(TemporaryProject $project, callable $test): void
    {
        $workingDirectory = getcwd();

        Assert::assertIsString($workingDirectory);

        try {
            ConfigurationReference::isolated(static function () use ($project, $test): void {
                chdir($project->root);

                $container = new LazyContainerFactory()->create();

                $container->import($project->root . '/rector.php');

                $container->boot();

                $test();
            });
        } finally {
            chdir($workingDirectory);
        }
    }

    /**
     * A project with src/, tests/ and config/ and a rector.php returning $configuration, Rector
     * run from its root.
     */
    private function project(string $configuration): TemporaryProject
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/']],
            'autoload-dev' => ['psr-4' => ['Acme\\Tests\\' => 'tests/']],
        ]);

        $project->write('src/A.php', "<?php\n\nnamespace Acme;\n\nfinal class A\n{\n}\n");

        $project->write('src/B.php');

        $project->write('src/Health/LivenessProbe.php');

        $project->write('tests/ATest.php');

        $project->write('tests/BTest.php');

        $project->write('tests/CTest.php');

        $project->write('config/services.php');

        $project->write('vendor/composer/installed.json', '{"packages": []}');

        $project->write('rector.php', "<?php\n\nuse Bluenostrum\\Rector\\Preset;\n" . $configuration . "\n");

        return $project;
    }

    private function recreated(): bool|null
    {
        return match (new ReflectionProperty(RectorConfig::class, 'recreated')->getValue()) {
            true => true,
            false => false,
            default => null,
        };
    }

    #[DataProvider('accepted')]
    #[TestDox('accepts $_dataName, and leaves Rector as it found it')]
    public function testAccepts(string $configuration): void
    {
        $this->inProject($this->project($configuration), function (): void {
            $running = ConfigurationReference::running();

            $recreated = $this->recreated();

            ConfigurationGuard::check(['vendor/bin/rector', 'process']);

            Assert::assertSame($running, ConfigurationReference::running());

            Assert::assertSame($recreated, $this->recreated());
        });
    }

    #[TestDox('fails Rector itself, with the report as a configuration error')]
    public function testFailsRector(): void
    {
        $project = $this->project(self::WEAKENED);

        $plugin = dirname(__DIR__);

        $rector = new Process(
            [
                PHP_BINARY,
                $plugin . '/vendor/bin/rector',
                'process',
                '--dry-run',
                '--no-progress-bar',
                '--autoload-file',
                $plugin . '/vendor/autoload.php',
            ],
            $project->root,
        );

        $rector->run();

        Assert::assertSame(1, $rector->getExitCode());

        Assert::assertSame(
            $this->words('[ERROR] ' . self::REPORT),
            $this->words($rector->getOutput() . $rector->getErrorOutput()),
        );
    }

    #[DataProvider('builderStates')]
    #[TestDox('isolated() runs with no parameters and no builder created, and puts back $_dataName')]
    public function testIsolatesRectorsState(bool|null $state): void
    {
        $recreated = new ReflectionProperty(RectorConfig::class, 'recreated');

        $before = $this->recreated();

        $recreated->setValue(null, $state);

        try {
            $inside = ConfigurationReference::isolated(
                fn (): array => [ConfigurationReference::running(), $this->recreated()],
            );

            Assert::assertSame([[], null], $inside);

            Assert::assertSame($state, $this->recreated());
        } finally {
            $recreated->setValue(null, $before);
        }
    }

    #[TestDox('puts the running configuration back when the reference cannot be built')]
    public function testKeepsTheRunningConfigurationWhenTheReferenceFails(): void
    {
        $project = $this->project(self::WEAKENED);

        $this->inProject($project, function () use ($project): void {
            $running = ConfigurationReference::running();

            $recreated = $this->recreated();

            try {
                ConfigurationReference::of($project->root . '/missing');

                Assert::fail('The reference was built for a project that does not exist.');
            } catch (RuntimeException $runtimeException) {
                Assert::assertStringEndsWith('/missing, which does not exist.', $runtimeException->getMessage());
            }

            Assert::assertSame($running, ConfigurationReference::running());

            Assert::assertSame($recreated, $this->recreated());
        });
    }

    #[TestDox('leaves the check to the main process when Rector runs a parallel worker')]
    public function testLeavesTheCheckToTheMainProcess(): void
    {
        $project = $this->project(self::WEAKENED);

        $this->inProject($project, static function (): void {
            ConfigurationGuard::check(['vendor/bin/rector', 'worker', '--port', '1234']);

            ConfigurationGuard::check(['vendor/bin/rector', '--xdebug', 'worker', '--port', '1234']);
        });

        $this->expectException(InvalidConfigurationException::class);

        $this->inProject($project, static function (): void {
            ConfigurationGuard::check(['vendor/bin/rector', '--xdebug', 'process', 'worker']);
        });
    }

    /** @param list<string> $weakenings */
    #[DataProvider('weakened')]
    #[TestDox('reports $_dataName')]
    public function testReports(string $configuration, array $weakenings): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->expectExceptionMessageIsOrContains(sprintf(
            "The Rector configuration is weaker than bluenostrum/plugin-rector's:\n - %s",
            implode("\n - ", $weakenings),
        ));

        $this->inProject($this->project($configuration), static function (): void {
            ConfigurationGuard::check(['vendor/bin/rector', 'process']);
        });
    }

    #[TestDox('reports every way the example rector.php weakens the preset')]
    public function testReportsWhatWeakensThePreset(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->expectExceptionMessageIsOrContains(self::REPORT);

        $this->inProject($this->project(self::WEAKENED), static function (): void {
            ConfigurationGuard::check(['vendor/bin/rector', 'process']);
        });
    }

    #[TestDox('refuses to check from a working directory that no longer exists')]
    public function testRequiresAWorkingDirectory(): void
    {
        $workingDirectory = getcwd();

        Assert::assertIsString($workingDirectory);

        $project = new TemporaryProject();

        mkdir($project->root . '/gone');
        chdir($project->root . '/gone');
        rmdir($project->root . '/gone');

        $this->expectException(InvalidConfigurationException::class);

        $this->expectExceptionMessageIsOrContains('ConfigurationGuard cannot resolve the directory Rector runs from.');

        try {
            ConfigurationGuard::check(['vendor/bin/rector', 'process']);
        } finally {
            chdir($workingDirectory);
        }
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function weakened(): iterable
    {
        yield 'skips of src/ and tests/ spelled with a dot, a double slash or a parent segment' => [
            "return Preset::for(__DIR__)->withSkip([__DIR__ . '/./src/*', __DIR__ . '//tests/../tests/*']);",
            [
                'withSkip() skips all of src: skip only the files or directories that need it.',
                'withSkip() skips all of tests: skip only the files or directories that need it.',
            ],
        ];

        yield 'skips that each leave part of src/ and together all of it' => [
            "return Preset::for(__DIR__)->withSkip([__DIR__ . '/src/A.php', __DIR__ . '/src/B.php',"
            . " __DIR__ . '/src/Health']);",
            ['withSkip() skips all of src: skip only the files or directories that need it.'],
        ];

        yield 'a rule skipped for all of tests/' => [
            <<<'PHP'
                use Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector;

                return Preset::for(__DIR__)->withSkip([IsNullToIdenticalNullRector::class => [__DIR__ . '/tests']]);
                PHP,
            [
                'withSkip() skips all of tests for 1 rules (among them'
                . ' Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector): skip each only for the files or directories'
                . ' that need it.',
            ],
        ];

        yield 'a rule left out of all of tests/ by a skip of every rule and its own skip together' => [
            <<<'PHP'
                use Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector;

                return Preset::for(__DIR__)->withSkip([
                    __DIR__ . '/tests/ATest.php',
                    IsNullToIdenticalNullRector::class => [__DIR__ . '/tests/BTest.php', __DIR__ . '/tests/CTest.php'],
                ]);
                PHP,
            [
                'withSkip() skips all of tests for 1 rules (among them'
                . ' Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector): skip each only for the files or directories'
                . ' that need it.',
            ],
        ];

        yield 'a directory the preset analyses besides src/ and tests/' => [
            "return Preset::for(__DIR__)->withSkip([__DIR__ . '/config']);",
            ['withSkip() skips all of config: skip only the files or directories that need it.'],
        ];

        yield 'a rule the preset runs with its defaults, configured' => [
            <<<'PHP'
                use Rector\TypeDeclaration\Rector\Property\TypedPropertyFromAssignsRector;

                return Preset::for(__DIR__)
                    ->withConfiguredRule(TypedPropertyFromAssignsRector::class, ['inline_public' => false]);
                PHP,
            [
                '1 rules are configured differently from bluenostrum/plugin-rector (among them'
                . ' Rector\TypeDeclaration\Rector\Property\TypedPropertyFromAssignsRector): remove the'
                . ' withConfiguredRule() overrides.',
            ],
        ];

        yield 'a newer PHP version than composer.json requires' => [
            <<<'PHP_WRAP'
            use Rector\ValueObject\PhpVersion;
            
            return Preset::for(__DIR__)->withPhpVersion(PhpVersion::PHP_86);
            PHP_WRAP,
            [
                'Parameter php_version_features is 80600, but bluenostrum/plugin-rector runs with 80500:'
                . ' remove the override.',
            ],
        ];
    }

    /** $text as its words, one space apart: Rector wraps its error block to the terminal. */
    private function words(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $text));
    }
}
