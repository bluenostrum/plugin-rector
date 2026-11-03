<?php

declare(strict_types=1);

namespace Bluenostrum\Rector;

use Bluenostrum\Rector\Rule\AddDollarEndOnlyModifierRector;
use Bluenostrum\Rector\Rule\AddForwardedSensitiveParameterRector;
use Bluenostrum\Rector\Rule\AddInheritedSensitiveParameterRector;
use Bluenostrum\Rector\Rule\CastFunctionToCastRector;
use Bluenostrum\Rector\Rule\InheritedAssertCallToAssertRector;
use Bluenostrum\Rector\Rule\InterpolatedStringToSprintfRector;
use Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector;
use Rector\Config\RectorConfig;
use Rector\Configuration\RectorConfigBuilder;
use Rector\PHPUnit\CodeQuality\Rector\Class_\PreferPHPUnitThisCallRector;
use Rector\PHPUnit\CodeQuality\Rector\ClassMethod\NoSetupWithParentCallOverrideRector;
use Rector\Symfony\Symfony40\Rector\MethodCall\ContainerBuilderCompileEnvArgumentRector;
use RuntimeException;

use function getcwd;
use function realpath;
use function sprintf;

/**
 * The Rector configuration every bluenostrum repository shares.
 *
 * for() is the whole configuration of a repository: the rules, and the paths, root files and
 * cache read from its composer.json and layout, so a rector.php adds only the skips that are its
 * own. configure() is the rules alone, for a consumer that sets the rest.
 * withPhpSets() is called here and Rector allows it once, so a consumer must not call it again.
 */
final class Preset
{
    /** The rules skipped everywhere for every repository. */
    private const array SKIPS = [
        NoSetupWithParentCallOverrideRector::class,
        PreferPHPUnitThisCallRector::class,
        ContainerBuilderCompileEnvArgumentRector::class,
    ];

    public static function configure(): RectorConfigBuilder
    {
        return RectorConfig::configure()
            ->withPhpSets()
            ->withComposerBased(
                doctrine: true,
                phpunit: true,
                symfony: true,
            )
            ->withAttributesSets(
                symfony: true,
                doctrine: true,
                phpunit: true,
            )
            ->withPreparedSets(
                deadCode: true,
                codeQuality: true,
                codingStyle: true,
                typeDeclarations: true,
                privatization: true,
                phpunitCodeQuality: true,
                phpunitNarrowAsserts: true,
                phpunitMockToStub: true,
                doctrineCodeQuality: true,
                symfonyCodeQuality: true,
            )
            ->withRules([
                AddDollarEndOnlyModifierRector::class,
                AddForwardedSensitiveParameterRector::class,
                AddInheritedSensitiveParameterRector::class,
                CastFunctionToCastRector::class,
                InheritedAssertCallToAssertRector::class,
                InterpolatedStringToSprintfRector::class,
                IsNullToIdenticalNullRector::class,
            ])
            ->withSkip(self::SKIPS);
    }

    /**
     * The configuration of the repository at $root: configure()'s rules over the paths
     * ProjectPaths reads from its composer.json, the root files, and a cache under var/rector;
     * exclude-from-classmap entries are skipped. Fixtures are the repository's own to skip.
     *
     * Rector reads the root files, the PHP version and the installed packages from its working
     * directory, so $root must be that directory; a run from anywhere else is refused rather than
     * configured from two projects. withPaths() replaces the path list and the root files with it,
     * so a consumer must not call it on the result; withSkip() adds to the skips. ConfigurationGuard,
     * a bootstrap file, fails Rector when rector.php weakens the result.
     */
    public static function for(string $root): RectorConfigBuilder
    {
        $resolvedRoot = realpath($root);

        if ($resolvedRoot === false) {
            throw new RuntimeException(sprintf('Preset::for() configures %s, which does not exist.', $root));
        }

        $workingDirectory = getcwd();

        if ($workingDirectory === false || realpath($workingDirectory) !== $resolvedRoot) {
            throw new RuntimeException(sprintf(
                'Preset::for() configures %s, but Rector runs from %s and reads the root files, PHP version '
                . 'and packages from there; run it from the project root.',
                $root,
                $workingDirectory === false ? 'an unknown directory' : $workingDirectory,
            ));
        }

        $paths = ProjectPaths::of($root);

        return self::configure()
            ->withPaths($paths->paths())
            ->withRootFiles()
            ->withCache($root . '/var/rector')
            ->withSkip($paths->excluded())
            ->withBootstrapFiles([__DIR__ . '/../bootstrap.php']);
    }
}
