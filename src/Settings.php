<?php

declare(strict_types=1);

namespace Bluenostrum\Rector;

use Rector\Contract\Rector\RectorInterface;

use function array_any;
use function array_is_list;
use function array_keys;
use function explode;
use function file_exists;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function is_subclass_of;
use function sprintf;
use function str_starts_with;
use function strpbrk;
use function substr;
use function trim;

/**
 * The skips of extra.bluenostrum.rector, refused with every problem at once when one would weaken
 * the preset: a skip names a reason and the paths it covers, each strictly inside a path the
 * preset analyses, and the rules it skips there, or none for every rule. Nothing a skip can say
 * removes a rule from a whole analysed path.
 *
 * @internal Not part of the package's API; Preset::for() is.
 */
final class Settings
{
    public const string KEY = 'rector';

    private const string AT = 'extra.bluenostrum.' . self::KEY;

    private const array FIELDS = ['paths', 'rules', 'reason'];

    /** @var list<string> */
    private array $problems = [];

    private function __construct(
        private readonly Project $project,
    ) {
    }

    /**
     * The analysed path $relative covers whole, itself or one below it, relative to the root; null
     * when it covers none.
     */
    private function covered(string $relative): string|null
    {
        foreach ($this->project->relativePaths() as $analysed) {
            if (str_starts_with($analysed . '/', $relative . '/')) {
                return $analysed;
            }
        }

        return null;
    }

    /** Whether $relative lies strictly inside a path the preset analyses. */
    private function inside(string $relative): bool
    {
        return array_any(
            $this->project->relativePaths(),
            static fn (string $analysed): bool => str_starts_with($relative . '/', $analysed . '/'),
        );
    }

    /**
     * @param string|list<string> $value
     *
     * @return list<string>
     */
    private function list(string|array $value): array
    {
        return is_string($value) ? [$value] : $value;
    }

    /**
     * The skips of the project's composer.json, as Preset::for() passes them to withSkip().
     *
     * @return array<int|string, string|list<string>>
     *
     * @throws InvalidSettings
     */
    public static function of(Project $project): array
    {
        $settings = new self($project);

        $skip = $settings->skips($project->settings());

        if ($settings->problems !== []) {
            throw InvalidSettings::of($project->file(), $settings->problems);
        }

        return $skip;
    }

    /**
     * Why $path, as $relative under the root, is no path to skip: outside the project, matching
     * the whole project, missing, covering an analysed path whole, or inside none; null when it
     * is one.
     */
    private function pathProblem(string $at, string $path, string $relative): string|null
    {
        $prefix = $this->prefix($relative);

        if ($prefix === '') {
            return sprintf(
                '%s.paths holds "%s", which matches the whole project: '
                . 'start the pattern inside a path Rector analyses, such as tests/Fixture/*.',
                $at,
                $path,
            );
        }

        if (! file_exists($this->project->root . '/' . $prefix)) {
            return sprintf('%s.paths holds "%s", which does not exist.', $at, $path);
        }

        $covered = $this->covered($prefix);

        if ($covered !== null && $prefix !== $relative) {
            return sprintf(
                '%s.paths holds "%s", whose pattern starts at all of %s/: '
                . 'start it inside a directory of %s/, such as %s/Legacy/*.',
                $at,
                $path,
                $covered,
                $covered,
                $covered,
            );
        }

        if ($covered !== null) {
            return sprintf(
                '%s.paths holds "%s", which covers all of %s/: '
                . 'name the files or directories inside it that need the skip.',
                $at,
                $path,
                $covered,
            );
        }

        if (! $this->inside($prefix)) {
            return sprintf(
                '%s.paths holds "%s", which lies in no path Rector analyses (%s): name one inside them.',
                $at,
                $path,
                implode(', ', $this->project->relativePaths()),
            );
        }

        return null;
    }

    /**
     * The paths of one skip as absolute ones, after checking each names something inside a path
     * the preset analyses, strictly, that exists.
     *
     * @return list<string>
     */
    private function paths(string $at, mixed $value): array
    {
        $paths = [];

        foreach ($this->strings($at, 'paths', $value) as $path) {
            $relative = Project::relative($path);

            if ($relative === null || $relative === '') {
                $this->problems[] = sprintf(
                    '%s.paths holds "%s", which is no path inside the project: '
                    . 'name one relative to the root, without "..".',
                    $at,
                    $path,
                );

                continue;
            }

            $problem = $this->pathProblem($at, $path, $relative);

            if ($problem !== null) {
                $this->problems[] = $problem;

                continue;
            }

            $paths[] = $this->project->root . '/' . $relative;
        }

        return $paths;
    }

    /** The segments of $relative before the first one holding a wildcard; "" when the first does. */
    private function prefix(string $relative): string
    {
        $segments = [];

        foreach (explode('/', $relative) as $segment) {
            if (strpbrk($segment, '*?[') !== false) {
                break;
            }

            $segments[] = $segment;
        }

        return implode('/', $segments);
    }

    private function reason(string $at, mixed $reason): void
    {
        if (is_string($reason) && trim($reason) !== '') {
            return;
        }

        $this->problems[] = sprintf(
            '%s.reason must say why Rector cannot change the code there: no skip goes without one.',
            $at,
        );
    }

    /**
     * The rule classes of one skip; none when the skip names no rule, which skips every rule.
     *
     * @return list<class-string<RectorInterface>>
     */
    private function rules(string $at, mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        $rules = [];

        foreach ($this->strings($at, 'rules', $value) as $rule) {
            if (! is_subclass_of($rule, RectorInterface::class)) {
                $this->problems[] = sprintf(
                    '%s.rules holds "%s", which is no Rector rule: name the class of a rule the preset runs.',
                    $at,
                    $rule,
                );

                continue;
            }

            $rules[] = $rule;
        }

        return $rules;
    }

    /**
     * One entry of the skip list, added to $skip as withSkip() takes it: each path for every rule,
     * or under each rule it names.
     *
     * @param array<int|string, string|list<string>> $skip
     */
    private function skip(string $at, mixed $entry, array &$skip): void
    {
        if (! is_array($entry) || array_is_list($entry)) {
            $this->problems[] = sprintf('%s must be an object of paths, rules and reason.', $at);

            return;
        }

        foreach (array_keys($entry) as $field) {
            if (in_array($field, self::FIELDS, true)) {
                continue;
            }

            $this->problems[] = sprintf('%s.%s is no setting: a skip holds paths, rules and reason.', $at, $field);
        }

        $paths = $this->paths($at, $entry['paths'] ?? null);

        $rules = $this->rules($at, $entry['rules'] ?? null);

        $this->reason($at, $entry['reason'] ?? null);

        if ($rules === []) {
            foreach ($paths as $path) {
                $skip[] = $path;
            }

            return;
        }

        foreach ($rules as $rule) {
            $skip[$rule] = [...$this->list($skip[$rule] ?? []), ...$paths];
        }
    }

    /** @return array<int|string, string|list<string>> */
    private function skips(mixed $settings): array
    {
        if ($settings === null) {
            return [];
        }

        if (! is_array($settings)) {
            $this->problems[] = sprintf('%s must be an object holding "skip".', self::AT);

            return [];
        }

        if ($settings !== [] && array_is_list($settings)) {
            $this->problems[] = sprintf('%s must be an object holding "skip".', self::AT);

            return [];
        }

        foreach (array_keys($settings) as $key) {
            if ($key === 'skip') {
                continue;
            }

            $this->problems[] = sprintf('%s.%s is no setting: the only one is "skip".', self::AT, $key);
        }

        $entries = $settings['skip'] ?? [];

        if (! is_array($entries) || ! array_is_list($entries)) {
            $this->problems[] = sprintf('%s.skip must be a list of skips.', self::AT);

            return [];
        }

        $skip = [];

        foreach (array_keys($entries) as $index) {
            $this->skip(sprintf('%s.skip[%d]', self::AT, $index), $entries[$index], $skip);
        }

        return $skip;
    }

    /**
     * The non-empty strings a field lists, or none with a problem when it lists anything else.
     *
     * @return list<string>
     */
    private function strings(string $at, string $field, mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            $this->problems[] = sprintf('%s.%s must list at least one %s.', $at, $field, substr($field, 0, -1));

            return [];
        }

        $strings = [];

        foreach ($value as $item) {
            if (! is_string($item) || trim($item) === '') {
                $this->problems[] = sprintf(
                    '%s.%s must hold %s only.',
                    $at,
                    $field,
                    $field === 'rules' ? 'class names' : 'paths',
                );

                return [];
            }

            $strings[] = $item;
        }

        return $strings;
    }
}
