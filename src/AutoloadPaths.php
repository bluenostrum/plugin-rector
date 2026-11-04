<?php

declare(strict_types=1);

namespace Bluenostrum\Rector;

use Bluenostrum\Composer\Project;
use RuntimeException;

use function array_map;
use function array_pop;
use function array_unique;
use function array_values;
use function explode;
use function file_exists;
use function implode;
use function is_array;
use function is_readable;
use function is_string;
use function rtrim;
use function sprintf;
use function str_repeat;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * The paths Preset::for() analyses in a project, read from its composer.json: every PSR-4, PSR-0,
 * classmap and files entry of autoload and autoload-dev, then the conventional directories, each
 * once and only if it exists, never one in the vendor directory, and the exclude-from-classmap
 * entries it skips.
 *
 * @internal Not part of the package's API; Preset::for() is.
 */
final readonly class AutoloadPaths
{
    /** Analysed whenever they exist, besides the autoload entries: entry points and configuration. */
    private const array CONVENTIONAL_DIRECTORIES = [
        'bin',
        'config',
        'public',
    ];

    /**
     * @param list<string> $paths    absolute
     * @param list<string> $excluded absolute
     */
    private function __construct(
        public Project $project,
        private array $paths,
        private array $excluded,
    ) {
    }

    /**
     * The paths of the project whose composer.json lies at $root.
     *
     * @throws RuntimeException When composer.json is missing, invalid, or maps no path to analyse.
     */
    public static function at(string $root): self
    {
        if (! is_readable($root . '/composer.json')) {
            throw new RuntimeException(sprintf('No readable composer.json in %s to read the paths from.', $root));
        }

        $project = Project::at($root);

        $composer = $project->composer();

        $declared = [];

        $excluded = [];

        foreach (['autoload', 'autoload-dev'] as $section) {
            $autoload = self::map($composer[$section] ?? null);

            $declared = [...$declared, ...self::declared($autoload)];

            $excluded = [...$excluded, ...self::exclusions($root, $autoload)];
        }

        return new self(
            $project,
            self::existing($root, $declared, self::vendor($root, $composer)),
            array_values(array_unique($excluded)),
        );
    }

    /**
     * The PSR-4, PSR-0, classmap and files entries of one autoload section, in that order.
     *
     * @param array<mixed> $autoload
     *
     * @return list<string>
     */
    private static function declared(array $autoload): array
    {
        $declared = [];

        foreach (['psr-4', 'psr-0'] as $standard) {
            $namespaces = self::map($autoload[$standard] ?? null);

            foreach (array_map(self::strings(...), $namespaces) as $directories) {
                foreach ($directories as $directory) {
                    $declared[] = $directory;
                }
            }
        }

        return [
            ...$declared,
            ...self::strings($autoload['classmap'] ?? null),
            ...self::strings($autoload['files'] ?? null),
        ];
    }

    /** @return list<string> the exclude-from-classmap entries, as paths for withSkip() */
    public function excluded(): array
    {
        return $this->excluded;
    }

    /**
     * The exclude-from-classmap entries of one autoload section, as paths under $root.
     *
     * @param array<mixed> $autoload
     *
     * @return list<string>
     */
    private static function exclusions(string $root, array $autoload): array
    {
        $excluded = [];

        foreach (self::strings($autoload['exclude-from-classmap'] ?? null) as $pattern) {
            $relative = self::normalised(self::slashes($pattern));

            if ($relative === null) {
                throw new RuntimeException(sprintf(
                    '%s/composer.json excludes "%s", the project root or a directory above it, from the '
                    . 'classmap, which would leave Rector nothing to analyse; exclude the directories themselves.',
                    $root,
                    $pattern,
                ));
            }

            $excluded[] = $root . '/' . $relative;
        }

        return $excluded;
    }

    /**
     * The declared entries, then the conventional directories, resolved under $root, each once and
     * only if it exists and lies outside $vendor: a file of a dependency that autoload-dev loads
     * is the dependency's, not the project's to rewrite.
     *
     * @param list<string> $declared
     *
     * @return list<string>
     */
    private static function existing(string $root, array $declared, string $vendor): array
    {
        $paths = [];

        foreach ([...$declared, ...self::CONVENTIONAL_DIRECTORIES] as $entry) {
            $path = self::resolve($root, $entry);

            if (! file_exists($path) || str_starts_with($path . '/', $vendor . '/')) {
                continue;
            }

            $paths[$path] = $path;
        }

        if ($paths === []) {
            throw new RuntimeException(sprintf(
                '%s/composer.json declares no autoload path that exists, so Rector has nothing to analyse.',
                $root,
            ));
        }

        return array_values($paths);
    }

    /** @return array<mixed> the value when it is an array, else none */
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * The segments of a relative path with "." and ".." collapsed, "./src", "src/" and "src" alike,
     * or null when they reach the root or a directory above it. A path leaving the root sideways,
     * "../shared", is kept.
     */
    private static function normalised(string $relative): string|null
    {
        $segments = [];

        $climbs = 0;

        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment !== '..') {
                $segments[] = $segment;

                continue;
            }

            if ($segments === []) {
                ++$climbs;

                continue;
            }

            array_pop($segments);
        }

        if ($segments === []) {
            return null;
        }

        return str_repeat('../', $climbs) . implode('/', $segments);
    }

    /** @return list<string> absolute */
    public function paths(): array
    {
        return $this->paths;
    }

    /**
     * The analysed paths relative to the root, in order; one outside the root stays absolute.
     *
     * @return list<string>
     */
    public function relativePaths(): array
    {
        $root = $this->project->root;

        return array_map(
            static fn (string $path): string => str_starts_with($path, $root . '/')
                ? substr($path, strlen($root) + 1)
                : $path,
            $this->paths,
        );
    }

    /**
     * An absolute entry as it is; a relative one under $root. An entry reaching the root or a
     * directory above it, the filesystem root included, is refused: Rector would analyse vendor/
     * along with it.
     */
    private static function resolve(string $root, string $entry): string
    {
        $entry = self::slashes($entry);

        $absolute = str_starts_with($entry, '/');

        $path = $absolute ? rtrim($entry, '/') : self::normalised($entry);

        if ($path === null || $path === '') {
            throw new RuntimeException(sprintf(
                '%s/composer.json maps "%s", the project root or a directory above it, which would make '
                . 'Rector analyse vendor/; map the directories that hold the code.',
                $root,
                $entry,
            ));
        }

        return $absolute ? $path : $root . '/' . $path;
    }

    private static function slashes(string $path): string
    {
        return str_replace('\\', '/', $path);
    }

    /**
     * The value when it is a string, its string items when it is an array, else none, so
     * an entry of an unexpected shape is ignored rather than fatal.
     *
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        if (is_string($value)) {
            return [$value];
        }

        $strings = [];

        foreach (self::map($value) as $item) {
            if (! is_string($item)) {
                continue;
            }

            $strings[] = $item;
        }

        return $strings;
    }

    /**
     * Composer's vendor directory under $root: config.vendor-dir, "vendor" by default. Resolved
     * here rather than through Project::vendor(), which takes an absolute or climbing vendor-dir
     * for vendor/: an autoload entry in a vendor directory outside the project stays left out.
     *
     * @param array<mixed> $composer
     */
    private static function vendor(string $root, array $composer): string
    {
        $configured = self::strings(self::map($composer['config'] ?? null)['vendor-dir'] ?? null);

        return self::resolve($root, $configured[0] ?? 'vendor');
    }
}
