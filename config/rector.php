<?php

declare(strict_types=1);

use Bluenostrum\Rector\Preset;

// The configuration every bluenostrum repository runs Rector with, through composer rector. Rector
// runs from the project root, whose composer.json holds the project's skips under
// extra.bluenostrum.rector.
return Preset::for((string) getcwd());
