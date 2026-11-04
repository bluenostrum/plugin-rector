<?php

declare(strict_types=1);

namespace Bluenostrum\Rector;

use FilesystemIterator;
use Rector\Contract\Rector\RectorInterface;

use function addcslashes;
use function array_any;
use function array_diff;
use function array_filter;
use function array_is_list;
use function array_keys;
use function array_map;
use function explode;
use function file_exists;
use function glob;
use function implode;
use function in_array;
use function is_array;
use function is_dir;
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
 * The paths of extra.bluenostrum.exclude, which no bluenostrum tool checks, are skipped for every
 * rule: an exclusion names a reason and paths relative to the root, a "*" matching within one
 * segment, that match something and never the root or a whole bin/, public/, src/ or tests/.
 *
 * @internal Not part of the package's API; Preset::for() is.
 */
final class Settings
{
    public const string KEY = 'rector';

    private const string AT = 'extra.bluenostrum.' . self::KEY;

    private const string EXCLUDE = 'extra.bluenostrum.exclude';

    private const array EXCLUSION_FIELDS = ['paths', 'reason'];

    private const array FIELDS = ['paths', 'rules', 'reason'];

    /** The layout directories no exclusion covers whole. */
    private const array LAYOUT = ['bin', 'public', 'src', 'tests'];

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

    /**
     * Whether the absolute $matches cover all of the layout $directory: match it, or every entry
     * directly inside it, dotfiles included, when it holds any.
     *
     * @param list<string> $matches
     */
    private function covers(string $directory, array $matches): bool
    {
        $path = $this->project->root . '/' . $directory;

        if (in_array($path, $matches, true)) {
            return true;
        }

        if (! is_dir($path)) {
            return false;
        }

        $entries = [];

        // Each entry as an SplFileInfo, whose string is its path, as glob() gives the matches.
        foreach (new FilesystemIterator($path) as $entry) {
            $entries[] = $entry;
        }

        return $entries !== [] && array_diff($entries, $matches) === [];
    }

    /**
     * The paths extra.bluenostrum.exclude keeps from every tool, as absolute ones for withSkip().
     *
     * @return list<string>
     */
    private function excludes(mixed $entries): array
    {
        if ($entries === null) {
            return [];
        }

        if (! is_array($entries) || ! array_is_list($entries)) {
            $this->problems[] = sprintf(
                '%s must be a list of exclusions, each an object of paths and reason.',
                self::EXCLUDE,
            );

            return [];
        }

        $paths = [];

        foreach (array_keys($entries) as $index) {
            $paths = [...$paths, ...$this->exclusion(sprintf('%s[%d]', self::EXCLUDE, $index), $entries[$index])];
        }

        return $paths;
    }

    /**
     * The paths one exclusion matches, as absolute ones.
     *
     * @return list<string>
     */
    private function exclusion(string $at, mixed $entry): array
    {
        if (! is_array($entry) || array_is_list($entry)) {
            $this->problems[] = sprintf('%s must be an object of paths and reason.', $at);

            return [];
        }

        foreach (array_keys($entry) as $field) {
            if (in_array($field, self::EXCLUSION_FIELDS, true)) {
                continue;
            }

            $this->problems[] = sprintf('%s.%s is no setting: an exclusion holds paths and reason.', $at, $field);
        }

        $paths = [];

        foreach ($this->strings($at, 'paths', $entry['paths'] ?? null) as $path) {
            $paths = [...$paths, ...$this->matches($at, $path)];
        }

        $this->reason($at, $entry['reason'] ?? null, 'the paths hold no code to check', 'exclusion');

        return $paths;
    }

    /**
     * Whether $relative lies strictly inside a path the preset analyses; covered() has refused it
     * already when it is one of those paths.
     */
    private function inside(string $relative): bool
    {
        return array_any(
            $this->project->relativePaths(),
            static fn (string $analysed): bool => str_starts_with($relative, $analysed . '/'),
        );
    }

    /**
     * The files and directories one path of an exclusion matches, as withSkip() entries, after
     * checking it lies in the project, matches something and covers neither the root nor a whole
     * layout directory. A "*" matches within one segment; every other character is taken as it is.
     * A directory becomes "<directory>/*": Rector skips every file under it, those written into it
     * later included, and no sibling that only starts with its name, as the bare path would.
     *
     * @return list<string>
     */
    private function matches(string $at, string $path): array
    {
        $relative = Project::relative($path);

        if ($relative === null || $relative === '') {
            $this->problems[] = $relative === null
                ? sprintf(
                    '%s.paths holds "%s", which is no path inside the project: '
                    . 'name one relative to the root, without "..".',
                    $at,
                    $path,
                )
                : sprintf(
                    '%s.paths holds "%s", which is the whole project: '
                    . 'name the files or directories in it that hold no code to check.',
                    $at,
                    $path,
                );

            return [];
        }

        $root = $this->project->root;

        $matches = glob(addcslashes($root, '*?[') . '/' . addcslashes($relative, '?['));

        if ($matches !== false && $matches !== []) {
            $layout = array_filter(
                self::LAYOUT,
                fn (string $directory): bool => $this->covers($directory, $matches),
            );

            foreach ($layout as $covered) {
                $this->problems[] = sprintf(
                    '%s.paths holds "%s", which covers all of %s/: '
                    . 'name the files or directories inside it that hold no code to check.',
                    $at,
                    $path,
                    $covered,
                );
            }

            return array_map(
                static fn (string $match): string => is_dir($match) ? $match . '/*' : $match,
                $matches,
            );
        }

        $this->problems[] = sprintf('%s.paths holds "%s", which matches nothing.', $at, $path);

        return [];
    }

    /**
     * The skips of the project's composer.json, as Preset::for() passes them to withSkip(): the
     * skips of extra.bluenostrum.rector, then the paths of extra.bluenostrum.exclude.
     *
     * @return array<int|string, string|list<string>>
     *
     * @throws InvalidSettings
     */
    public static function of(Project $project): array
    {
        $settings = new self($project);

        $skip = $settings->skips($project->settings());

        $excluded = $settings->excludes($project->exclude());

        if ($settings->problems !== []) {
            throw InvalidSettings::of($project->file(), $settings->problems);
        }

        return [...$skip, ...$excluded];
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

    /** A problem unless $reason says why $why, which no $what goes without. */
    private function reason(string $at, mixed $reason, string $why, string $what): void
    {
        if (is_string($reason) && trim($reason) !== '') {
            return;
        }

        $this->problems[] = sprintf('%s.reason must say why %s: no %s goes without one.', $at, $why, $what);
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
     * One entry of the skip list, added as withSkip() takes it: each path to $all, skipped for
     * every rule, or to $byRule under each rule it names.
     *
     * @param list<string>                                       $all
     * @param array<class-string<RectorInterface>, list<string>> $byRule
     */
    private function skip(string $at, mixed $entry, array &$all, array &$byRule): void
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

        $this->reason($at, $entry['reason'] ?? null, 'Rector cannot change the code there', 'skip');

        if ($rules === []) {
            $all = [...$all, ...$paths];
        }

        foreach ($rules as $rule) {
            $byRule[$rule] = [...$byRule[$rule] ?? [], ...$paths];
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

        $all = [];

        $byRule = [];

        foreach (array_keys($entries) as $index) {
            $this->skip(sprintf('%s.skip[%d]', self::AT, $index), $entries[$index], $all, $byRule);
        }

        return [...$all, ...$byRule];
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
