<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests;

use Bluenostrum\Rector\Preset;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Rector\Config\RectorConfig;
use Rector\Configuration\Option;
use Rector\Configuration\Parameter\SimpleParameterProvider;
use Rector\PHPUnit\CodeQuality\Rector\ClassMethod\NoSetupWithParentCallOverrideRector;
use RuntimeException;

use function chdir;
use function getcwd;
use function sprintf;

#[CoversClass(Preset::class)]
final class PresetTest extends TestCase
{
    /**
     * Rector keeps an applied configuration in static state it never resets, so applying one in
     * the shared process would leak paths, skips and the cache directory into the rule tests; the
     * separate process also leaves the working directory of the others alone. The empty
     * installed.json stands in for the packages withComposerBased() reads.
     */
    #[RunInSeparateProcess]
    #[TestDox('for() applies the project paths, the root files and the cache, and keeps the shared skips')]
    public function testForAppliesTheProjectConfiguration(): void
    {
        $project = new TemporaryProject();
        $project->composer([
            'autoload' => [
                'psr-4' => ['Acme\\' => 'src/'],
                'exclude-from-classmap' => ['src/Generated'],
            ],
        ]);
        $project->write('src/A.php');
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
            'Preset::for() configures %s, but Rector runs from %s',
            $project->root,
            $workingDirectory,
        ));

        Preset::for($project->root);
    }
}
