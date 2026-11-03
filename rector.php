<?php

declare(strict_types=1);

use Bluenostrum\Rector\Preset;

// This repository's own configuration, the same as config/rector.php gives every consumer; the
// skips come from composer.json.
return Preset::for(__DIR__);
