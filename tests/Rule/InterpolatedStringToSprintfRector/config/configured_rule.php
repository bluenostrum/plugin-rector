<?php

declare(strict_types=1);

use Bluenostrum\Rector\Rule\InterpolatedStringToSprintfRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withRules([InterpolatedStringToSprintfRector::class]);
