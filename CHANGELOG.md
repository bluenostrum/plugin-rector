# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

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

[Unreleased]: https://github.com/bluenostrum/plugin-rector/compare/1.2.2...HEAD
[1.2.2]: https://github.com/bluenostrum/plugin-rector/compare/1.2.1...1.2.2
[1.2.1]: https://github.com/bluenostrum/plugin-rector/compare/1.2.0...1.2.1
[1.2.0]: https://github.com/bluenostrum/plugin-rector/compare/1.1.0...1.2.0
[1.1.0]: https://github.com/bluenostrum/plugin-rector/compare/1.0.0...1.1.0
[1.0.0]: https://github.com/bluenostrum/plugin-rector/releases/tag/1.0.0
