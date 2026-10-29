<?php

namespace Bluenostrum\Rector\Tests\Rule\CastFunctionToCastRector\Fixture;

function rewritesCastFunctions(mixed $value, string $left, string $right): array
{
    return [
        intval($value),
        floatval($value),
        strval($value),
        boolval($value),
        \intval($value),
        INTVAL($value),
        intval(value: $value),
        intval($left . $right),
        intval($left) + 1,
        strval($left ?? $right),
    ];
}

?>
-----
<?php

namespace Bluenostrum\Rector\Tests\Rule\CastFunctionToCastRector\Fixture;

function rewritesCastFunctions(mixed $value, string $left, string $right): array
{
    return [
        (int) $value,
        (float) $value,
        (string) $value,
        (bool) $value,
        (int) $value,
        (int) $value,
        (int) $value,
        (int) ($left . $right),
        (int) $left + 1,
        (string) ($left ?? $right),
    ];
}

?>
