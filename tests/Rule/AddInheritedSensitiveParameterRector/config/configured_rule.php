<?php

declare(strict_types=1);

use Bluenostrum\Rector\Rule\AddInheritedSensitiveParameterRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withRules([AddInheritedSensitiveParameterRector::class]);
