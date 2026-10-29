<?php

namespace Bluenostrum\Rector\Tests\Rule\AddInheritedSensitiveParameterRector\Fixture;

interface MarksAuthenticator
{
    public function login(string $user, #[\SensitiveParameter] string $password): void;
}

abstract class MarksBaseClient
{
    public function connect(#[\SensitiveParameter] string $secret, string $host): void
    {
    }
}

final class MarksInheritedParameters extends MarksBaseClient implements MarksAuthenticator
{
    public function login(string $name, string $pass): void
    {
    }

    public function connect(string $token, string $host): void
    {
    }
}

?>
-----
<?php

namespace Bluenostrum\Rector\Tests\Rule\AddInheritedSensitiveParameterRector\Fixture;

interface MarksAuthenticator
{
    public function login(string $user, #[\SensitiveParameter] string $password): void;
}

abstract class MarksBaseClient
{
    public function connect(#[\SensitiveParameter] string $secret, string $host): void
    {
    }
}

final class MarksInheritedParameters extends MarksBaseClient implements MarksAuthenticator
{
    public function login(string $name, #[\SensitiveParameter]
    string $pass): void
    {
    }

    public function connect(#[\SensitiveParameter]
    string $token, string $host): void
    {
    }
}

?>
