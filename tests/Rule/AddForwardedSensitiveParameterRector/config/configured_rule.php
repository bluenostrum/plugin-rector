<?php

declare(strict_types=1);

use Bluenostrum\Rector\Rule\AddForwardedSensitiveParameterRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withRules([AddForwardedSensitiveParameterRector::class]);
