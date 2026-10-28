<?php

namespace Bluenostrum\Rector\Tests\Rule\IsNullToIdenticalNullRector\Fixture;

function rewritesCall(?string $value, ?string $fallback): bool
{
    $isNull = is_null($value);
    $isNotNull = ! is_null($value);
    $coalesced = is_null($value ?? $fallback);
    $qualified = \is_null($value);
    $named = is_null(value: $value);

    return $isNull && $isNotNull && $coalesced && $qualified && $named;
}

?>
-----
<?php

namespace Bluenostrum\Rector\Tests\Rule\IsNullToIdenticalNullRector\Fixture;

function rewritesCall(?string $value, ?string $fallback): bool
{
    $isNull = $value === null;
    $isNotNull = ! ($value === null);
    $coalesced = ($value ?? $fallback) === null;
    $qualified = $value === null;
    $named = $value === null;

    return $isNull && $isNotNull && $coalesced && $qualified && $named;
}

?>
