# AGENTS.md

This file provides guidance to AI coding agents when working with code in this repository.

## Overview

This is the shared Rector package (`bluenostrum/plugin-rector`): a preset (`Bluenostrum\Rector\Preset`) that every bluenostrum repository's `rector.php` starts from, and custom Rector rules. It has no runtime dependency on any other bluenostrum package.

## Commands

A composer script runs one tool and passes arguments through (`composer phpstan -- src/Rule`): `phpstan`, `psalm`, `phpunit`, `phpcs`, `phpcbf`, `rector` (dry run), `fix` (rector then phpcbf), `lint`, `deps` (the shared configuration of `bluenostrum/plugin-dependency-analyser`, with the ignores under `extra.bluenostrum.dependency-analyser` in `composer.json`), `coverage`, `infection` (whole tree, CI; the shared configuration of `bluenostrum/plugin-infection`, 100% MSI) and `infection-diff` (files changed against `origin/main`). Also `composer audit`, `composer validate --strict`, `composer normalize --dry-run`.

The pipelines and the git hooks come from `bluenostrum/plugin-captainhook` (`extra.captainhook.config` in `composer.json`). This repository runs the package's default pipelines, except `ci`, which `extra.bluenostrum.captainhook.ci` extends with `composer infection`.

| Command | Runs | Use |
|---|---|---|
| `composer install` | The dependencies, then the git hooks | Fresh checkout or worktree, before any pipeline |
| `vendor/bin/bluenostrum-dev check` | Every tool in parallel; prints only failed logs and a summary line (`CHECK_VERBOSE=1` for all) | An answer without a stamp |
| `vendor/bin/bluenostrum-dev pre-commit` | `check`, skipped when the tree is unchanged since its last pass | Once before committing; the commit hook trusts its stamp |
| `vendor/bin/bluenostrum-dev pre-push` | `check`, same stamp rule under its own stamp | Push hook |
| `vendor/bin/bluenostrum-dev ci` | Every tool serially, then full Infection | CI, on PHP 8.5 (`.github/workflows/test.yml`) |

### Validation Loop

Iterate with the scoped composer scripts, then run `vendor/bin/bluenostrum-dev pre-commit` once. Every step passes with zero errors.

## Architecture

- `src/Preset.php` — `Preset::configure()` returns a `RectorConfigBuilder` with the shared sets, rules and skips, and no paths. `Preset::for($root)` adds the paths `ProjectPaths` reads from the repository's `composer.json`, the root files and the `var/rector` cache, and refuses to run from any other directory than `$root`, because Rector reads the root files, PHP version and installed packages from its working directory. Both call `withPhpSets()`, which Rector allows once per builder, so consumers must not. A set, rule or skip belongs here only when it holds for every bluenostrum repository; a repository-specific skip, fixtures included, stays in that repository's `rector.php`. This repository's own `rector.php` uses `Preset::for()`.
- `src/ConfigurationGuard.php`, `src/ConfigurationAudit.php`, `src/ConfigurationReference.php` — The configuration guard. `Preset::for()` registers `bootstrap.php`, at the package root, as a bootstrap file, which Rector includes once `rector.php` is applied and whose exception it reports as a configuration error; a Rector rule would not do, since Rector creates rules where an exception escapes as a fatal error and a skip without paths removes a rule. Only the main process checks; Rector's parallel workers include the file with `worker` as their command. `ConfigurationReference` (`@internal`) builds the reference by applying `Preset::for()` alone to a fresh container, inside `isolated()`, which swaps Rector's static parameters and `RectorConfig::$recreated` through reflection and puts them back whatever happens; it also hands over Rector's `FilePathHelper`. `ConfigurationAudit` (`@internal`) compares the running parameters with the reference and returns one message per weakening, mirroring plugin-phpstan's; it judges skips on the real files of each path the reference analyses, cleaned up and matched as Rector does, and a skip of a class through the rule's lineage (`class_parents()`, `class_implements()`). A new Rector option is compared as a value or a list unless `ConfigurationAudit::UNCOMPARED` names it as the machine's or the run's; one whose entries only spare code is guarded like `Option::TYPE_GUARDED_CLASSES`. `tests/ConfigurationAuditTest.php` covers the comparison on hand-written parameters; `tests/ConfigurationGuardTest.php` applies real `rector.php` files inside `isolated()`, in the shared process, and runs `vendor/bin/rector` once. Infection's timed-out mutants of the rules can leave `tests/Rule/*/Fixture/*.php` files behind: remove them before `check`.
- `src/ProjectPaths.php` — `@internal`: the autoload, autoload-dev and conventional paths `Preset::for()` analyses, never one in the vendor directory, and the `exclude-from-classmap` entries it skips. Unexpected shapes in `composer.json` are ignored; a root mapping, missing paths and invalid JSON are refused with a `RuntimeException` naming the file. `tests/ProjectPathsTest.php` covers it directly; `tests/PresetTest.php` checks the applied configuration in a separate process, since Rector keeps it in static state.
- `src/Rule/` — Custom rules under `Bluenostrum\Rector\Rule`. Each one fixes what a `bluenostrum/plugin-phpstan` rule reports, is named after the rewrite (`IsNullToIdenticalNullRector`), names the PHPStan rule it fixes in its class docblock, and is registered in the preset. On code that already passes PHPStan a rule must change nothing.
- `tests/Rule/<Rule>/` — One `AbstractRectorTestCase` per rule, with `config/configured_rule.php` registering only that rule and `Fixture/*.php.inc` files. A fixture holds the input, a `-----` line and the expected output; a fixture without `-----` asserts the rule leaves the input unchanged. Every rule has a fixture of what it must skip. An output that is not identical is compared as a format, where `%%` matches `%` and `%s` anything; what a fixture cannot pin is tested by calling `refactor()` on a node from `$this->make()`.
- `tests/PhpStanParityTest.php` — Runs the `plugin-phpstan` rule each fixer repairs (a `require-dev` dependency) over that fixer's fixtures: a rewrite fixture's input must be reported and its expected output must not, and in a skip fixture the lines the rule reports must be exactly those ending in `// left to PHPStan`. A new rule is added to its `RULES` map, which must pair every `src/Rule/*Rector.php`. The fixture halves are written to `var/parity/` and found through an autoloader, since PHPStan's test reflection ignores `scanDirectories`.

### Rector API notes

- Rector 2.8 moved the rule documentation classes to `Rector\RuleDoc` (`RuleDefinition`, `CodeSample`); a rule implements `Rector\RuleDoc\Contract\DocumentedRuleInterface` for `getRuleDefinition()`.
- `refactor()` takes `Node` and narrows with `instanceof`, not a `@param` docblock, which Psalm reports as `MoreSpecificImplementedParamType`.
- `AbstractRector` receives its services through `autowire()` after construction; `psalm.xml` suppresses `PropertyNotSetInConstructor` under `src/Rule` for that reason only.
- A rule that drops an expression (a receiver, an argument) must prove the expression has no side effect, or skip it.
- Check a Rector rule's class before adding it to the preset: Rector keeps deprecated rules as stubs that throw `ShouldNotHappenException` when they match (`DeclareStrictTypesRector`, `PostIncDecToPreIncDecRector`, `EncapsedStringsToSprintfRector`, `DisallowedEmptyRuleFixerRector`).

## Development Standards

- PHP 8.5.12+ with strict types
- The `Bluenostrum` coding standard of `bluenostrum/plugin-phpcs`
- PHPStan level max with the shared rules of `bluenostrum/plugin-phpstan` (its `extension.neon` brings the type-coverage extension) and 100% type coverage, Psalm level 1
- Rector from this package's own `Preset`
- All overriding methods use the `#[Override]` attribute
- Commit messages follow Conventional Commits; no AI credit in commits (enforced by the `commit-msg` hook from `bluenostrum/plugin-captainhook`)
