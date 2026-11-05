<?php

declare(strict_types=1);

namespace Bluenostrum\Rector;

use Bluenostrum\Composer\InvalidSettings;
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
 * cache read from its composer.json and layout, with the skips its composer.json sets under
 * extra.bluenostrum.rector. The package's rector.php returns it for the project Rector runs in;
 * no repository writes a rector.php of its own. configure() is the rules alone, for a consumer
 * that sets the rest. withPhpSets() is called here and Rector allows it once, so a consumer must
 * not call it again.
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
                instanceOf: true,
                earlyReturn: true,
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
     * The configuration of the repository at $root: configure()'s rules over the paths AutoloadPaths
     * reads from its composer.json, the root files, a cache under var/rector, and the skips of
     * exclude-from-classmap and extra.bluenostrum.rector, which Settings refuses when one would
     * leave a rule or every rule out of a whole analysed path.
     *
     * Rector reads the root files, the PHP version and the installed packages from its working
     * directory, so $root must be that directory; a run from anywhere else is refused rather than
     * configured from two projects.
     *
     * @throws InvalidSettings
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

        $paths = AutoloadPaths::at($resolvedRoot);

        return self::configure()
            ->withPaths($paths->paths())
            ->withRootFiles()
            ->withCache($resolvedRoot . '/var/rector')
            ->withSkip([...$paths->excluded(), ...Settings::of($paths)]);
    }
}
