# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- The repository develops against the other bluenostrum plugins' latest releases.

## [3.1.0] - 2026-12-31

### Changed

- Requires `bluenostrum/plugin-composer` `^2.0.1`, and the repository develops against the other bluenostrum plugins' latest releases.
- Requires Rector 2.9.8 (`rector/rector` `^2.9.8`), up from `^2.9.3`. The preset no longer calls `withAttributesSets()`, which Rector 2.9.8 deprecates: `withComposerBased()` now converts the Symfony, Doctrine and PHPUnit annotations to attributes, by the installed package version.

## [3.0.1] - 2026-12-27

### Changed

- Requires `bluenostrum/plugin-composer` `^2.0.0`, and the repository develops against the other bluenostrum plugins' public releases.

### Security

- Requires PHP 8.6.1 (`^8.6.1`), up from `^8.6`, so the package no longer installs on PHP 8.6.0, whose security vulnerabilities 8.6.1 fixes.

## [3.0.0] - 2026-12-17

### Added

- The package metadata names its homepage, issue tracker, source and security policy, and keywords for Packagist search.

### Changed

- Released publicly on Packagist under the MIT licence; it was proprietary.
- Every dependency installs from Packagist: the bluenostrum.com Composer repository is gone, and CI needs no private access token.
- Requires `bluenostrum/plugin-composer` `^1.2.1 || ^2.0`: 2.0.0 is the same code as 1.2.1, released under the MIT licence.
- Follows `bluenostrum/plugin-phpstan` 3.0's identifiers: `CastFunctionToCastRector` fixes `bluenostrum.function.castFunction` and `IsNullToIdenticalNullRector` `bluenostrum.function.isNull`. The repository develops against plugin-phpstan `^3.0`, whose rules the parity test imports from their new namespaces.

### Fixed

- `rector/rector` is required at `^2.9.3` and `phpstan/phpstan` at `^2.4`. Rector releases before 2.9.3 bundle a `phpstan/phpdoc-parser` older than the one PHPStan 2.4 reads, so PHPStan failed with a `TypeError` when both ran in one process; every Rector 2.9 release requires PHPStan 2.4.

## [2.3.2] - 2026-12-11

### Changed

- The development requirements move to `phpunit/phpunit` `^13.5.2`, `symfony/console` and `symfony/process` `^8.2.1` and `webmozart/assert` `^2.6`. The repository is tested against `rector/rector` 2.9.4 and `phpstan/phpstan` 2.4.0, within the unchanged constraints.
- The Psalm stub in `resources/stubs/rector.php` also declares Rector's `RectorTestInterface` `@psalm-cli-only`, so Psalm no longer reports a rule test's `provideConfigFilePath()` as `CliOnlyCall`.
- CI runs on `actions/checkout` v7 and `actions/cache` v6.

### Security

- The development requirement on `composer/composer` is `^2.11.4`, which fixes GHSA-9hpw-685q-356f and GHSA-374h-4mh9-7rpm.

## [2.3.1] - 2026-11-23

### Changed

- Requires `bluenostrum/plugin-composer` `^1.2.0`, its PHP 8.6 release.
- The development requirements move to the bluenostrum plugins' PHP 8.6 releases, `bluenostrum/plugin-phpstan` `^2.6.0` among them, which brings PHPStan 2.3.7, the first release whose `phpstan_turbo` extension loads on PHP 8.6. A root `extension.neon`, included under `extra.bluenostrum.phpstan.includes` and left out of the package, loads Rector's bundled autoloader as a `bootstrapFiles` entry, so PHPStan no longer includes Rector's `DocumentedRuleInterface` twice while analysing the rules.

## [2.3.0] - 2026-11-20

### Changed

- Requires PHP 8.6 (`^8.6`), up from 8.5.12; CI runs on 8.6.
- The development requirements move to `bluenostrum/plugin-phpunit` `^1.2`, whose `composer coverage`, which `composer ci` now runs, fails unless the tests execute every line of `src/`. The package is covered to the line.
- `RectorCommand` takes an optional `ProcessExecutor`, so a test runs the command in process and reads what Rector printed; Composer's own runs Rector otherwise. The command tests run in process, since coverage follows no child process, and `tests/Composer/run.php` is gone. `symfony/console` is a development requirement, for the tests' `CommandTester`.
- Each rule's test runs the code samples of its `getRuleDefinition()` through it, so the documentation shows what the rule does.
- `SensitiveParameterMarker::isMarked()` takes PHPStan's `ExtendedParameterReflection`, and `AddForwardedSensitiveParameterRector` reads a callee only when PHPStan resolves it to a function or an `ExtendedMethodReflection`, which every method it resolves is; the rewrites do not change.

## [2.2.1] - 2026-11-05

### Changed

- The development requirements move to the current bluenostrum plugins, `bluenostrum/plugin-phpstan` `^2.4.0` among them. `PhpStanParityTest` names each plugin-phpstan rule by the error identifier it reports, since 2.4.0 replaced `NoCastFunctionRule` and `NoIsNullRule` with `ForbiddenFunctionRule` registrations; `CastFunctionToCastRector` and `IsNullToIdenticalNullRector` fix `bluenostrum.castFunction.forbidden` and `bluenostrum.isNull.forbidden` as before.

### Fixed

- The preset no longer turns on the `earlyReturn` and `instanceOf` sets 2.2.0 added: Rector deprecated both and left them empty, having moved their rules into `codeQuality` and `typeDeclarations`, which the preset already turns on. `composer rector --fix` rewrites the same code, the `else` branches `NoElseRule` and `NoElseIfRule` report included.

## [2.2.0] - 2026-11-05

### Changed

- `PhpStanParityTest` finds the fixture halves it writes through a Composer `ClassLoader` class map in place of its own autoloader, so the repository drops its Psalm `UnresolvableInclude` suppression and `FixtureClassFiles`.
- The repository drops its last Psalm suppression, `PropertyNotSetInConstructor` over all of `src/Rule`: a stub declares `AbstractRector`'s autowired services nullable instead, so a rule's own uninitialised property is reported again.
- The package requires `bluenostrum/plugin-composer`, at run time since the preset reads the project inside Rector, and reads the project through it: `composer.json`, the settings problems and `extra.bluenostrum.exclude` come from the one copy every tool plugin shares, in place of this package's own `Project`, `InvalidSettings` and exclusion checks. `Preset::for()` throws `Bluenostrum\Composer\InvalidSettings` where it threw `Bluenostrum\Rector\InvalidSettings`. Every message stays as it was.
- `AutoloadPaths` reads `composer.json` through `bluenostrum/plugin-composer`'s `Values`, which needs `^1.1`, in place of the package's own copies; the paths analysed do not change.
- The preset turns on Rector's `earlyReturn` and `instanceOf` sets, so `composer rector --fix` rewrites the `else` branches `bluenostrum/plugin-phpstan`'s `NoElseRule` and `NoElseIfRule` only report, and simplifies `instanceof` checks. A repository's `composer rector` fails until it takes the rewrites once with `--fix`.

## [2.1.0] - 2026-11-04

### Added

- `extra.bluenostrum.exclude`, the paths that hold no code to check, listed once for every bluenostrum tool plugin: each entry names `paths` and a `reason`, and Rector skips every file or directory a path matches for every rule. Only `*` is a wildcard, within one path segment. A directory is skipped as `<directory>/*`: every file under it, those written into it later included, and no sibling that only starts with its name. The preset refuses, with every problem at once and after those of `extra.bluenostrum.rector`, an exclude that is no list, an entry that is no object of `paths` and `reason`, a missing reason or paths, and a path that is absolute, climbs with `..`, is the root, matches nothing, or covers all of `bin`, `public`, `src` or `tests` by matching the directory or every entry directly inside it.

## [2.0.0] - 2026-11-04

### Changed

- The package is a Composer plugin providing `composer rector`: Rector on the package's `config/rector.php`, which is `Preset::for()` over the repository Rector runs from, as a dry run that fails when a file would change, or with `--fix` rewriting the files. The command line is the package's, so nothing narrows the run; a repository deletes its `rector.php` and its `rector` script and allows the plugin in `config.allow-plugins`. `extra.bluenostrum.plugin` declares the command and the settings key to `bluenostrum/plugin-captainhook`.
- A repository's skips move from `rector.php` to `extra.bluenostrum.rector.skip` in `composer.json`: each entry names a reason, the paths it covers and, to skip some rules only, their classes. The preset refuses, with every problem at once, a skip without a reason or paths, a path outside the project, missing, in no analysed path or covering one whole, a pattern that starts at all of one, and a rule that is no Rector rule class; Rector then stops with a configuration error and changes nothing. `Preset::for()` takes no `withSkip()` from a repository any more, since no repository writes a `rector.php`.
- `ProjectPaths` is `Project`, which also reads the settings.
- The repository itself takes the other tools from the sibling plugins at 2.0, as its consumers do: the scripts and the hand-written `phpcs.xml.dist` and `phpstan.neon` are gone, and its own `rector` script, a dry run on the shipped `config/rector.php`, is joined by `rector-fix`; the root `rector.php` is gone.
- The repository runs Psalm through `bluenostrum/plugin-psalm`: `psalm.xml` is gone, and what it added to the shared configuration lives under `extra.bluenostrum.psalm` in `composer.json`. The plugin brings Psalm 7 itself, so `vimeo/psalm` leaves `require-dev`.
- The repository runs PHPUnit through `bluenostrum/plugin-phpunit`: `phpunit.xml.dist` is gone, its suites and settings live under `extra.bluenostrum.phpunit` in `composer.json`, and the plugin brings PHPUnit itself; `phpunit/phpunit` stays in `require-dev` only because the rules name PHPUnit classes in production code.

### Removed

- `ConfigurationGuard`, `ConfigurationAudit`, `ConfigurationReference` and `bootstrap.php`: with the configuration owned by the package and the skips validated as they are read, there is no weaker configuration left to detect.

## [1.3.0] - 2026-11-03

### Added

- `ConfigurationGuard` fails Rector, as a configuration error before it reads a file, when the configuration a repository runs it with is weaker than `Preset::for()` alone in the same repository. It compares every parameter Rector holds once `rector.php` is applied with those the preset alone gives a fresh container, built at run time so the reference follows the repository's PHP version and installed packages:
  - every rule of the preset runs: a rule skipped without paths, or every rule of a skipped interface or parent class, is reported; more rules are fine;
  - every rule the preset runs keeps the configuration it gives it, its defaults included;
  - every other setting keeps its value, or is switched on where that makes Rector change more (imports, final classes); the PHP version stays the one `composer.json` requires; parallelism, cache and memory stay the repository's;
  - the lists keep the preset's entries, and the type-guarded classes add none;
  - no skip, alone or with others, leaves a rule of the preset, or every rule, out of all of a path the preset analyses, beyond what the preset's own skips leave out; skips are judged on the files each path holds, cleaned up and matched by Rector's own `FilePathHelper` and `FileInfoMatcher`.

  `Preset::for()` registers the package's `bootstrap.php` as a bootstrap file, which only Rector's main process checks; `Preset::configure()` carries no guard.

### Changed

- `Preset::for()` leaves out the `autoload` and `autoload-dev` entries that point into the vendor directory (`config.vendor-dir`, `vendor/` by default), such as a `files` entry that loads a dependency's bootstrap for the tests.
- `symfony/process` is a dev requirement, for the test that runs Rector against a weakened configuration.
- The package is analysed with Psalm 7.

## [1.2.2] - 2026-11-02

### Changed

- `CastFunctionToCastRector`, `IsNullToIdenticalNullRector` and `AddForwardedSensitiveParameterRector` read a call's arguments in a way plugin-phpstan 1.31's offset checks can verify; what they rewrite is unchanged.

## [1.2.1] - 2026-10-30

### Changed

- The rules are split into smaller methods to stay within the complexity ceilings of the `Bluenostrum` coding standard; what they rewrite is unchanged.

## [1.2.0] - 2026-10-30

### Added

- `Preset::for($root)`, a repository's whole Rector configuration: `Preset::configure()`'s sets, rules and skips over every `psr-4`, `psr-0`, `classmap` and `files` entry of the `composer.json` `autoload` and `autoload-dev` sections and the `bin/`, `config/` and `public/` directories that exist, the root files, and a cache under `var/rector`; `exclude-from-classmap` entries are skipped. A repository's `rector.php` shrinks to `Preset::for(__DIR__)` and the skips that are its own, fixtures included.
- `Preset::for()` refuses a run from any directory but `$root`, a `composer.json` mapping the root itself, one whose paths all are missing, and invalid JSON, each with a `RuntimeException` naming the cause.

## [1.1.0] - 2026-10-29

### Added

- `CastFunctionToCastRector`, the fixer for plugin-phpstan's `NoCastFunctionRule`: `intval($x)`, `floatval($x)`, `strval($x)` and `boolval($x)` become `(int) $x`, `(float) $x`, `(string) $x` and `(bool) $x`. Only single-argument calls are rewritten.
- `AddInheritedSensitiveParameterRector`, the fixer for the `#[\SensitiveParameter]` inheritance rule: a parameter marked by a parent class or interface is marked on the overriding method too.
- `AddForwardedSensitiveParameterRector`, the fixer for the `#[\SensitiveParameter]` forwarding rule: a parameter passed as is into a `#[\SensitiveParameter]` parameter, including from a closure, is marked too.
- `AddDollarEndOnlyModifierRector`, the fixer for plugin-phpstan's `RequiredDollarEndOnlyRule`: a regex ending in an unescaped `$` gains the `D` modifier.
- `InterpolatedStringToSprintfRector`, the fixer for plugin-phpstan's `NoStringInterpolationRule`: `"Hello $name"` becomes `sprintf('Hello %s', $name)`.
- All five rules are registered in `Preset::configure()`, so consumers of the preset get them automatically.

### Known limitations

- Rector's printer places an added `#[\SensitiveParameter]` attribute on its own line before the parameter.

## [1.0.0] - 2026-10-28

Initial release: `Preset::configure()` with `InheritedAssertCallToAssertRector` and `IsNullToIdenticalNullRector`.

[Unreleased]: https://github.com/bluenostrum/plugin-rector/compare/3.1.0...HEAD
[3.1.0]: https://github.com/bluenostrum/plugin-rector/compare/3.0.1...3.1.0
[3.0.1]: https://github.com/bluenostrum/plugin-rector/compare/3.0.0...3.0.1
[3.0.0]: https://github.com/bluenostrum/plugin-rector/compare/2.3.2...3.0.0
[2.3.2]: https://github.com/bluenostrum/plugin-rector/compare/2.3.1...2.3.2
[2.3.1]: https://github.com/bluenostrum/plugin-rector/compare/2.3.0...2.3.1
[2.3.0]: https://github.com/bluenostrum/plugin-rector/compare/2.2.1...2.3.0
[2.2.1]: https://github.com/bluenostrum/plugin-rector/compare/2.2.0...2.2.1
[2.2.0]: https://github.com/bluenostrum/plugin-rector/compare/2.1.0...2.2.0
[2.1.0]: https://github.com/bluenostrum/plugin-rector/compare/2.0.0...2.1.0
[2.0.0]: https://github.com/bluenostrum/plugin-rector/compare/1.3.0...2.0.0
[1.3.0]: https://github.com/bluenostrum/plugin-rector/compare/1.2.2...1.3.0
[1.2.2]: https://github.com/bluenostrum/plugin-rector/compare/1.2.1...1.2.2
[1.2.1]: https://github.com/bluenostrum/plugin-rector/compare/1.2.0...1.2.1
[1.2.0]: https://github.com/bluenostrum/plugin-rector/compare/1.1.0...1.2.0
[1.1.0]: https://github.com/bluenostrum/plugin-rector/compare/1.0.0...1.1.0
[1.0.0]: https://github.com/bluenostrum/plugin-rector/releases/tag/1.0.0
