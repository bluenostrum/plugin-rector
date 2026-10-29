<?php

declare(strict_types=1);

use Bluenostrum\Rector\Rule\CastFunctionToCastRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withRules([CastFunctionToCastRector::class]);
