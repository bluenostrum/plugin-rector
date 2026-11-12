<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests;

use Bluenostrum\Rector\AutoloadPaths;
use JsonException;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function sprintf;

#[CoversClass(AutoloadPaths::class)]
final class AutoloadPathsTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function provideRootExclusions(): iterable
    {
        yield 'empty' => [''];
        yield 'slash' => ['/'];
        yield 'parent' => ['src/../'];
    }

    #[TestDox('Absolute autoload paths are taken as they are')]
    public function testAbsolutePathsAreTakenAsTheyAre(): void
    {
        $project = new TemporaryProject();

        $elsewhere = new TemporaryProject();

        $elsewhere->write('shared/A.php');

        $project->composer(['autoload' => ['psr-4' => ['Shared\\' => $elsewhere->root . '/shared/']]]);

        Assert::assertSame([$elsewhere->root . '/shared'], AutoloadPaths::at($project->root)->paths());
    }

    #[TestDox('Dot segments are collapsed, so an entry is analysed once under the path it names')]
    public function testCollapsesDotSegments(): void
    {
        $project = new TemporaryProject();

        $project->composer(['autoload' => ['psr-4' => ['Acme\\' => ['src/../lib/', './lib//./']]]]);

        $project->write('lib/A.php');

        Assert::assertSame([$project->root . '/lib'], AutoloadPaths::at($project->root)->paths());
    }

    #[TestDox('Each autoload and autoload-dev entry and conventional directory is analysed once, only if it exists')]
    public function testDerivesEveryExistingEntryOnce(): void
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => [
                'psr-4' => ['Acme\\' => 'src/', 'Acme\\Lib\\' => ['./lib', 'src']],
                'psr-0' => ['Legacy_' => 'legacy\\'],
                'classmap' => ['generated/', 'missing/'],
                'files' => ['helpers.php'],
            ],
            'autoload-dev' => [
                'psr-4' => ['Acme\\Tests\\' => 'tests/'],
            ],
        ]);

        $files = [
            'src/A.php',
            'lib/B.php',
            'legacy/C.php',
            'generated/D.php',
            'helpers.php',
            'tests/ETest.php',
            'bin/console',
            'public/index.php',
        ];

        foreach ($files as $file) {
            $project->write($file);
        }

        Assert::assertSame(
            [
                $project->root . '/src',
                $project->root . '/lib',
                $project->root . '/legacy',
                $project->root . '/generated',
                $project->root . '/helpers.php',
                $project->root . '/tests',
                $project->root . '/bin',
                $project->root . '/public',
            ],
            AutoloadPaths::at($project->root)->paths(),
        );
    }

    #[TestDox('exclude-from-classmap entries become skips under the root, a leading slash included')]
    public function testExcludeFromClassmapEntriesAreExcluded(): void
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => [
                'psr-4' => ['Acme\\' => 'src/'],
                'exclude-from-classmap' => ['/src/Generated/', 'src/Legacy'],
            ],
        ]);

        $project->write('src/A.php');

        Assert::assertSame(
            [$project->root . '/src/Generated', $project->root . '/src/Legacy'],
            AutoloadPaths::at($project->root)->excluded(),
        );
    }

    #[TestDox('exclude-from-classmap entries of autoload-dev are skipped too')]
    public function testExcludesAutoloadDevEntries(): void
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/']],
            'autoload-dev' => [
                'psr-4' => ['Acme\\Tests\\' => 'tests/'],
                'exclude-from-classmap' => ['tests/Fixture/'],
            ],
        ]);

        $project->write('src/A.php');

        Assert::assertSame([$project->root . '/tests/Fixture'], AutoloadPaths::at($project->root)->excluded());
    }

    #[TestDox('exclude-from-classmap entries naming one directory are skipped once')]
    public function testExcludesEachDirectoryOnce(): void
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => [
                'psr-4' => ['Acme\\' => 'src/'],
                'exclude-from-classmap' => ['src/Generated', './src/Generated/', 'src/Legacy'],
            ],
        ]);

        $project->write('src/A.php');

        Assert::assertSame(
            [$project->root . '/src/Generated', $project->root . '/src/Legacy'],
            AutoloadPaths::at($project->root)->excluded(),
        );
    }

    #[TestDox('Entries of an unexpected shape are ignored, not fatal')]
    public function testIgnoresEntriesOfAnUnexpectedShape(): void
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => [
                'psr-4' => ['Acme\\' => ['dir' => 'src/', 'bad' => 42]],
                'classmap' => ['other' => null, 'key' => 'lib/'],
                'files' => 'not-a-list',
            ],
        ]);

        $project->write('src/A.php');

        $project->write('lib/B.php');

        Assert::assertSame(
            [$project->root . '/src', $project->root . '/lib'],
            AutoloadPaths::at($project->root)->paths(),
        );
    }

    #[TestDox('A relative entry leaving the root sideways is kept under the directories it climbs')]
    public function testKeepsAnEntryLeavingTheRootSideways(): void
    {
        $workspace = new TemporaryProject();

        $workspace->write('app/composer.json', '{"autoload": {"psr-4": {"Shared\\\\": "../shared/"}}}');

        $workspace->write('shared/A.php');

        Assert::assertSame(
            [$workspace->root . '/app/../shared'],
            AutoloadPaths::at($workspace->root . '/app')->paths(),
        );
    }

    #[TestDox('The paths relative to the root keep one outside it absolute, a sibling sharing its name included')]
    public function testKeepsAPathOutsideTheRootAbsolute(): void
    {
        $workspace = new TemporaryProject();

        $workspace->write(
            'app/composer.json',
            sprintf(
                '{"autoload": {"psr-4": {"Acme\\\\": "src/", "Shared\\\\": "%1$s/shared/",'
                . ' "Sibling\\\\": "%1$s/app-shared/"}}}',
                $workspace->root,
            ),
        );

        $workspace->write('app/src/A.php');

        $workspace->write('shared/B.php');

        $workspace->write('app-shared/C.php');

        Assert::assertSame(
            ['src', $workspace->root . '/shared', $workspace->root . '/app-shared'],
            AutoloadPaths::at($workspace->root . '/app')->relativePaths(),
        );
    }

    #[TestDox('An entry in the vendor directory, configured or vendor/, is left out; a directory named alike is kept')]
    public function testLeavesTheVendorDirectoryOut(): void
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => [
                'psr-4' => ['Acme\\' => 'src/', 'Acme\\Vendored\\' => 'vendor-patches/'],
                'classmap' => ['vendor'],
            ],
            'autoload-dev' => ['files' => ['vendor/acme/tool/autoload.php', 'libraries/acme/tool/bootstrap.php']],
        ]);

        $project->write('src/A.php');

        $project->write('vendor-patches/B.php');

        $project->write('vendor/acme/tool/autoload.php');

        $project->write('libraries/acme/tool/bootstrap.php');

        Assert::assertSame(
            [
                $project->root . '/src',
                $project->root . '/vendor-patches',
                $project->root . '/libraries/acme/tool/bootstrap.php',
            ],
            AutoloadPaths::at($project->root)->paths(),
        );

        $project->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/']],
            'autoload-dev' => ['files' => ['vendor/acme/tool/autoload.php', 'libraries/acme/tool/bootstrap.php']],
            'config' => ['vendor-dir' => 'libraries'],
        ]);

        Assert::assertSame(
            [$project->root . '/src', $project->root . '/vendor/acme/tool/autoload.php'],
            AutoloadPaths::at($project->root)->paths(),
        );
    }

    #[TestDox('An entry climbing above the project root is refused, however it gets there')]
    public function testRefusesAnEntryAboveTheRoot(): void
    {
        $project = new TemporaryProject();

        $project->composer(['autoload' => ['psr-4' => ['Acme\\' => 'src/../..']]]);

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessageIsOrContains(sprintf(
            '%s/composer.json maps "src/../..", the project root or a directory above it, which would make '
            . 'Rector analyse vendor/; map the directories that hold the code.',
            $project->root,
        ));

        AutoloadPaths::at($project->root);
    }

    #[TestDox('An entry mapping the project root is refused, as Rector would analyse vendor/ with it')]
    public function testRefusesAnEntryMappingTheRoot(): void
    {
        $project = new TemporaryProject();

        $project->composer(['autoload' => ['psr-0' => ['' => './']]]);

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessageIsOrContains(sprintf(
            '%s/composer.json maps "./", the project root or a directory above it, which would make '
            . 'Rector analyse vendor/; map the directories that hold the code.',
            $project->root,
        ));

        AutoloadPaths::at($project->root);
    }

    #[DataProvider('provideRootExclusions')]
    #[TestDox('An exclude-from-classmap entry naming the project root is refused, as it would skip everything')]
    public function testRefusesAnExclusionOfTheRoot(string $pattern): void
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => [
                'psr-4' => ['Acme\\' => 'src/'],
                'exclude-from-classmap' => [$pattern],
            ],
        ]);

        $project->write('src/A.php');

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessageIsOrContains(sprintf(
            '%s/composer.json excludes "%s", the project root or a directory above it, from the classmap',
            $project->root,
            $pattern,
        ));

        AutoloadPaths::at($project->root);
    }

    #[TestDox('A composer.json that is not valid JSON is refused, naming the file and keeping the cause')]
    public function testRefusesInvalidJson(): void
    {
        $project = new TemporaryProject();

        $project->write('composer.json', '{');

        try {
            AutoloadPaths::at($project->root);

            Assert::fail('No exception was thrown.');
        } catch (RuntimeException $runtimeException) {
            Assert::assertSame(
                sprintf('%s/composer.json is not valid JSON.', $project->root),
                $runtimeException->getMessage(),
            );

            Assert::assertInstanceOf(JsonException::class, $runtimeException->getPrevious());
        }
    }

    #[TestDox('A composer.json that is not a JSON object is refused')]
    public function testRefusesNonObjectJson(): void
    {
        $project = new TemporaryProject();

        $project->write('composer.json', '"text"');

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessageIsOrContains(sprintf('%s/composer.json is not a JSON object.', $project->root));

        AutoloadPaths::at($project->root);
    }

    #[TestDox('An absolute entry of the filesystem root is refused like a relative one of the project root')]
    public function testRefusesTheFilesystemRoot(): void
    {
        $project = new TemporaryProject();

        $project->composer(['autoload' => ['classmap' => ['/']]]);

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessageIsOrContains(sprintf(
            '%s/composer.json maps "/", the project root or a directory above it, which would make '
            . 'Rector analyse vendor/; map the directories that hold the code.',
            $project->root,
        ));

        AutoloadPaths::at($project->root);
    }

    #[TestDox('A project without a readable composer.json is refused')]
    public function testRequiresAComposerJson(): void
    {
        $project = new TemporaryProject();

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessageIsOrContains(sprintf(
            'No readable composer.json in %s to read the paths from.',
            $project->root,
        ));

        AutoloadPaths::at($project->root);
    }

    #[TestDox('A project whose autoload paths all are missing is refused, as Rector would have nothing to analyse')]
    public function testRequiresAnExistingPath(): void
    {
        $project = new TemporaryProject();

        $project->composer(['autoload' => ['psr-4' => ['Acme\\' => 'src/']]]);

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessageIsOrContains(sprintf(
            '%s/composer.json declares no autoload path that exists, so Rector has nothing to analyse.',
            $project->root,
        ));

        AutoloadPaths::at($project->root);
    }
}
