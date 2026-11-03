<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests\Composer;

use Bluenostrum\Rector\Composer\RectorCommand;
use Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector;
use Bluenostrum\Rector\Tests\TemporaryProject;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

use function dirname;
use function file_get_contents;
use function preg_replace;
use function sprintf;
use function symlink;
use function trim;

use const PHP_BINARY;

/**
 * Each test lays a project out the way a consumer installs the package, borrowing this
 * repository's vendor/bin and autoloader, and runs the command from its root through
 * tests/Composer/run.php, as "composer rector" runs it.
 */
#[CoversClass(RectorCommand::class)]
final class RectorCommandTest extends TestCase
{
    private const string LEGACY = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Acme;\n\nfinal class A\n{\n"
        . "    public function isNothing(mixed \$value): bool\n    {\n        return is_null(\$value);\n    }\n}\n";

    private const string REWRITTEN = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Acme;\n\nfinal class A\n{\n"
        . "    public function isNothing(mixed \$value): bool\n    {\n        return \$value === null;\n    }\n}\n";

    /**
     * A project with one class is_null() leaves legacy, Rector installed as a consumer has it.
     *
     * @param array<string, mixed> $settings extra.bluenostrum.rector
     */
    private function project(array $settings = [], bool $rectorInstalled = true): TemporaryProject
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/']],
            'extra' => ['bluenostrum' => ['rector' => $settings]],
        ]);

        $project->write('src/A.php', self::LEGACY);

        $project->write('vendor/composer/installed.json', '{"packages": []}');

        $repository = dirname(__DIR__, 2);

        $project->write(
            'vendor/autoload.php',
            sprintf("<?php\n\nreturn require '%s/vendor/autoload.php';\n", $repository),
        );

        if ($rectorInstalled) {
            symlink($repository . '/vendor/bin', $project->root . '/vendor/bin');
        }

        return $project;
    }

    /** @param list<string> $arguments */
    private function rector(TemporaryProject $project, array $arguments): Process
    {
        $process = new Process(
            [PHP_BINARY, __DIR__ . '/run.php', 'rector', '--no-ansi', ...$arguments],
            $project->root,
            ['COMPOSER' => false, 'XDEBUG_MODE' => 'off'],
        );

        $process->run();

        return $process;
    }

    #[TestDox('reports the files the preset would change, and changes none')]
    public function testDryRunReportsTheChanges(): void
    {
        $project = $this->project();

        $process = $this->rector($project, []);

        Assert::assertSame(2, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        Assert::assertStringContainsString('IsNullToIdenticalNullRector', $process->getOutput());

        Assert::assertSame(self::LEGACY, file_get_contents($project->root . '/src/A.php'));
    }

    #[TestDox('rewrites the files with --fix')]
    public function testFixRewritesTheFiles(): void
    {
        $project = $this->project();

        $process = $this->rector($project, ['--fix']);

        Assert::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        Assert::assertSame(self::REWRITTEN, file_get_contents($project->root . '/src/A.php'));
    }

    #[TestDox('passes a project whose settings skip the rule for the file')]
    public function testPassesWhenTheSettingsSkipTheRule(): void
    {
        $project = $this->project([
            'skip' => [
                [
                    'rules' => [IsNullToIdenticalNullRector::class],
                    'paths' => ['src/A.php'],
                    'reason' => 'Kept for the test.',
                ],
            ],
        ]);

        $process = $this->rector($project, []);

        Assert::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
    }

    #[TestDox('fails without running Rector when the settings would weaken the preset')]
    public function testRefusesWeakenedSettings(): void
    {
        $project = $this->project(['skip' => [['paths' => ['src'], 'reason' => 'All of it.']]]);

        $process = $this->rector($project, ['--fix']);

        Assert::assertSame(1, $process->getExitCode());

        Assert::assertStringContainsString(
            '[ERROR] ' . $project->root . '/composer.json weakens the Rector configuration: - extra.bluenostrum.rector'
            . '.skip[0].paths holds "src", which covers all of src/: name the files or directories inside it that need'
            . ' the skip.',
            trim((string) preg_replace('/\s+/', ' ', $process->getOutput() . $process->getErrorOutput())),
        );

        Assert::assertSame(self::LEGACY, file_get_contents($project->root . '/src/A.php'));
    }

    #[TestDox('fails naming the missing executable when Rector is not installed')]
    public function testRequiresRectorInstalled(): void
    {
        $project = $this->project(rectorInstalled: false);

        $process = $this->rector($project, []);

        Assert::assertSame(1, $process->getExitCode());

        Assert::assertStringContainsString(
            'vendor/bin/rector is missing: run composer install.',
            $process->getErrorOutput(),
        );
    }
}
