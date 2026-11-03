<?php

declare(strict_types=1);

namespace Bluenostrum\Rector;

use FilesystemIterator;
use Rector\Configuration\Option;
use Rector\Skipper\Matcher\FileInfoMatcher;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function array_all;
use function array_any;
use function array_diff;
use function array_filter;
use function array_intersect;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_merge;
use function array_slice;
use function array_unique;
use function array_values;
use function class_implements;
use function class_parents;
use function count;
use function file_exists;
use function implode;
use function in_array;
use function is_array;
use function is_dir;
use function is_int;
use function is_string;
use function json_encode;
use function pathinfo;
use function realpath;
use function rtrim;
use function serialize;
use function sprintf;
use function str_contains;
use function str_starts_with;
use function strlen;
use function substr;

use const JSON_UNESCAPED_SLASHES;
use const PATHINFO_EXTENSION;

/**
 * Compares the parameters a project runs Rector with against ConfigurationReference, Preset::for()
 * alone in the same project:
 * - every rule of the reference runs: a rule skipped without paths no longer does, more rules are
 *   fine;
 * - every rule of the reference keeps the configuration the reference gives it, none included;
 * - every other parameter keeps its value, or is true where true only makes Rector change more;
 *   the machine's and the run's parameters aside;
 * - the lists keep the reference's entries, and those whose entries only spare code from Rector
 *   add none;
 * - no skip, alone or with others, leaves a rule of the reference, or every rule, out of every
 *   file of a path the reference analyses, beyond what the reference's own skips leave out; and
 *   every path of the reference is analysed.
 *
 * Skips are judged on the files the path holds, the way Rector judges them: path skips normalized
 * by Rector's FilePathHelper, every skip matched by Rector's FileInfoMatcher. A path with no file
 * of Rector's extensions has nothing to judge.
 *
 * @internal Not part of the package's API; ConfigurationGuard is.
 */
final readonly class ConfigurationAudit
{
    /** Parameters of the machine, the run or Rector's own bookkeeping, which a project may set as it needs. */
    private const array UNCOMPARED = [
        Option::ABSOLUTE_FILE_PATH,
        Option::AUTOLOAD_PATHS,
        Option::BOOTSTRAP_FILES,
        Option::CACHE_DIR,
        Option::CONTAINER_CACHE_DIRECTORY,
        Option::DEPRECATED_ATTRIBUTES_SETS_ARGS,
        Option::DEPRECATED_COMPOSER_BASED_ARGS,
        Option::EDITOR_URL,
        Option::IS_CACHED_RUN,
        Option::IS_RECTORCONFIG_BUILDER_RECREATED,
        Option::IS_RUN_NARROWED,
        Option::LEVEL_OVERFLOWS,
        Option::MEMORY_LIMIT,
        Option::NO_DIFFS,
        Option::PARALLEL,
        Option::PARALLEL_JOB_SIZE,
        Option::PARALLEL_JOB_TIMEOUT_IN_SECONDS,
        Option::PARALLEL_MAX_NUMBER_OF_PROCESSES,
        Option::PHPSTAN_FOR_RECTOR_PATHS,
        Option::REGISTERED_RECTOR_SETS,
        Option::REPORT_UNUSED_SKIPS,
        Option::ROOT_STANDALONE_REGISTERED_RULES,
        Option::SET_REGISTERED_RULES,
        Option::SKIPPED_NON_RECTOR_CLASSES,
        Option::SKIPPED_RECTOR_RULES,
        Option::SKIPPED_START_WITH_SHORT_OPEN_TAG_FILES,
        Option::SOURCE,
        Option::SYMFONY_CONTAINER_PHP_PATH_PARAMETER,
        Option::SYMFONY_CONTAINER_XML_PATH_PARAMETER,
    ];

    /** Parameters compared on their own terms, not as plain values or lists. */
    private const array OWN_TERMS = [
        Option::PATHS,
        Option::REGISTERED_RECTOR_RULES,
        Option::RULE_CONFIGURATIONS,
        Option::SKIP,
    ];

    /** Parameters a project may set to true when the reference has not: Rector then changes more. */
    private const array TIGHTENING = [
        Option::AUTO_IMPORT_DOC_BLOCK_NAMES,
        Option::AUTO_IMPORT_NAMES,
        Option::REMOVE_UNUSED_IMPORTS,
        Option::TREAT_CLASSES_AS_FINAL,
    ];

    /** How many rules, entries or labels a message names before it only counts. */
    private const int NAMED = 3;

    /** What coverage() records for a path every rule skips. */
    private const string EVERY_RULE = '';

    private const string MISSING_RULES = '%d of the rules bluenostrum/plugin-rector runs do not run here,'
        . " among them %s: skip a rule only for the paths that need it, Rule::class => [__DIR__ . '/path'].";

    private const string RECONFIGURED = '%d rules are configured differently from bluenostrum/plugin-rector'
        . ' (among them %s): remove the withConfiguredRule() overrides.';

    private const string OVERRIDE = 'Parameter %s is %s, but bluenostrum/plugin-rector runs with %s:'
        . ' remove the override.';

    private const string LIST_REMOVAL = 'Parameter %s drops entries bluenostrum/plugin-rector sets'
        . ' (%d, among them %s): add to it instead of replacing it.';

    private const string LIST_ADDITION = 'Parameter %s adds entries that spare code from Rector'
        . ' (%d, among them %s): remove them.';

    private const string SKIPPED_PATH = 'withSkip() skips all of %s:'
        . ' skip only the files or directories that need it.';

    private const string SKIPPED_RULES = 'withSkip() skips all of %s for %d rules (among them %s):'
        . ' skip each only for the files or directories that need it.';

    private const string DROPPED_PATH = 'Parameter paths no longer holds %s, which bluenostrum/plugin-rector'
        . ' analyses: return Preset::for(__DIR__) without withPaths().';

    private FileInfoMatcher $matcher;

    public function __construct(
        private ConfigurationReference $reference,
    ) {
        $this->matcher = new FileInfoMatcher();
    }

    /**
     * The value Rector runs with for $name: the PHP version left unset is the one composer.json
     * gives, the reference's.
     *
     * @param array<array-key, mixed> $parameters
     */
    private function actual(array $parameters, string $name): mixed
    {
        if (array_key_exists($name, $parameters) || $name !== Option::PHP_VERSION_FEATURES) {
            return $parameters[$name] ?? null;
        }

        return $this->reference->parameters[$name] ?? null;
    }

    public static function againstPreset(string $root): self
    {
        return new self(ConfigurationReference::of($root));
    }

    /** @return array<array-key, mixed> */
    private function arrayOf(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * For each path of the reference, what the skips leave out of every file it holds: every
     * rule (EVERY_RULE), or each rule of the reference they leave out.
     *
     * @param array<array-key, mixed> $parameters
     *
     * @return array<string, list<string>>
     */
    private function coverage(array $parameters): array
    {
        $skip      = $this->arrayOf($parameters[Option::SKIP] ?? null);
        $everyRule = $this->pathPatterns($skip);
        $groups    = $this->ruleGroups($this->rulePatterns($skip));
        $covered   = [];

        foreach ($this->strings($this->reference->parameters[Option::PATHS] ?? null) as $path) {
            $files = $this->files($path);

            if ($files === []) {
                continue;
            }

            $remaining = array_filter($files, fn (string $file): bool => ! $this->matches($file, $everyRule));

            if ($remaining === []) {
                $covered[$path] = [self::EVERY_RULE];

                continue;
            }

            foreach ($groups as [$rules, $patterns]) {
                if (! array_all($remaining, fn (string $file): bool => $this->matches($file, $patterns))) {
                    continue;
                }

                $covered[$path] = [...$covered[$path] ?? [], ...$rules];
            }
        }

        return $covered;
    }

    /**
     * Each path of the reference the project's skips leave out more of than the reference's.
     *
     * @param array<array-key, mixed> $parameters
     *
     * @return list<string>
     */
    private function coverageMessages(array $parameters, string $root): array
    {
        $shared   = $this->coverage($this->reference->parameters);
        $messages = [];

        foreach ($this->coverage($parameters) as $path => $labels) {
            $added = array_diff($labels, $shared[$path] ?? []);

            if ($added === []) {
                continue;
            }

            $label      = $this->relative(rtrim($path, '/'), $root);
            $messages[] = in_array(self::EVERY_RULE, $added, true)
                ? sprintf(self::SKIPPED_PATH, $label)
                : $this->summary(self::SKIPPED_RULES, $label, $added);
        }

        return $messages;
    }

    private function describe(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_SLASHES);
    }

    /**
     * The rules that run: those registered, less those a skip without paths removes, a skipped
     * interface or parent class removing every rule that is one.
     *
     * @param array<array-key, mixed> $parameters
     *
     * @return list<string>
     */
    private function effectiveRules(array $parameters): array
    {
        $skipped = $this->skippedEverywhere($this->arrayOf($parameters[Option::SKIP] ?? null));
        $rules   = [];

        foreach ($this->strings($parameters[Option::REGISTERED_RECTOR_RULES] ?? null) as $rule) {
            if (array_intersect($this->lineage($rule), $skipped) !== []) {
                continue;
            }

            $rules[] = $rule;
        }

        return $rules;
    }

    /**
     * The files Rector would read at $path: the file itself, or those below the directory, with
     * one of the reference's extensions.
     *
     * @return list<string>
     */
    private function files(string $path): array
    {
        $extensions = $this->strings($this->reference->parameters[Option::FILE_EXTENSIONS] ?? null);
        $found      = is_dir($path)
            ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS))
            : [new SplFileInfo($path)];
        $files      = [];

        foreach ($found as $file) {
            $pathname = $this->pathname($file);

            if ($pathname === '' || ! in_array(pathinfo($pathname, PATHINFO_EXTENSION), $extensions, true)) {
                continue;
            }

            $files[] = $pathname;
        }

        return $files;
    }

    /**
     * The classes the project guards from type changes beyond the reference's.
     *
     * @param array<array-key, mixed> $parameters
     *
     * @return list<string>
     */
    private function guardedClassMessages(array $parameters): array
    {
        $added = $this->missingFrom(
            $this->arrayOf($parameters[Option::TYPE_GUARDED_CLASSES] ?? null),
            $this->arrayOf($this->reference->parameters[Option::TYPE_GUARDED_CLASSES] ?? null),
        );

        return $added === [] ? [] : [$this->summary(self::LIST_ADDITION, Option::TYPE_GUARDED_CLASSES, $added)];
    }

    /** Whether $path is $directory or a directory above it, both resolved. */
    private function holds(string $path, string $directory): bool
    {
        $path = $this->resolved($path);

        return $path === $directory || str_starts_with($directory, rtrim($path, '/') . '/');
    }

    /** Whether $actual is $expected, or true where true only makes Rector change more. */
    private function keeps(string $name, mixed $actual, mixed $expected): bool
    {
        return $actual === $expected || ($actual === true && in_array($name, self::TIGHTENING, true));
    }

    /**
     * $rule and the classes and interfaces it extends or implements: what a skip of any of them,
     * as Rector reads a skip of a class, applies to $rule. A name that is no class is in none.
     *
     * @return array<string, string> each name keyed by itself
     */
    private function lineage(string $rule): array
    {
        $parents    = class_parents($rule);
        $interfaces = class_implements($rule);

        return [$rule => $rule] + (is_array($parents) ? $parents : []) + (is_array($interfaces) ? $interfaces : []);
    }

    /**
     * The reference's lists the project drops entries of.
     *
     * @param array<array-key, mixed> $parameters
     *
     * @return list<string>
     */
    private function listMessages(array $parameters): array
    {
        $messages = [];

        foreach (array_keys($this->reference->parameters) as $name) {
            if (! is_string($name) || $this->uncompared($name)) {
                continue;
            }

            $dropped = $this->missingFrom(
                $this->arrayOf($this->reference->parameters[$name]),
                $this->arrayOf($parameters[$name] ?? null),
            );

            if ($dropped === []) {
                continue;
            }

            $messages[] = $this->summary(self::LIST_REMOVAL, $name, $dropped);
        }

        return [...$messages, ...$this->guardedClassMessages($parameters)];
    }

    /**
     * Whether Rector matches $file against one of $patterns.
     *
     * @param list<string> $patterns
     */
    private function matches(string $file, array $patterns): bool
    {
        return $patterns !== [] && $this->matcher->matchPattern($file, $patterns) !== null;
    }

    /**
     * The entries of $entries that $from lacks, compared by value and described.
     *
     * @param array<array-key, mixed> $entries
     * @param array<array-key, mixed> $from
     *
     * @return array<array-key, string>
     */
    private function missingFrom(array $entries, array $from): array
    {
        $present = array_map(serialize(...), $from);
        $missing = array_filter(
            $entries,
            static fn (mixed $entry): bool => ! in_array(serialize($entry), $present, true),
        );

        return array_map($this->describe(...), $missing);
    }

    /**
     * The plain values the project changes, unless to a stricter one.
     *
     * @param array<array-key, mixed> $parameters
     *
     * @return list<string>
     */
    private function parameterMessages(array $parameters): array
    {
        $messages = [];

        foreach (array_keys($this->reference->parameters) as $name) {
            if (! is_string($name) || is_array($this->reference->parameters[$name]) || $this->uncompared($name)) {
                continue;
            }

            if ($this->keeps($name, $this->actual($parameters, $name), $this->reference->parameters[$name])) {
                continue;
            }

            $messages[] = sprintf(
                self::OVERRIDE,
                $name,
                $this->describe($this->actual($parameters, $name)),
                $this->describe($this->reference->parameters[$name]),
            );
        }

        return $messages;
    }

    /**
     * Each path of the reference that no path of the project holds.
     *
     * @param array<array-key, mixed> $parameters
     *
     * @return list<string>
     */
    private function pathMessages(array $parameters, string $root): array
    {
        $messages = [];
        $paths    = $this->strings($parameters[Option::PATHS] ?? null);

        foreach ($this->strings($this->reference->parameters[Option::PATHS] ?? null) as $expected) {
            $expected = $this->resolved($expected);

            if (array_any($paths, fn (string $path): bool => $this->holds($path, $expected))) {
                continue;
            }

            $messages[] = sprintf(self::DROPPED_PATH, $this->relative($expected, $root));
        }

        return $messages;
    }

    /** The path of $file when it is a file, else none. */
    private function pathname(mixed $file): string
    {
        return $file instanceof SplFileInfo && $file->isFile() ? $file->getPathname() : '';
    }

    /**
     * The skips Rector applies to every rule, normalized as Rector normalizes them: a path that
     * holds a wildcard or exists, which no class name does.
     *
     * @param array<array-key, mixed> $skip
     *
     * @return list<string>
     */
    private function pathPatterns(array $skip): array
    {
        $patterns = [];

        foreach (array_keys($skip) as $key) {
            $pattern = is_int($key) ? $this->stringOf($skip[$key]) : '';

            if (! str_contains($pattern, '*') && ! file_exists($pattern)) {
                continue;
            }

            $patterns[] = $this->reference->filePathHelper->normalizePathAndSchema($pattern);
        }

        return $patterns;
    }

    /** $path under $root as the project names it, any other as it is. */
    private function relative(string $path, string $root): string
    {
        return str_starts_with($path, $root . '/') ? substr($path, strlen($root) + 1) : $path;
    }

    /** $path resolved when it exists, as it is when not: a missing path is the same by name. */
    private function resolved(string $path): string
    {
        $resolved = realpath($path);

        return $resolved === false ? $path : $resolved;
    }

    /**
     * The rules of the reference that skips of their class, or of an interface or parent class,
     * apply to, grouped by the skips that apply, with the paths of those skips.
     *
     * @param array<string, list<string>> $rulePatterns
     *
     * @return list<array{list<string>, list<string>}>
     */
    private function ruleGroups(array $rulePatterns): array
    {
        $rules    = [];
        $patterns = [];

        foreach ($this->effectiveRules($this->reference->parameters) as $rule) {
            $lineage = $this->lineage($rule);
            $classes = array_filter(
                array_keys($rulePatterns),
                static fn (string $class): bool => in_array($class, $lineage, true),
            );

            if ($classes === []) {
                continue;
            }

            $key            = implode('|', $classes);
            $rules[$key][]  = $rule;
            $patterns[$key] = array_merge(...array_map(
                static fn (string $class): array => $rulePatterns[$class] ?? [],
                $classes,
            ));
        }

        return array_map(
            static fn (string $key): array => [$rules[$key] ?? [], $patterns[$key] ?? []],
            array_keys($rules),
        );
    }

    /**
     * Each rule configuration of the reference, and each rule it runs, that the project
     * configures otherwise; a rule the reference runs with its defaults must keep them.
     *
     * @param array<array-key, mixed> $parameters
     *
     * @return list<string>
     */
    private function ruleMessages(array $parameters): array
    {
        $messages = [];
        $missing  = array_diff($this->effectiveRules($this->reference->parameters), $this->effectiveRules($parameters));

        if ($missing !== []) {
            $messages[] = $this->summary(self::MISSING_RULES, null, $missing);
        }

        $actual       = $this->arrayOf($parameters[Option::RULE_CONFIGURATIONS] ?? null);
        $expected     = $this->arrayOf($this->reference->parameters[Option::RULE_CONFIGURATIONS] ?? null);
        $rules        = array_unique([
            ...$this->strings(array_keys($expected)),
            ...$this->effectiveRules($this->reference->parameters),
        ]);
        $reconfigured = array_filter(
            $rules,
            static fn (string $rule): bool => serialize($actual[$rule] ?? null) !== serialize($expected[$rule] ?? null),
        );

        if ($reconfigured !== []) {
            $messages[] = $this->summary(self::RECONFIGURED, null, $reconfigured);
        }

        return $messages;
    }

    /**
     * The paths each skip of a class or interface applies to, as Rector matches them, unnormalized;
     * a key that names no class applies to no rule's lineage.
     *
     * @param array<array-key, mixed> $skip
     *
     * @return array<string, list<string>>
     */
    private function rulePatterns(array $skip): array
    {
        $patterns = [];

        foreach (array_keys($skip) as $key) {
            if (! is_string($key)) {
                continue;
            }

            $patterns[$key] = $this->strings($skip[$key]);
        }

        return $patterns;
    }

    /**
     * What a skip without a list of paths names: every rule whose lineage holds one of them is
     * removed; a path, or a name that is no class, is in no rule's lineage.
     *
     * @param array<array-key, mixed> $skip
     *
     * @return list<string>
     */
    private function skippedEverywhere(array $skip): array
    {
        $classes = [];

        foreach (array_keys($skip) as $key) {
            $class = is_int($key) ? $this->stringOf($skip[$key]) : $key;

            if (is_string($key) && is_array($skip[$key])) {
                continue;
            }

            $classes[] = $class;
        }

        return $classes;
    }

    private function stringOf(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * The strings among the values, in order.
     *
     * @return list<string>
     */
    private function strings(mixed $values): array
    {
        return array_merge(...array_map(
            static fn (mixed $value): array => is_string($value) ? [$value] : [],
            array_values($this->arrayOf($values)),
        ));
    }

    /**
     * A message naming how many labels there are and the first few, after $name when there is one.
     *
     * @param array<array-key, string> $labels
     */
    private function summary(string $format, string|null $name, array $labels): string
    {
        $names = implode(', ', array_slice($labels, 0, self::NAMED));

        return $name === null
            ? sprintf($format, count($labels), $names)
            : sprintf($format, $name, count($labels), $names);
    }

    private function uncompared(string $name): bool
    {
        return in_array($name, self::UNCOMPARED, true) || in_array($name, self::OWN_TERMS, true);
    }

    /**
     * Every way the running configuration is weaker than the reference, one message each.
     *
     * @param array<array-key, mixed> $parameters the parameters Rector runs with
     *
     * @return list<string>
     */
    public function weakenings(array $parameters, string $root): array
    {
        $root = rtrim($root, '/');

        return array_merge(
            $this->ruleMessages($parameters),
            $this->parameterMessages($parameters),
            $this->listMessages($parameters),
            $this->coverageMessages($parameters, $root),
            $this->pathMessages($parameters, $root),
        );
    }
}
