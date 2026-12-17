# bluenostrum/plugin-rector

A Rector preset, custom Rector rules that fix what `bluenostrum/plugin-phpstan` reports, and the
`composer rector` command that runs the preset. Use them two ways: add the rules, or the preset's
sets, rules and skips through `Preset::configure()`, to your own `rector.php`, or let the
`composer rector` command run the whole preset over the paths read from the project's
`composer.json`.

## Before you adopt it

The package is published under the MIT licence. It is opinionated by design:

- The rules ask nothing of the project: add one to your own `rector.php` and it runs on whatever
  paths the project already has.
- `composer rector` owns the whole configuration: the PHP sets up to the project's PHP version, the dead-code,
  code-quality, coding-style, typing and privatization sets, and the custom rules. A project skips
  rules on the paths it names under `extra.bluenostrum.rector` in `composer.json`, each with its
  reason, but no setting switches a rule off for the whole project. An existing codebase should
  expect a large first diff; review it before `composer rector --fix`.
- It works on its own: require it and run `composer rector`. With
  `bluenostrum/plugin-captainhook`, it also runs in the shared `composer verify` pipeline and git
  hooks.
- It needs PHP 8.6 and Composer 2.6 or later.

## Installation

```bash
composer require --dev bluenostrum/plugin-rector
```

The package is a Composer plugin; allow it in `config.allow-plugins`, through the
`bluenostrum/plugin-*` pattern that covers every bluenostrum plugin, and delete the repository's
`rector.php` and its `rector` script, which the command replaces:

```json
"config": {
    "allow-plugins": {
        "bluenostrum/plugin-*": true
    }
}
```

## Rules on their own

The rules are classes under `Bluenostrum\Rector\Rule`, listed in [Rules](#rules). Add the ones you
want to your own `rector.php`:

```php
use Bluenostrum\Rector\Rule\CastFunctionToCastRector;
use Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([__DIR__ . '/src', __DIR__ . '/tests'])
    ->withRules([
        CastFunctionToCastRector::class,
        IsNullToIdenticalNullRector::class,
    ]);
```

`Preset::configure()` is the sets, rules and skips alone, for a configuration that sets its own
paths, root files and cache:

```php
use Bluenostrum\Rector\Preset;

return Preset::configure()
    ->withPaths([__DIR__ . '/src', __DIR__ . '/tests']);
```

- Call `withPaths()` on `configure()` only, never on the result of `for()`: it replaces the path
  list, the root files with it.
- Do not call `withPhpSets()`: the preset already does, and Rector refuses a second call. The PHP
  version comes from the repository's `composer.json`.

The package is a Composer plugin. To use the rules without the command, deny the plugin in
`config.allow-plugins` (`"bluenostrum/plugin-rector": false`): Composer installs it without
loading it. `bluenostrum/plugin-captainhook`'s `doctor` refuses a `rector.php` at the root, so use
the rules this way only in a project without that package.

## Usage

```bash
composer rector        # a dry run: fails, with the diff, when a file would change
composer rector --fix  # rewrites the files
```

The command runs Rector from the repository root on the package's `config/rector.php`, which is
`Preset::for()` over the repository: the shared sets, rules and skips, over the paths read from the
repository's `composer.json`, and the repository's own skips, read from the same file. Nothing on
the command line is the repository's, so nothing narrows the run.

`Preset::for()` analyses:

- every `psr-4`, `psr-0`, `classmap` and `files` entry of `autoload` and `autoload-dev`, absolute
  ones as they are, and `bin/`, `config/` and `public/`; each once, only if it exists, and never
  one in the vendor directory (`config.vendor-dir`, `vendor/` by default), whose files are the
  dependencies' to change;
- the PHP files in the repository root (`withRootFiles()`);

and caches under `var/rector`. `exclude-from-classmap` entries are skipped. It refuses a
`composer.json` that maps the root itself (`""` or `./`, which would bring `vendor/` in), one
whose paths all are missing, and a run from any directory but the repository root, since Rector
reads the root files, the PHP version and the installed packages from where it runs.

## Settings

What a repository must keep as it is, fixtures among it, goes under
`extra.bluenostrum.rector.skip` in `composer.json`, one entry per reason:

```json
"extra": {
    "bluenostrum": {
        "rector": {
            "skip": [
                {
                    "paths": ["tests/Fixture/*"],
                    "reason": "The fixtures hold input and expected output; they are not code to rewrite."
                },
                {
                    "rules": ["Rector\\Php81\\Rector\\Property\\ReadOnlyPropertyRector"],
                    "paths": ["src/Domain/EventRecordingAggregateRoot.php"],
                    "reason": "The promoted id must stay writable for Doctrine hydration."
                }
            ]
        }
    }
}
```

| Field | Holds |
|---|---|
| `paths` | Paths or patterns, relative to the root, Rector leaves alone; a pattern matches as `withSkip()` matches it |
| `rules` | The rule classes skipped on those paths; left out, every rule is |
| `reason` | Why Rector cannot change the code there |

The preset refuses, with every problem at once, settings that would weaken it; Rector then stops
with a configuration error and changes nothing:

- A skip without `reason`, or without `paths`: a rule skipped without paths no longer runs.
- A path that is absolute, climbs out with `..`, does not exist, lies in no path the preset
  analyses, or covers one whole (`src`, `tests/*`); a pattern starts inside a directory of an
  analysed path (`tests/Fixture/*`, not `tests/*` or `*Fixture*`).
- A rule that is no Rector rule class.
- A field or setting it does not know.

### Paths no tool checks

A path that holds no code to check, such as fixtures, generated files or a test project, goes
once under `extra.bluenostrum.exclude`, which every bluenostrum tool plugin reads, instead of once
per tool:

```json
"extra": {
    "bluenostrum": {
        "exclude": [
            {
                "paths": ["tests/Fixture", "resources/generated/*.php"],
                "reason": "Fixtures and generated code hold nothing to check."
            }
        ]
    }
}
```

Each exclusion holds `paths`, relative to the root, and the `reason` they hold no code to check.
Only `*` is a wildcard, matching any characters within one path segment, never across `/`; a `?`
or `[` stands for itself. A directory excludes what lies below it, never a sibling sharing its
name: `tests/Fixture` leaves `tests/FixtureTest.php` and `tests/Fixtures/` alone.

Each path or pattern is expanded against the root when Rector starts, and each file or directory
it matches is skipped for every rule, as a skip without `rules` does. A directory is passed to
Rector as `<directory>/*`, so every file under it is skipped, one written into it later included,
such as the input `AbstractRectorTestCase` writes beside a fixture.

The preset refuses, after the problems of the other settings, and Rector stops with a
configuration error:

- An `exclude` that is no list, an exclusion that is no object of `paths` and `reason`, one
  without either or with a field it does not know, and a path or reason that is blank.
- A path that is absolute or climbs out with `..`, is the whole project (`.`), or matches nothing.
- A path that covers a layout directory, `bin`, `public`, `src` or `tests`, one problem each:
  one that is the directory, or matches every file and directory directly inside it, dotfiles
  included (`src/*`, or `src/*.php` when `src` holds PHP files only).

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

Each rule fixes what a `plugin-phpstan` rule reports, so `composer rector --fix` repairs the code
PHPStan rejects. On code that already passes PHPStan they change nothing.

| Rule | Fixes | Rewrites |
|---|---|---|
| `AddDollarEndOnlyModifierRector` | `RequiredDollarEndOnlyRule` | Adds the `D` modifier to a regex ending in an unescaped `$`, where the PHPStan rule looks: `preg_match()`, `preg_match_all()`, `preg_grep()`, Webmozart `Assert::regex()` and its variants, and `PATTERN`/`*_PATTERN` class constants; only a quoted literal is rewritten, keeping its source text, so a pattern built from a variable, a concatenation or another constant is left alone |
| `AddForwardedSensitiveParameterRector` | `SensitiveParameterForwardingRule` | Adds `#[\SensitiveParameter]` to a parameter passed as is into a sensitive parameter, built-in callees included (their marks are read through PHP's reflection, so only extensions the running PHP loads are seen); the other direction, a marked parameter passed into an unmarked one, needs the callee changed and is left for PHPStan to report, as are nullsafe calls; a parameter a closure or arrow function forwards is marked too, unless the closure declares a parameter of the same name |
| `AddInheritedSensitiveParameterRector` | `SensitiveParameterInheritanceRule` | Adds `#[\SensitiveParameter]` to a parameter its parent class or an interface marks at the same position; a constructor is compared with interfaces only and a private parent method is skipped |
| `CastFunctionToCastRector` | `ForbiddenFunctionRule` (`bluenostrum.castFunction.forbidden`) | `intval($x)`, `floatval($x)`, `strval($x)` and `boolval($x)` to `(int)`, `(float)`, `(string)` and `(bool)`; `intval()` with a base, `settype()`, a first-class callable and a spread argument are left alone |
| `IsNullToIdenticalNullRector` | `ForbiddenFunctionRule` (`bluenostrum.isNull.forbidden`) | `is_null($x)` to `$x === null`; a first-class callable or a spread argument is left alone |
| `InheritedAssertCallToAssertRector` | `NoInheritedAssertCallRule` | `$this->assertX()`, `self::`, `static::`, `parent::` and `SubClass::assertX()` to `\PHPUnit\Framework\Assert::assertX()` when `Assert` declares the method; a call on any other object, a test's own `assert*` helper and a first-class callable are left alone. phpcbf imports the name |
| `InterpolatedStringToSprintfRector` | `NoStringInterpolationRule` | `"Hello $name"` to `sprintf('Hello %s', $name)`: each interpolated expression becomes a `%s` argument in order and a literal `%` is doubled, so the string is the same; the format is single-quoted unless it holds a control character such as `\n`, and a heredoc becomes a nowdoc under the same label. `RemoveSoleValueSprintfRector` (in `codeQuality`) can then reduce `sprintf('%s', $name)` on a string to `$name` |

Rector's printer targets PHP 7.4 syntax, so an attribute added to a parameter lands on its own line
before it (`#[\SensitiveParameter]` then a newline, then `string $password`); phpcbf accepts the
layout and imports the name, but does not join the lines.

Each rule's tests run the code sample of its `getRuleDefinition()` through it, so the sample shows
what the rule does, the line the printer breaks aside.

## With plugin-captainhook

`extra.bluenostrum.plugin` in this package's `composer.json` declares the settings key, `rector`,
and the command to `bluenostrum/plugin-captainhook`, whose `composer verify` runs
`composer rector`.
