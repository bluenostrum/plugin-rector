<?php

declare(strict_types=1);

use Bluenostrum\Rector\Rule\IsNullToIdenticalNullRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withRules([IsNullToIdenticalNullRector::class]);
