<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests\Composer;

use Composer\Util\Platform;
use Composer\Util\ProcessExecutor;
use Override;

use function is_string;

/**
 * Runs what the command hands executeTty() without a terminal, keeping the command, XDEBUG_MODE as
 * it ran, and its standard output and error, so a test running the command in process reads what
 * Rector printed.
 */
final class CapturingExecutor extends ProcessExecutor
{
    /** @var list<string|non-empty-list<string>> */
    public array $commands = [];

    public string $output = '';

    public string|false $xdebugMode = false;

    /** @param string|non-empty-list<string> $command */
    #[Override]
    public function executeTty($command, string|null $cwd = null): int
    {
        $this->commands[] = $command;

        $this->xdebugMode = Platform::getEnv('XDEBUG_MODE');

        $output = '';

        $status = $this->execute($command, $output, $cwd);

        $this->output .= (is_string($output) ? $output : '') . $this->getErrorOutput();

        return $status;
    }
}
