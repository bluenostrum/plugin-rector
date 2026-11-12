<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Composer;

use Composer\Command\BaseCommand;
use Composer\Util\Platform;
use Composer\Util\ProcessExecutor;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function is_file;
use function is_string;
use function sprintf;

use const PHP_BINARY;

/**
 * composer rector: Rector on the shared preset over the project, as a dry run that fails when a
 * file would change, or with --fix rewriting the files. The command line is the package's: the
 * project adds nothing to it, so nothing narrows the run; what a project skips goes under
 * extra.bluenostrum.rector in its composer.json.
 */
#[AsCommand(
    name: 'rector',
    description: 'Runs Rector on the shared bluenostrum preset; a dry run unless --fix',
)]
final class RectorCommand extends BaseCommand
{
    /** The configuration the package ships, which reads the project's skips from its composer.json. */
    private const string CONFIG = __DIR__ . '/../../config/rector.php';

    /** @param ProcessExecutor|null $executor What runs Rector; Composer's own, writing to the IO, when null. */
    public function __construct(private readonly ProcessExecutor|null $executor = null)
    {
        parent::__construct();
    }

    /** The Rector executable under Composer's bin directory. */
    private function binary(mixed $binDir): string
    {
        return (is_string($binDir) ? $binDir : 'vendor/bin') . '/rector';
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addOption('fix', null, InputOption::VALUE_NONE, 'Rewrite the files instead of reporting the diff');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rector = $this->binary($this->requireComposer()->getConfig()->get('bin-dir'));

        if (! is_file($rector)) {
            $this->getIO()->writeError(sprintf('<error>%s is missing: run composer install.</error>', $rector));

            return Command::FAILURE;
        }

        Platform::putEnv('XDEBUG_MODE', 'off');

        $command = [PHP_BINARY, $rector, 'process', '--config', self::CONFIG];

        if ($input->getOption('fix') !== true) {
            $command[] = '--dry-run';
        }

        return ($this->executor ?? new ProcessExecutor($this->getIO()))->executeTty($command);
    }
}
