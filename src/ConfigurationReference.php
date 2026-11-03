<?php

declare(strict_types=1);

namespace Bluenostrum\Rector;

use Rector\Config\RectorConfig;
use Rector\Configuration\Option;
use Rector\Configuration\Parameter\SimpleParameterProvider;
use Rector\DependencyInjection\LazyContainerFactory;
use Rector\FileSystem\FilePathHelper;
use Rector\Php\PhpVersionResolver\ComposerJsonPhpVersionResolver;
use ReflectionProperty;

use function is_array;

/**
 * What Preset::for() alone gives the project Rector runs in: Rector's parameters, its defaults
 * included and nothing of the project's rector.php, and Rector's own FilePathHelper, which
 * normalizes path skips as Rector does.
 *
 * Built when Rector runs, in the project, not generated ahead: the rules the preset registers
 * depend on the project's PHP version and installed packages. Rector keeps its parameters, and
 * whether a configuration builder was created before, in static state with no way to list or
 * reset them, so both are swapped through reflection while the reference is built and put back
 * after, whatever happens. Rector's caches of what it read from composer.json stay filled.
 *
 * @internal Not part of the package's API; ConfigurationGuard is.
 */
final readonly class ConfigurationReference
{
    /** @param array<array-key, mixed> $parameters */
    public function __construct(
        public array $parameters,
        public FilePathHelper $filePathHelper,
    ) {
    }

    /** @return array<array-key, mixed> */
    private static function arrayOf(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * $build run on a Rector with no parameters and no configuration builder created yet; the
     * running parameters and builder state are put back after.
     *
     * @param callable(): T $build
     *
     * @return T
     *
     * @template T
     */
    public static function isolated(callable $build): mixed
    {
        $parameters = new ReflectionProperty(SimpleParameterProvider::class, 'parameters');
        $recreated  = new ReflectionProperty(RectorConfig::class, 'recreated');
        $running    = self::arrayOf($parameters->getValue());
        $created    = match ($recreated->getValue()) {
            true => true,
            false => false,
            default => null,
        };

        try {
            $parameters->setValue(null, []);
            $recreated->setValue(null, null);

            return $build();
        } finally {
            $parameters->setValue(null, $running);
            $recreated->setValue(null, $created);
        }
    }

    /**
     * Preset::for($root) applied the way Rector applies a rector.php, to a fresh container. The
     * preset leaves the PHP version to composer.json, which Preset::for() requires; the version
     * Rector reads from it is recorded as set.
     */
    public static function of(string $root): self
    {
        return self::isolated(static function () use ($root): self {
            $container = new LazyContainerFactory()->create();
            Preset::for($root)($container);

            $parameters = self::running();

            $parameters[Option::PHP_VERSION_FEATURES] = ComposerJsonPhpVersionResolver::resolve(
                $root . '/composer.json',
            );

            return new self($parameters, $container->make(FilePathHelper::class));
        });
    }

    /**
     * The parameters Rector runs with.
     *
     * @return array<array-key, mixed>
     */
    public static function running(): array
    {
        return self::arrayOf(new ReflectionProperty(SimpleParameterProvider::class, 'parameters')->getValue());
    }
}
