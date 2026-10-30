<?php

namespace Bluenostrum\Rector\Tests\Rule\AddForwardedSensitiveParameterRector\Fixture;

function marksParameterOnlyAClosureForwards(string $password): \Closure
{
    return static fn (): string => password_hash($password, PASSWORD_DEFAULT);
}

?>
-----
<?php

namespace Bluenostrum\Rector\Tests\Rule\AddForwardedSensitiveParameterRector\Fixture;

function marksParameterOnlyAClosureForwards(#[\SensitiveParameter]
string $password): \Closure
{
    return static fn (): string => password_hash($password, PASSWORD_DEFAULT);
}

?>
