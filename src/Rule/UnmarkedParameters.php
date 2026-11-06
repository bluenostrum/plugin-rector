<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Rule;

use PhpParser\Node\Param;

use function count;

/**
 * The caller parameters not yet marked #[\SensitiveParameter], which a walk of the body removes
 * one by one as it marks them.
 *
 * @internal Not part of the package's API.
 */
final class UnmarkedParameters
{
    /** @param array<string, Param> $parameters by name */
    public function __construct(
        private array $parameters,
    ) {
    }

    public function count(): int
    {
        return count($this->parameters);
    }

    public function find(string $name): Param|null
    {
        return $this->parameters[$name] ?? null;
    }

    public function remove(string $name): void
    {
        unset($this->parameters[$name]);
    }
}
