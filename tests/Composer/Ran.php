<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests\Composer;

/**
 * What a command run in process left: its status, the commands it ran with XDEBUG_MODE as they
 * ran, Rector's output, and what the command wrote.
 */
final readonly class Ran
{
    /** @param list<string|non-empty-list<string>> $commands */
    public function __construct(
        public int $status,
        public array $commands,
        public string|false $xdebugMode,
        public string $rector,
        public string $messages,
    ) {
    }
}
