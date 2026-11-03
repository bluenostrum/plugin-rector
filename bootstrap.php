<?php

declare(strict_types=1);

use Bluenostrum\Rector\ConfigurationGuard;

ConfigurationGuard::check(is_array($_SERVER['argv'] ?? null) ? $_SERVER['argv'] : []);
