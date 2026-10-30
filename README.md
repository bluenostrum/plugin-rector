# bluenostrum/plugin-rector

The Rector configuration every bluenostrum repository shares, and custom Rector rules that fix
what `bluenostrum/plugin-phpstan` reports.

## Installation

The package is private; declare it as a VCS repository next to `plugin-phpcs` and `plugin-phpstan`:

```json
"repositories": [
    {
        "type": "vcs",
        "url": "https://github.com/bluenostrum/plugin-rector"
    }
]
```

```bash
composer require --dev bluenostrum/plugin-rector
```

## Usage

`Preset::for(__DIR__)` is a repository's whole configuration: the shared sets, rules and skips,
over paths read from its `composer.json`. The repository adds only the skips that are its own,
fixtures among them.

```php
<?php

declare(strict_types=1);

use Bluenostrum\Rector\Preset;

return Preset::for(__DIR__)
    ->withSkip([
        __DIR__ . '/tests/Fixture/*',
    ]);
```

`for()` analyses:

- every `psr-4`, `psr-0`, `classmap` and `files` entry of `autoload` and `autoload-dev`, absolute
  ones as they are, and `bin/`, `config/` and `public/`; each once and only if it exists;
- the PHP files in the repository root (`withRootFiles()`);

and caches under `var/rector`. `exclude-from-classmap` entries are skipped. It refuses a
`composer.json` that maps the root itself (`""` or `./`, which would bring `vendor/` in), one
whose paths all are missing, and a run from any directory but the repository root, since Rector
reads the root files, the PHP version and the installed packages from where it runs.

- Do not call `withPaths()` on the result: it replaces the path list, the root files with it.
- Do not call `withPhpSets()`: the preset already does, and Rector refuses a second call. The PHP
  version comes from the repository's `composer.json`.
- `withSkip()` and `withRules()` add to the preset's; nothing a repository passes removes a
  preset rule except a skip.

`Preset::configure()` is the sets, rules and skips alone, for a configuration that sets its own
paths, root files and cache.

## What the preset enables

| Builder call | Value |
|---|---|
| `withPhpSets()` | Up to the `composer.json` PHP version |
| `withComposerBased()` | `doctrine`, `phpunit`, `symfony`: each rule applies only to the installed package version, so a repository without the package is unaffected |
| `withAttributesSets()` | `symfony`, `doctrine`, `phpunit` |
| `withPreparedSets()` | `deadCode`, `codeQuality`, `codingStyle`, `typeDeclarations`, `privatization`, `phpunitCodeQuality`, `phpunitNarrowAsserts`, `phpunitMockToStub`, `doctrineCodeQuality`, `symfonyCodeQuality` |
| `withRules()` | The rules below |
| `withSkip()` | `NoSetupWithParentCallOverrideRector`; `PreferPHPUnitThisCallRector`, which writes `$this->assertX()` where `plugin-phpstan` requires `Assert::assertX()`; `ContainerBuilderCompileEnvArgumentRector`, a Symfony 4.0 migration that would make a container compile resolve environment placeholders |

The `instanceOf`, `if` and `earlyReturn` prepared sets are not enabled: Rector deprecated them
and moved their rules into `codeQuality` and `codingStyle`. `DeclareStrictTypesRector` and
`PostIncDecToPreIncDecRector` are not enabled either: since Rector 2.8 they throw on the first
file they match. `SafeDeclareStrictTypesRector` (in `codeQuality`) adds `declare(strict_types=1)`
where it is safe, and `plugin-phpstan`'s `DeclareStrictTypesRule` reports the rest.

## Rules

Each rule fixes what a `plugin-phpstan` rule reports, so `rector process` repairs the code
PHPStan rejects. On code that already passes PHPStan they change nothing.

| Rule | Fixes | Rewrites |
|---|---|---|
| `AddDollarEndOnlyModifierRector` | `RequiredDollarEndOnlyRule` | Adds the `D` modifier to a regex ending in an unescaped `$`, where the PHPStan rule looks: `preg_match()`, `preg_match_all()`, `preg_grep()`, Webmozart `Assert::regex()` and its variants, and `PATTERN`/`*_PATTERN` class constants; only a quoted literal is rewritten, keeping its source text, so a pattern built from a variable, a concatenation or another constant is left alone |
| `AddForwardedSensitiveParameterRector` | `SensitiveParameterForwardingRule` | Adds `#[\SensitiveParameter]` to a parameter passed as is into a sensitive parameter, built-in callees included (their marks are read through PHP's reflection, so only extensions the running PHP loads are seen); the other direction, a marked parameter passed into an unmarked one, needs the callee changed and is left for PHPStan to report, as are nullsafe calls; a parameter a closure or arrow function forwards is marked too, unless the closure declares a parameter of the same name |
| `AddInheritedSensitiveParameterRector` | `SensitiveParameterInheritanceRule` | Adds `#[\SensitiveParameter]` to a parameter its parent class or an interface marks at the same position; a constructor is compared with interfaces only and a private parent method is skipped |
| `CastFunctionToCastRector` | `NoCastFunctionRule` | `intval($x)`, `floatval($x)`, `strval($x)` and `boolval($x)` to `(int)`, `(float)`, `(string)` and `(bool)`; `intval()` with a base, `settype()`, a first-class callable and a spread argument are left alone |
| `IsNullToIdenticalNullRector` | `NoIsNullRule` | `is_null($x)` to `$x === null`; a first-class callable or a spread argument is left alone |
| `InheritedAssertCallToAssertRector` | `NoInheritedAssertCallRule` | `$this->assertX()`, `self::`, `static::`, `parent::` and `SubClass::assertX()` to `\PHPUnit\Framework\Assert::assertX()` when `Assert` declares the method; a call on any other object, a test's own `assert*` helper and a first-class callable are left alone. phpcbf imports the name |
| `InterpolatedStringToSprintfRector` | `NoStringInterpolationRule` | `"Hello $name"` to `sprintf('Hello %s', $name)`: each interpolated expression becomes a `%s` argument in order and a literal `%` is doubled, so the string is the same; the format is single-quoted unless it holds a control character such as `\n`, and a heredoc becomes a nowdoc under the same label. `RemoveSoleValueSprintfRector` (in `codeQuality`) can then reduce `sprintf('%s', $name)` on a string to `$name` |

Rector's printer targets PHP 7.4 syntax, so an attribute added to a parameter lands on its own line
before it (`#[\SensitiveParameter]` then a newline, then `string $password`); phpcbf accepts the
layout and imports the name, but does not join the lines.
