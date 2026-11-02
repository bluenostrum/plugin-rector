<?php

namespace Bluenostrum\Rector\Tests\Rule\IsNullToIdenticalNullRector\Fixture;

/** @param list<?string> $values */
function skipsCallableAndSpread(array $values): void
{
    $callable = is_null(...);
    $spread = is_null(...$values); // left to PHPStan
    $none = is_null(); // left to PHPStan
    $extra = is_null($values, $values); // left to PHPStan
    $other = is_string($values[0]);
}

?>
