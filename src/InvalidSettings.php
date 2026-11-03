<?php

declare(strict_types=1);

namespace Bluenostrum\Rector;

use RuntimeException;

use function implode;
use function sprintf;

/**
 * Thrown by Preset::for() when the project's composer.json would weaken the preset, with every
 * problem at once, one line each with its fix. Rector reports it as a configuration error and
 * changes nothing.
 */
final class InvalidSettings extends RuntimeException
{
    /** @param non-empty-list<string> $problems */
    public static function of(string $file, array $problems): self
    {
        return new self(sprintf(
            "%s weakens the Rector configuration:\n- %s",
            $file,
            implode("\n- ", $problems),
        ));
    }
}
