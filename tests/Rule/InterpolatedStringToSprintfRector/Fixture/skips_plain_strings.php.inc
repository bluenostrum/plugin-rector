<?php

namespace Bluenostrum\Rector\Tests\Rule\InterpolatedStringToSprintfRector\Fixture;

function skipsPlainStrings(string $name): array
{
    return [
        'Hello $name',
        "Hello world\n",
        "price \$5",
        sprintf('Hello %s', $name),
        <<<'TEXT'
            Hello $name
            TEXT,
        <<<TEXT
            Hello world
            TEXT,
    ];
}

?>
