<?php

declare(strict_types=1);

namespace Bluenostrum\Rector;

use Rector\Exception\Configuration\InvalidConfigurationException;

use function array_filter;
use function array_slice;
use function array_values;
use function getcwd;
use function implode;
use function is_string;
use function realpath;
use function sprintf;
use function str_starts_with;

/**
 * Fails Rector when the configuration it runs with is weaker than the shared one: ConfigurationAudit
 * compares the parameters Rector holds once rector.php is applied against those Preset::for()
 * alone gives the same project, ConfigurationReference.
 *
 * Preset::for() makes the package's bootstrap.php a bootstrap file, which Rector includes once
 * rector.php is applied and before it reads a file, and whose exception it reports as a
 * configuration error. A bootstrap file rather than a Rector rule: Rector creates its rules where
 * an exception escapes as a fatal error, and a skip without paths removes a rule. Only the main
 * process checks; the parallel workers it starts include the file too. Replacing the bootstrap
 * files with withBootstrapFiles() removes the check, which is plugin-captainhook's doctor to
 * refuse, along with the command-line options Rector reads later.
 */
final class ConfigurationGuard
{
    /** @param array<array-key, mixed> $arguments the command line Rector runs with */
    public static function check(array $arguments): void
    {
        if (self::isWorker($arguments)) {
            return;
        }

        $workingDirectory = getcwd();

        $root = $workingDirectory === false ? false : realpath($workingDirectory);

        if ($root === false) {
            throw new InvalidConfigurationException(
                'ConfigurationGuard cannot resolve the directory Rector runs from.',
            );
        }

        $weakenings = ConfigurationAudit::againstPreset($root)->weakenings(ConfigurationReference::running(), $root);

        if ($weakenings === []) {
            return;
        }

        throw new InvalidConfigurationException(sprintf(
            "The Rector configuration is weaker than bluenostrum/plugin-rector's:\n - %s",
            implode("\n - ", $weakenings),
        ));
    }

    /**
     * Whether Rector runs as a parallel worker: its first argument, the command, is "worker".
     *
     * @param array<array-key, mixed> $arguments
     */
    private static function isWorker(array $arguments): bool
    {
        $commands = array_values(array_filter(
            array_slice($arguments, 1),
            static fn (mixed $argument): bool => is_string($argument) && ! str_starts_with($argument, '-'),
        ));

        return ($commands[0] ?? null) === 'worker';
    }
}
