<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests;

use function strtolower;

/**
 * The file declaring each class of a PhpStanParityTest fixture half, which the
 * test's autoloader reads; class names compare case-insensitively, as in PHP.
 */
final class FixtureClassFiles
{
    /** @var array<string, string> */
    private array $files = [];

    public function add(string $class, string $file): void
    {
        $this->files[strtolower($class)] = $file;
    }

    public function fileOf(string $class): string|null
    {
        return $this->files[strtolower($class)] ?? null;
    }
}
