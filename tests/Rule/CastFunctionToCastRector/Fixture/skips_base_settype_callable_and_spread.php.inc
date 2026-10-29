<?php

namespace Bluenostrum\Rector\Tests\Rule\CastFunctionToCastRector\Fixture;

/** @param list<mixed> $values */
function skipsBaseSettypeCallableAndSpread(string $hex, mixed $value, array $values): void
{
    $fromHex = intval($hex, 16);
    $named = intval($hex, base: 10);
    settype($value, 'int');
    $callable = strval(...);
    $spread = intval(...$values);
    $other = is_int($value);
}

?>
