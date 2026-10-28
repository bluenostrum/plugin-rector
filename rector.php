<?php

declare(strict_types=1);

use Bluenostrum\Rector\Preset;

return Preset::configure()
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    ->withRootFiles()
    ->withCache(__DIR__ . '/var/rector')
    ->withSkip([
        __DIR__ . '/tests/Rule/*/Fixture/*',
    ]);
