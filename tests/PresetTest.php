<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests;

use Bluenostrum\Composer\InvalidSettings;
use Bluenostrum\Rector\Preset;
use Bluenostrum\Rector\Rule\AddDollarEndOnlyModifierRector;
use Bluenostrum\Rector\Rule\AddForwardedSensitiveParameterRector;
use Bluenostrum\Rector\Rule\AddInheritedSensitiveParameterRector;
use Bluenostrum\Rector\Rule\CastFunctionToCastRector;
use Bluenostrum\Rector\Rule\InheritedAssertCallToAssertRector;
use Bluenostrum\Rector\Rule\InterpolatedStringToSprintfRector;
use Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Rector\Config\RectorConfig;
use Rector\Configuration\Option;
use Rector\Configuration\Parameter\SimpleParameterProvider;
use Rector\DependencyInjection\LazyContainerFactory;
use Rector\Doctrine\Set\DoctrineSetList;
use Rector\PHPUnit\CodeQuality\Rector\Class_\PreferPHPUnitThisCallRector;
use Rector\PHPUnit\CodeQuality\Rector\ClassMethod\NoSetupWithParentCallOverrideRector;
use Rector\PHPUnit\Set\PHPUnitSetList;
use Rector\Set\ValueObject\SetList;
use Rector\Skipper\Skipper\PathSkipper;
use Rector\Symfony\Set\SymfonySetList;
use Rector\Symfony\Symfony40\Rector\MethodCall\ContainerBuilderCompileEnvArgumentRector;
use RuntimeException;

use function array_diff;
use function array_values;
use function chdir;
use function getcwd;
use function sprintf;

#[CoversClass(Preset::class)]
final class PresetTest extends TestCase
{
    private const array RULES = [
        AddDollarEndOnlyModifierRector::class,
        AddForwardedSensitiveParameterRector::class,
        AddInheritedSensitiveParameterRector::class,
        CastFunctionToCastRector::class,
        InheritedAssertCallToAssertRector::class,
        InterpolatedStringToSprintfRector::class,
        IsNullToIdenticalNullRector::class,
    ];

    private const array SETS = [
        DoctrineSetList::COMPOSER_BASED,
        PHPUnitSetList::COMPOSER_BASED,
        SymfonySetList::COMPOSER_BASED,
        SymfonySetList::ANNOTATIONS_TO_ATTRIBUTES,
        DoctrineSetList::ANNOTATIONS_TO_ATTRIBUTES,
        PHPUnitSetList::ANNOTATIONS_TO_ATTRIBUTES,
        SetList::DEAD_CODE,
        SetList::CODE_QUALITY,
        SetList::CODING_STYLE,
        SetList::TYPE_DECLARATION,
        SetList::PRIVATIZATION,
        PHPUnitSetList::PHPUNIT_CODE_QUALITY,
        PHPUnitSetList::PHPUNIT_NARROW_ASSERTS,
        PHPUnitSetList::PHPUNIT_MOCK_TO_STUB,
        DoctrineSetList::DOCTRINE_CODE_QUALITY,
        SymfonySetList::SYMFONY_CODE_QUALITY,
    ];

    private const array SKIPS = [
        NoSetupWithParentCallOverrideRector::class,
        PreferPHPUnitThisCallRector::class,
        ContainerBuilderCompileEnvArgumentRector::class,
    ];

    /**
     * @param list<string> $expected
     * @param array<mixed> $applied
     *
     * @return list<string> the entries of $expected that $applied lacks
     */
    private function missing(array $expected, array $applied): array
    {
        Assert::assertContainsOnlyString($applied);

        return array_values(array_diff($expected, $applied));
    }

    /** Applied in a separate process for the reason testForAppliesTheProjectConfiguration() gives. */
    #[RunInSeparateProcess]
    #[TestDox('configure() applies the shared sets, the custom rules and the shared skips, and no guard')]
    public function testConfigureAppliesTheSharedConfiguration(): void
    {
        Preset::configure()(new RectorConfig());

        Assert::assertSame([], SimpleParameterProvider::provideArrayParameter(Option::BOOTSTRAP_FILES));

        Assert::assertSame(
            [],
            $this->missing(self::SETS, SimpleParameterProvider::provideArrayParameter(Option::REGISTERED_RECTOR_SETS)),
        );

        Assert::assertSame(
            [],
            $this->missing(
                self::RULES,
                SimpleParameterProvider::provideArrayParameter(Option::ROOT_STANDALONE_REGISTERED_RULES),
            ),
        );

        Assert::assertSame(
            [],
            $this->missing(self::SKIPS, SimpleParameterProvider::provideArrayParameter(Option::SKIP)),
        );
    }

    /**
     * Rector keeps an applied configuration in static state it never resets, so applying one in
     * the shared process would leak paths, skips and the cache directory into the rule tests; the
     * separate process also leaves the working directory of the others alone. The empty
     * installed.json stands in for the packages withComposerBased() reads.
     */
    #[RunInSeparateProcess]
    #[TestDox('for() applies the paths, root files, cache, composer.json skips and exclusions, and the shared skips')]
    public function testForAppliesTheProjectConfiguration(): void
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => [
                'psr-4' => ['Acme\\' => 'src/'],
                'exclude-from-classmap' => ['src/Generated'],
            ],
            'extra' => [
                'bluenostrum' => [
                    'exclude' => [['paths' => ['src/*/Fixture'], 'reason' => 'Fixtures.']],
                    'rector' => [
                        'skip' => [
                            ['paths' => ['src/Legacy'], 'reason' => 'Generated.'],
                            [
                                'rules' => [IsNullToIdenticalNullRector::class],
                                'paths' => ['src/A.php'],
                                'reason' => 'Kept.',
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $project->write('src/A.php');

        $project->write('src/Legacy/B.php');

        $project->write('src/Rule/Fixture/a.php.inc');

        $project->write('rector.php');

        $project->write('vendor/composer/installed.json', '{"packages": []}');

        chdir($project->root);
        Preset::for($project->root)(new RectorConfig());

        Assert::assertSame(
            [$project->root . '/src', $project->root . '/rector.php'],
            SimpleParameterProvider::provideArrayParameter(Option::PATHS),
        );

        Assert::assertSame(
            $project->root . '/var/rector',
            SimpleParameterProvider::provideStringParameter(Option::CACHE_DIR),
        );

        $skip = SimpleParameterProvider::provideArrayParameter(Option::SKIP);

        Assert::assertContains(NoSetupWithParentCallOverrideRector::class, $skip);

        Assert::assertContains($project->root . '/src/Generated', $skip);

        Assert::assertContains($project->root . '/src/Legacy', $skip);

        Assert::assertContains($project->root . '/src/Rule/Fixture/*', $skip);

        Assert::assertSame([$project->root . '/src/A.php'], $skip[IsNullToIdenticalNullRector::class] ?? null);

        Assert::assertSame([], SimpleParameterProvider::provideArrayParameter(Option::BOOTSTRAP_FILES));
    }

    #[RunInSeparateProcess]
    #[TestDox('for() refuses settings that would weaken the preset, naming every problem')]
    public function testForRefusesWeakenedSettings(): void
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/']],
            'extra' => ['bluenostrum' => ['rector' => ['skip' => [['paths' => ['src']]]]]],
        ]);

        $project->write('src/A.php');

        chdir($project->root);

        $this->expectException(InvalidSettings::class);

        $this->expectExceptionMessageIsOrContains(
            $project->root . "/composer.json weakens the Rector configuration:\n"
            . '- extra.bluenostrum.rector.skip[0].paths holds "src", which covers all of src/: name the files or'
            . " directories inside it that need the skip.\n"
            . '- extra.bluenostrum.rector.skip[0].reason must say why Rector cannot change the code there: no skip'
            . ' goes without one.',
        );

        Preset::for($project->root);
    }

    #[TestDox('for() refuses a root that does not exist, naming it rather than the working directory')]
    public function testForRequiresAnExistingRoot(): void
    {
        $project = new TemporaryProject();

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessageIsOrContains(sprintf(
            'Preset::for() configures %s/missing, which does not exist.',
            $project->root,
        ));

        Preset::for($project->root . '/missing');
    }

    #[TestDox('for() refuses to configure a project Rector does not run from')]
    public function testForRequiresRectorToRunFromTheRoot(): void
    {
        $project = new TemporaryProject();

        $project->composer(['autoload' => ['psr-4' => ['Acme\\' => 'src/']]]);

        $workingDirectory = getcwd();

        Assert::assertIsString($workingDirectory);

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessageIsOrContains(sprintf(
            'Preset::for() configures %s, but Rector runs from %s and reads the root files, PHP version and '
            . 'packages from there; run it from the project root.',
            $project->root,
            $workingDirectory,
        ));

        Preset::for($project->root);
    }

    /**
     * Through Rector's own path skipper, in a separate process for the reason
     * testForAppliesTheProjectConfiguration() gives: an excluded directory skips every file under
     * it, one written after the configuration included, and no sibling that only starts with its
     * name.
     */
    #[RunInSeparateProcess]
    #[TestDox('for() skips an excluded directory whole, later files included, and stops at its boundary')]
    public function testForSkipsAnExcludedDirectoryAtItsBoundary(): void
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/']],
            'autoload-dev' => ['psr-4' => ['Acme\\Tests\\' => 'tests/']],
            'extra' => ['bluenostrum' => ['exclude' => [['paths' => ['tests/Fixture'], 'reason' => 'Fixtures.']]]],
        ]);

        foreach (['src/A.php', 'tests/Fixture/a.php', 'tests/FixtureTest.php', 'tests/Fixtures/b.php'] as $file) {
            $project->write($file);
        }

        $project->write('vendor/composer/installed.json', '{"packages": []}');

        chdir($project->root);

        $rectorConfig = new LazyContainerFactory()->create();

        Preset::for($project->root)($rectorConfig);

        $project->write('tests/Fixture/Later/c.php');

        $pathSkipper = $rectorConfig->make(PathSkipper::class);

        foreach (['tests/Fixture/a.php', 'tests/Fixture/Later/c.php'] as $file) {
            Assert::assertNotNull($pathSkipper->matchSkippedPath($project->root . '/' . $file), $file);
        }

        foreach (['tests/FixtureTest.php', 'tests/Fixtures/b.php', 'src/A.php'] as $file) {
            Assert::assertNull($pathSkipper->matchSkippedPath($project->root . '/' . $file), $file);
        }
    }
}
