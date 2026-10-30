<?php

namespace Bluenostrum\Rector\Tests\Rule\AddInheritedSensitiveParameterRector\Fixture;

interface MarksAuthenticator
{
    public function login(string $user, #[\SensitiveParameter] string $password): void;

    public function verify(#[\SensitiveParameter] string $pin, #[\SensitiveParameter] string $code): bool;

    public function seal(#[\SensitiveParameter] string $key, string $note): void;
}

interface MarksAuditable
{
    public function audit(): void;
}

abstract class MarksBaseClient
{
    public function connect(#[\SensitiveParameter] string $secret, string $host): void
    {
    }

    public function seal(string $key, #[\SensitiveParameter] string $note): void
    {
    }
}

final class MarksInheritedParameters extends MarksBaseClient implements MarksAuditable, MarksAuthenticator
{
    public function audit(): void
    {
    }

    public function login(string $name, string $pass): void
    {
    }

    public function verify(#[\SensitiveParameter] string $pin, string $code): bool
    {
        return true;
    }

    public function connect(string $token, string $host): void
    {
    }

    public function seal(string $key, string $note): void
    {
    }
}

interface MarksKeyed
{
    public function __construct(#[\SensitiveParameter] string $key, string $salt);
}

interface MarksSalted
{
    public function __construct(string $key, #[\SensitiveParameter] string $salt);
}

final class MarksConstructorOfEveryInterface implements MarksKeyed, MarksSalted
{
    public function __construct(string $key, string $salt)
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

    public function verify(#[\SensitiveParameter] string $pin, #[\SensitiveParameter] string $code): bool;

    public function seal(#[\SensitiveParameter] string $key, string $note): void;
}

interface MarksAuditable
{
    public function audit(): void;
}

abstract class MarksBaseClient
{
    public function connect(#[\SensitiveParameter] string $secret, string $host): void
    {
    }

    public function seal(string $key, #[\SensitiveParameter] string $note): void
    {
    }
}

final class MarksInheritedParameters extends MarksBaseClient implements MarksAuditable, MarksAuthenticator
{
    public function audit(): void
    {
    }

    public function login(string $name, #[\SensitiveParameter]
    string $pass): void
    {
    }

    public function verify(#[\SensitiveParameter] string $pin, #[\SensitiveParameter]
    string $code): bool
    {
        return true;
    }

    public function connect(#[\SensitiveParameter]
    string $token, string $host): void
    {
    }

    public function seal(#[\SensitiveParameter]
    string $key, #[\SensitiveParameter]
    string $note): void
    {
    }
}

interface MarksKeyed
{
    public function __construct(#[\SensitiveParameter] string $key, string $salt);
}

interface MarksSalted
{
    public function __construct(string $key, #[\SensitiveParameter] string $salt);
}

final class MarksConstructorOfEveryInterface implements MarksKeyed, MarksSalted
{
    public function __construct(#[\SensitiveParameter]
    string $key, #[\SensitiveParameter]
    string $salt)
    {
    }
}

?>
