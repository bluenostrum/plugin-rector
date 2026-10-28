<?php

declare(strict_types=1);

use Bluenostrum\Rector\Rule\InheritedAssertCallToAssertRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withRules([InheritedAssertCallToAssertRector::class]);
