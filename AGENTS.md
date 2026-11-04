# AGENTS.md

This file provides guidance to AI coding agents when working with code in this repository.

## Overview

This is the shared Rector package (`bluenostrum/plugin-rector`): a Composer plugin whose `composer rector` command runs Rector on the preset (`Bluenostrum\Rector\Preset`) over the repository, reading the repository's skips from its `composer.json`, and custom Rector rules. It has no runtime dependency on any other bluenostrum package.

## Commands

Every tool runs as a Composer command a sibling bluenostrum plugin provides, each owning its whole command line (no path or option narrows a run): `phpstan`, `psalm`, `phpunit`, `phpcs` (`--fix` runs phpcbf), `lint`, `deps`, `coverage`, `infection` (whole tree, CI, 100% MSI; `--diff` the files changed against `origin/main`). Also `composer audit`, `composer validate --strict`, `composer normalize --dry-run`. Composer never loads a root package as a plugin, so `rector` here is this repository's own script, a dry run on the shipped `config/rector.php`, the configuration the command runs in a consumer; `composer rector-fix` rewrites, and `composer fix` runs phpcs alone. A scoped run by hand goes to the tool itself on the configuration the commands write under `var/`: `vendor/bin/phpstan analyse -c var/phpstan.neon src/Rule`, `vendor/bin/psalm -c var/psalm.xml src/Rule`, `vendor/bin/phpunit -c var/phpunit.xml tests/Rule`, `vendor/bin/phpcbf --standard=var/phpcs.xml.dist src/Rule`, `vendor/bin/rector process src/Rule --dry-run --config config/rector.php`.

The tools read this repository's additions from `extra.bluenostrum` in `composer.json` (`exclude`, the paths no tool checks, which every tool plugin reads, leaving the rule fixtures out, and `dependency-analyser.ignore` and `psalm.suppress`, each entry scoped with a reason); the files `composer phpcs` and `composer phpstan` write from them go under `var/` on every run, so the root holds no tool file. The pipelines and the git hooks come from `bluenostrum/plugin-captainhook`; `extra.bluenostrum.captainhook.verify` adds `composer rector`, the own script, to `verify`.

| Command | Runs | Use |
|---|---|---|
| `composer install` | The dependencies, then the git hooks | Fresh checkout or worktree, before any pipeline |
| `composer verify` | `doctor`, then every tool in parallel; prints only failed logs and a summary line (`VERIFY_VERBOSE=1` for all) | An answer without a stamp |
| `composer pre-commit` | `verify`, skipped when the tree is unchanged since its last pass | Once before committing; the commit hook trusts its stamp |
| `composer pre-push` | `verify`, same stamp rule under its own stamp | Push hook |
| `composer ci` | Every tool serially, then full Infection | CI, on PHP 8.5 (`.github/workflows/test.yml`) |

### Validation Loop

Iterate with scoped runs of the tools, then run `composer pre-commit` once. Every step passes with zero errors.

## Architecture

- `src/Preset.php` — `Preset::configure()` returns a `RectorConfigBuilder` with the shared sets, rules and skips, and no paths. `Preset::for($root)` adds the paths `Project` reads from the repository's `composer.json`, the root files, the `var/rector` cache and the skips of `exclude-from-classmap` and of `Settings`, and refuses to run from any other directory than `$root`, because Rector reads the root files, PHP version and installed packages from its working directory. Both call `withPhpSets()`, which Rector allows once per builder, so consumers must not. A set, rule or skip belongs here only when it holds for every bluenostrum repository; a repository-specific skip, fixtures included, goes under `extra.bluenostrum.rector` in that repository's `composer.json`, this one's included: its `.php.inc` fixtures are no `.php`, but `AbstractRectorTestCase` writes each input as a `.php` file beside them while a test runs, which a parallel `verify` would otherwise pick up.
- `config/rector.php` — The configuration the package ships and the `rector` command points Rector at: `Preset::for(getcwd())`. Rector runs from the project root, whose `composer.json` holds the project's skips. This repository's own `rector` and `rector-fix` scripts run it too, so no `rector.php` sits at the root.
- `src/Composer/` — The Composer plugin (`Plugin`, `extra.class` in `composer.json`; the package's type is `composer-plugin`), its `Commands` capability and `RectorCommand`: `composer rector`, a dry run on `config/rector.php` that fails when a file would change, `--fix` rewriting the files, with `XDEBUG_MODE=off`; no argument or option a project could narrow the run with. `extra.bluenostrum.plugin` in `composer.json` declares the command and the settings key to `bluenostrum/plugin-captainhook`, whose `verify` runs it. `composer/composer` is a dev requirement, for the analysis and the tests: Composer provides its own classes to a plugin at run time, along with `symfony/console`. `tests/Composer/RectorCommandTest.php` lays a project out as a consumer installs the package and runs the command through `tests/Composer/run.php`, Composer's application with the plugin's commands added, since Composer activates installed packages only; `tests/Composer/PluginTest.php` covers the capability.
- `src/Settings.php`, `src/InvalidSettings.php` — `@internal`: validates `extra.bluenostrum.exclude` and `extra.bluenostrum.rector` and returns the `withSkip()` entries, the exclusions last (their problems too), or throws `InvalidSettings` with every problem at once, one line each with its fix, which Rector reports as a configuration error and changes nothing. A skip names a reason and paths; the non-wildcard prefix of each must exist and lie strictly inside a path the preset analyses, never covering one whole; a rule must be a `RectorInterface` class and always comes with paths, since a rule skipped without paths no longer runs. An exclusion names a reason and paths, each expanded with `glob()` (only `*` is a wildcard: `?` and `[` are escaped) to the files and directories it matches, skipped for every rule, a directory as `<directory>/*` since Rector skips a bare path as a prefix, siblings sharing its name included; it must match something and never be the root nor cover all of `bin`, `public`, `src` or `tests` (match the directory, or every entry directly inside it, dotfiles included), the contract every tool plugin shares. `tests/PresetTest.php` checks the boundary through Rector's own `PathSkipper`. `tests/SettingsTest.php` asserts each refusal's exact message and the skips valid settings make.
- `src/Project.php` — `@internal`: the project's `composer.json`, the autoload, autoload-dev and conventional paths `Preset::for()` analyses (`paths()`, `relativePaths()`), never one in the vendor directory, the `exclude-from-classmap` entries it skips, the settings under `extra.bluenostrum.rector` (`settings()`) and `extra.bluenostrum.exclude` (`exclude()`), and `relative()`, which normalises a path or refuses one that is absolute or climbs with `..`. Unexpected shapes in `composer.json` are ignored; a root mapping, missing paths and invalid JSON are refused with a `RuntimeException` naming the file. `tests/ProjectTest.php` covers it directly; `tests/PresetTest.php` checks the applied configuration in a separate process, since Rector keeps it in static state. Infection's timed-out mutants of the rules can leave `tests/Rule/*/Fixture/*.php` files behind: remove them before `verify`.
- `src/Rule/` — Custom rules under `Bluenostrum\Rector\Rule`. Each one fixes what a `bluenostrum/plugin-phpstan` rule reports, is named after the rewrite (`IsNullToIdenticalNullRector`), names the PHPStan rule it fixes in its class docblock, and is registered in the preset. On code that already passes PHPStan a rule must change nothing.
- `tests/Rule/<Rule>/` — One `AbstractRectorTestCase` per rule, with `config/configured_rule.php` registering only that rule and `Fixture/*.php.inc` files. A fixture holds the input, a `-----` line and the expected output; a fixture without `-----` asserts the rule leaves the input unchanged. Every rule has a fixture of what it must skip. An output that is not identical is compared as a format, where `%%` matches `%` and `%s` anything; what a fixture cannot pin is tested by calling `refactor()` on a node from `$this->make()`.
- `tests/PhpStanParityTest.php` — Runs the `plugin-phpstan` rule each fixer repairs (a `require-dev` dependency) over that fixer's fixtures: a rewrite fixture's input must be reported and its expected output must not, and in a skip fixture the lines the rule reports must be exactly those ending in `// left to PHPStan`. A new rule is added to its `RULES` map, which must pair every `src/Rule/*Rector.php`. The fixture halves are written to `var/parity/` and found through a Composer `ClassLoader` class map, under the case each half declares its classes in, since PHPStan's test reflection ignores `scanDirectories`; the loader does the include, so Psalm meets no path it cannot resolve.

### Rector API notes

- Rector 2.8 moved the rule documentation classes to `Rector\RuleDoc` (`RuleDefinition`, `CodeSample`); a rule implements `Rector\RuleDoc\Contract\DocumentedRuleInterface` for `getRuleDefinition()`.
- `refactor()` takes `Node` and narrows with `instanceof`, not a `@param` docblock, which Psalm reports as `MoreSpecificImplementedParamType`.
- `AbstractRector` receives its services through `autowire()` after construction; `extra.bluenostrum.psalm` suppresses `PropertyNotSetInConstructor` under `src/Rule` for that reason only.
- A rule that drops an expression (a receiver, an argument) must prove the expression has no side effect, or skip it.
- Check a Rector rule's class before adding it to the preset: Rector keeps deprecated rules as stubs that throw `ShouldNotHappenException` when they match (`DeclareStrictTypesRector`, `PostIncDecToPreIncDecRector`, `EncapsedStringsToSprintfRector`, `DisallowedEmptyRuleFixerRector`).

## Development Standards

- PHP 8.5.12+ with strict types
- The `Bluenostrum` coding standard of `bluenostrum/plugin-phpcs`
- PHPStan level max with the shared rules of `bluenostrum/plugin-phpstan` (its `extension.neon` brings the type-coverage extension) and 100% type coverage, Psalm level 1
- Rector from this package's own `Preset`
- All overriding methods use the `#[Override]` attribute
- Commit messages follow Conventional Commits; no AI credit in commits (enforced by the `commit-msg` hook from `bluenostrum/plugin-captainhook`)
