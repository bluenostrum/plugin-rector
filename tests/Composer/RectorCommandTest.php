<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests\Composer;

use Bluenostrum\Rector\Composer\RectorCommand;
use Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector;
use Bluenostrum\Rector\Tests\TemporaryProject;
use Composer\Console\Application;
use Composer\Factory;
use Composer\IO\BufferIO;
use Composer\Util\Platform;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

use function chdir;
use function dirname;
use function file_get_contents;
use function getcwd;
use function preg_replace;
use function sprintf;
use function symlink;
use function trim;

use const PHP_BINARY;

/**
 * Each test lays a project out the way a consumer installs the package, borrowing this
 * repository's vendor/bin and autoloader, and runs the command in this process from its root, as
 * "composer rector" runs it, and Rector with it in a child process.
 */
#[CoversClass(RectorCommand::class)]
final class RectorCommandTest extends TestCase
{
    private const string LEGACY = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Acme;\n\nfinal class A\n{\n"
        . "    public function isNothing(mixed \$value): bool\n    {\n        return is_null(\$value);\n    }\n}\n";

    private const string REWRITTEN = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Acme;\n\nfinal class A\n{\n"
        . "    public function isNothing(mixed \$value): bool\n    {\n        return \$value === null;\n    }\n}\n";

    /**
     * Rector on the configuration the package ships, from the project's bin directory, as the
     * command runs it before its dry-run option.
     *
     * @return non-empty-list<string>
     */
    private function command(TemporaryProject $project): array
    {
        return [
            PHP_BINARY,
            $project->root . '/vendor/bin/rector',
            'process',
            '--config',
            dirname(__DIR__, 2) . '/src/Composer/../../config/rector.php',
        ];
    }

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

    /**
     * Runs the command from the project's root in this process, as Composer would with the plugin
     * installed, Rector's output captured, and XDEBUG_MODE restored after it; the run starts with
     * XDEBUG_MODE=develop, so a test sees the command turn it off.
     *
     * @param array<string, true> $options
     */
    private function rector(TemporaryProject $project, array $options = []): Ran
    {
        $executor = new CapturingExecutor();

        $command = new RectorCommand($executor);

        $io = new BufferIO();

        $command->setApplication(new Application());

        $command->setIO($io);

        $command->setComposer(Factory::create($io, $project->root . '/composer.json', true, true));

        $directory = getcwd();

        $mode = Platform::getEnv('XDEBUG_MODE');

        Platform::putEnv('XDEBUG_MODE', 'develop');

        chdir($project->root);

        try {
            $status = new CommandTester($command)->execute($options);
        } finally {
            chdir($directory === false ? '/' : $directory);

            $mode === false ? Platform::clearEnv('XDEBUG_MODE') : Platform::putEnv('XDEBUG_MODE', $mode);
        }

        return new Ran($status, $executor->commands, $executor->xdebugMode, $executor->output, $io->getOutput());
    }

    #[TestDox('reports the files the preset would change, and changes none')]
    public function testDryRunReportsTheChanges(): void
    {
        $project = $this->project();

        $ran = $this->rector($project);

        Assert::assertSame(2, $ran->status, $ran->rector . $ran->messages);

        Assert::assertSame([[...$this->command($project), '--dry-run']], $ran->commands);

        Assert::assertSame('off', $ran->xdebugMode);

        Assert::assertStringContainsString('IsNullToIdenticalNullRector', $ran->rector);

        Assert::assertSame(self::LEGACY, file_get_contents($project->root . '/src/A.php'));
    }

    #[TestDox('rewrites the files with --fix')]
    public function testFixRewritesTheFiles(): void
    {
        $project = $this->project();

        $ran = $this->rector($project, ['--fix' => true]);

        Assert::assertSame(0, $ran->status, $ran->rector . $ran->messages);

        Assert::assertSame([$this->command($project)], $ran->commands);

        Assert::assertSame('off', $ran->xdebugMode);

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

        $ran = $this->rector($project);

        Assert::assertSame(0, $ran->status, $ran->rector . $ran->messages);
    }

    #[TestDox('fails without running Rector when the settings would weaken the preset')]
    public function testRefusesWeakenedSettings(): void
    {
        $project = $this->project(['skip' => [['paths' => ['src'], 'reason' => 'All of it.']]]);

        $ran = $this->rector($project, ['--fix' => true]);

        Assert::assertSame(1, $ran->status);

        Assert::assertStringContainsString(
            '[ERROR] ' . $project->root . '/composer.json weakens the Rector configuration: - extra.bluenostrum.rector'
            . '.skip[0].paths holds "src", which covers all of src/: name the files or directories inside it that need'
            . ' the skip.',
            trim((string) preg_replace('/\s+/', ' ', $ran->rector)),
        );

        Assert::assertSame(self::LEGACY, file_get_contents($project->root . '/src/A.php'));
    }

    #[TestDox('fails naming the missing executable when Rector is not installed')]
    public function testRequiresRectorInstalled(): void
    {
        $project = $this->project(rectorInstalled: false);

        $ran = $this->rector($project);

        Assert::assertSame(1, $ran->status);

        Assert::assertSame($project->root . "/vendor/bin/rector is missing: run composer install.\n", $ran->messages);

        Assert::assertSame([], $ran->commands);
    }
}
