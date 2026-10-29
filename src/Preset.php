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

/**
 * The Rector configuration every bluenostrum repository shares.
 *
 * It sets the rules and leaves the paths to the consumer: withPaths() replaces the path list, so
 * a consumer calls withPaths(), then withRootFiles() and withCache(), on the returned builder.
 * withPhpSets() is called here and Rector allows it once, so a consumer must not call it again.
 */
final class Preset
{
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
            ->withSkip([
                NoSetupWithParentCallOverrideRector::class,
                PreferPHPUnitThisCallRector::class,
                ContainerBuilderCompileEnvArgumentRector::class,
            ]);
    }
}
