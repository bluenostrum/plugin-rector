<?php

namespace Bluenostrum\Rector\Tests\Rule\CastFunctionToCastRector\Fixture;

/** @param list<mixed> $values */
function skipsBaseSettypeCallableAndSpread(string $hex, mixed $value, array $values): void
{
    $fromHex = intval($hex, 16); // left to PHPStan
    $named = intval($hex, base: 10); // left to PHPStan
    settype($value, 'int'); // left to PHPStan
    $callable = strval(...);
    $spread = intval(...$values); // left to PHPStan
    $none = intval(); // left to PHPStan
    $other = is_int($value);
}

?>
