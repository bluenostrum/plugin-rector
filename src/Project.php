<?php

declare(strict_types=1);

namespace Bluenostrum\Rector;

use JsonException;
use RuntimeException;

use function array_map;
use function array_pop;
use function array_unique;
use function array_values;
use function explode;
use function file_exists;
use function file_get_contents;
use function implode;
use function is_array;
use function is_readable;
use function is_string;
use function json_decode;
use function rtrim;
use function sprintf;
use function str_repeat;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;

use const JSON_THROW_ON_ERROR;

/**
 * The project Rector runs on: its composer.json, the paths Preset::for() analyses, read from it
 * (every PSR-4, PSR-0, classmap and files entry of autoload and autoload-dev, then the
 * conventional directories, each once and only if it exists), the exclude-from-classmap entries it
 * skips, its settings under extra.bluenostrum.rector and the paths extra.bluenostrum.exclude keeps
 * from every tool.
 *
 * @internal Not part of the package's API; Preset::for() is.
 */
final readonly class Project
{
    /** Analysed whenever they exist, besides the autoload entries: entry points and configuration. */
    private const array CONVENTIONAL_DIRECTORIES = [
        'bin',
        'config',
        'public',
    ];

    /**
     * @param array<mixed> $composer
     * @param list<string> $paths    absolute
     * @param list<string> $excluded absolute
     */
    private function __construct(
        public string $root,
        private array $composer,
        private array $paths,
        private array $excluded,
    ) {
    }

    public static function at(string $root): self
    {
        $composer = self::composer($root);

        $declared = [];

        $excluded = [];

        foreach (['autoload', 'autoload-dev'] as $section) {
            $autoload = self::map($composer[$section] ?? null);

            $declared = [...$declared, ...self::declared($autoload)];

            $excluded = [...$excluded, ...self::exclusions($root, $autoload)];
        }

        return new self(
            $root,
            $composer,
            self::existing($root, $declared, self::vendor($root, $composer)),
            array_values(array_unique($excluded)),
        );
    }

    /** @return array<mixed> what extra.bluenostrum holds, or none when it holds no object */
    private function bluenostrum(): array
    {
        $extra = self::map($this->composer['extra'] ?? null);

        return self::map($extra['bluenostrum'] ?? null);
    }

    /** @return array<mixed> */
    private static function composer(string $root): array
    {
        $file = $root . '/composer.json';

        $json = is_readable($file) ? file_get_contents($file) : false;

        if ($json === false) {
            throw new RuntimeException(sprintf('No readable composer.json in %s to read the paths from.', $root));
        }

        try {
            $composer = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new RuntimeException(
                sprintf('%s is not valid JSON.', $file),
                $jsonException->getCode(),
                previous: $jsonException,
            );
        }

        if (! is_array($composer)) {
            throw new RuntimeException(sprintf('%s is not a JSON object.', $file));
        }

        return $composer;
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

    /**
     * What extra.bluenostrum.exclude holds, the paths no bluenostrum tool checks, or null when
     * composer.json sets nothing there.
     */
    public function exclude(): mixed
    {
        return $this->bluenostrum()['exclude'] ?? null;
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

    public function file(): string
    {
        return $this->root . '/composer.json';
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
     * A path relative to the project root, "./src/", "src/." and "src" alike, or null when it is
     * absolute or climbs out with "..". The root itself is "".
     */
    public static function relative(string $path): string|null
    {
        $path = self::slashes($path);

        if (str_starts_with($path, '/')) {
            return null;
        }

        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                return null;
            }

            if ($segment === '' || $segment === '.') {
                continue;
            }

            $segments[] = $segment;
        }

        return implode('/', $segments);
    }

    /**
     * The analysed paths relative to the root, in order; one outside the root stays absolute.
     *
     * @return list<string>
     */
    public function relativePaths(): array
    {
        return array_map(
            fn (string $path): string => str_starts_with($path, $this->root . '/')
                ? substr($path, strlen($this->root) + 1)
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

    /** What extra.bluenostrum.rector holds, or null when composer.json sets nothing there. */
    public function settings(): mixed
    {
        return $this->bluenostrum()[Settings::KEY] ?? null;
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
     * Composer's vendor directory under $root: config.vendor-dir, "vendor" by default.
     *
     * @param array<mixed> $composer
     */
    private static function vendor(string $root, array $composer): string
    {
        $configured = self::strings(self::map($composer['config'] ?? null)['vendor-dir'] ?? null);

        return self::resolve($root, $configured[0] ?? 'vendor');
    }
}
