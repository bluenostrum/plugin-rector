<?php

declare(strict_types=1);

use Bluenostrum\Rector\Rule\AddDollarEndOnlyModifierRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withRules([AddDollarEndOnlyModifierRector::class]);
