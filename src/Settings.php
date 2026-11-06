<?php

declare(strict_types=1);

namespace Bluenostrum\Rector;

use Bluenostrum\Composer\InvalidSettings;
use Bluenostrum\Composer\Problems;
use Bluenostrum\Composer\Project;
use Bluenostrum\Composer\SharedExclusions;
use Rector\Contract\Rector\RectorInterface;

use function array_any;
use function array_is_list;
use function array_keys;
use function array_map;
use function explode;
use function file_exists;
use function implode;
use function is_array;
use function is_dir;
use function is_subclass_of;
use function sprintf;
use function str_starts_with;
use function strpbrk;

/**
 * The skips of extra.bluenostrum.rector, refused with every problem at once when one would weaken
 * the preset: a skip names a reason and the paths it covers, each strictly inside a path the
 * preset analyses, and the rules it skips there, or none for every rule. Nothing a skip can say
 * removes a rule from a whole analysed path.
 *
 * The paths of extra.bluenostrum.exclude, which no bluenostrum tool checks and plugin-composer's
 * SharedExclusions validates, are skipped for every rule.
 *
 * @internal Not part of the package's API; Preset::for() is.
 */
final readonly class Settings
{
    public const string KEY = 'rector';

    private const string AT = 'extra.bluenostrum.' . self::KEY;

    /** How the refusal of the settings reads after the file. */
    private const string FAULT = 'weakens the Rector configuration';

    private const array FIELDS = ['paths', 'rules', 'reason'];

    private Problems $problems;

    private Project $project;

    private function __construct(
        private AutoloadPaths $paths,
    ) {
        $this->problems = new Problems();

        $this->project = $paths->project;
    }

    /**
     * The skips as withSkip() takes them: the paths of those naming no rule, skipped for every
     * rule, then the paths of each rule.
     *
     * @param list<array{paths: list<string>, rules: list<class-string<RectorInterface>>}> $skips
     *
     * @return array<int|string, string|list<string>>
     */
    private function asWithSkip(array $skips): array
    {
        $all = [];

        $byRule = [];

        foreach ($skips as $skip) {
            if ($skip['rules'] === []) {
                $all = [...$all, ...$skip['paths']];
            }

            foreach ($skip['rules'] as $rule) {
                $byRule[$rule] = [...$byRule[$rule] ?? [], ...$skip['paths']];
            }
        }

        return [...$all, ...$byRule];
    }

    /**
     * The analysed path $relative covers whole, itself or one below it, relative to the root; null
     * when it covers none.
     */
    private function covered(string $relative): string|null
    {
        foreach ($this->paths->relativePaths() as $analysed) {
            if (str_starts_with($analysed . '/', $relative . '/')) {
                return $analysed;
            }
        }

        return null;
    }

    /**
     * The paths extra.bluenostrum.exclude keeps from every tool, as withSkip() entries: absolute,
     * a directory as "<directory>/*", so Rector skips every file under it, those written into it
     * later included, and no sibling that only starts with its name, as the bare path would.
     *
     * @return list<string>
     */
    private function excludes(): array
    {
        $root = $this->project->root;

        return array_map(
            static fn (string $match): string => is_dir($root . '/' . $match)
                ? $root . '/' . $match . '/*'
                : $root . '/' . $match,
            SharedExclusions::paths($this->project, $this->problems),
        );
    }

    /**
     * Whether $relative lies strictly inside a path the preset analyses; covered() has refused it
     * already when it is one of those paths.
     */
    private function inside(string $relative): bool
    {
        return array_any(
            $this->paths->relativePaths(),
            static fn (string $analysed): bool => str_starts_with($relative, $analysed . '/'),
        );
    }

    /**
     * The skips of the project's composer.json, as Preset::for() passes them to withSkip(): the
     * skips of extra.bluenostrum.rector, then the paths of extra.bluenostrum.exclude.
     *
     * @return array<int|string, string|list<string>>
     *
     * @throws InvalidSettings
     */
    public static function of(AutoloadPaths $paths): array
    {
        $settings = new self($paths);

        $skip = $settings->skips($paths->project->settings(self::KEY));

        $excluded = $settings->excludes();

        $problems = $settings->problems->all();

        if ($problems !== []) {
            throw InvalidSettings::of($paths->project->file(), self::FAULT, $problems);
        }

        return [...$skip, ...$excluded];
    }

    /**
     * Why $path, as $relative under the root, is no path to skip: matching the whole project,
     * missing, covering an analysed path whole, or inside none; null when it is one.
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
                implode(', ', $this->paths->relativePaths()),
            );
        }

        return null;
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

    /**
     * The rule classes of one skip; none when the skip names no rule, which skips every rule.
     *
     * @return list<class-string<RectorInterface>>
     */
    private function rules(string $at, mixed $value): array
    {
        $rules = [];

        foreach ($this->problems->strings($at, 'rules', $value, 'rule', 'class names') as $rule) {
            if (! is_subclass_of($rule, RectorInterface::class)) {
                $this->problems->add(sprintf(
                    '%s.rules holds "%s", which is no Rector rule: name the class of a rule the preset runs.',
                    $at,
                    $rule,
                ));

                continue;
            }

            $rules[] = $rule;
        }

        return $rules;
    }

    /**
     * One entry of the skip list: the paths it skips and the rules it skips them for, none for
     * every rule; null when the entry is no skip.
     *
     * @return array{paths: list<string>, rules: list<class-string<RectorInterface>>}|null
     */
    private function skip(string $at, mixed $value): array|null
    {
        $entry = $this->problems->entry($at, $value, self::FIELDS, 'a skip');

        if ($entry === null) {
            return null;
        }

        $paths = $this->skipPaths($at, $entry['paths'] ?? null);

        $rules = $this->rules($at, $entry['rules'] ?? null);

        $this->problems->reason($at, $entry['reason'] ?? null, 'Rector cannot change the code there', 'skip');

        return ['paths' => $paths, 'rules' => $rules];
    }

    /**
     * The paths of one skip as absolute ones, after checking each names something inside a path
     * the preset analyses, strictly, that exists.
     *
     * @return list<string>
     */
    private function skipPaths(string $at, mixed $value): array
    {
        $paths = [];

        foreach ($this->problems->strings($at, 'paths', $value, 'path', required: true) as $path) {
            $relative = Project::relative($path);

            if ($relative === null || $relative === '') {
                $this->problems->outside($at . '.paths', $path);

                continue;
            }

            $problem = $this->pathProblem($at, $path, $relative);

            if ($problem !== null) {
                $this->problems->add($problem);

                continue;
            }

            $paths[] = $this->project->root . '/' . $relative;
        }

        return $paths;
    }

    /** @return array<int|string, string|list<string>> */
    private function skips(mixed $settings): array
    {
        if ($settings === null) {
            return [];
        }

        if (! is_array($settings)) {
            $this->problems->add(sprintf('%s must be an object holding "skip".', self::AT));

            return [];
        }

        if ($settings !== [] && array_is_list($settings)) {
            $this->problems->add(sprintf('%s must be an object holding "skip".', self::AT));

            return [];
        }

        foreach (array_keys($settings) as $key) {
            if ($key === 'skip') {
                continue;
            }

            $this->problems->add(sprintf('%s.%s is no setting: the only one is "skip".', self::AT, $key));
        }

        $entries = $this->problems->list(self::AT . '.skip', $settings['skip'] ?? null, 'a list of skips');

        $skips = [];

        foreach (array_keys($entries) as $index) {
            $skip = $this->skip(sprintf('%s.skip[%d]', self::AT, $index), $entries[$index]);

            if ($skip === null) {
                continue;
            }

            $skips[] = $skip;
        }

        return $this->asWithSkip($skips);
    }
}
