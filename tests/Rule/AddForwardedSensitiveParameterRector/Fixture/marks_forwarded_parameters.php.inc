<?php

namespace Bluenostrum\Rector\Tests\Rule\AddForwardedSensitiveParameterRector\Fixture;

final class MarksVault
{
    public function __construct(#[\SensitiveParameter] string $masterKey)
    {
    }

    public static function unlock(string $label, #[\SensitiveParameter] string ...$pins): void
    {
    }

    public function store(string $name, #[\SensitiveParameter] string $secret): void
    {
    }
}

function marksBuiltIn(string $password, string $data, string $key): array
{
    return [password_hash($password, PASSWORD_DEFAULT), hash_hmac('sha256', $data, $key)];
}

function marksNamedSpreadAndVariadic(MarksVault $vault, string $name, string $value, string $first, string $second): void
{
    $vault->store(secret: $value, name: $name);
    MarksVault::unlock('door', $first, $second);
}

function marksCapturedByClosures(string $captured, string $arrowCaptured): array
{
    $later = static function () use ($captured): string {
        return password_hash($captured, PASSWORD_DEFAULT);
    };
    $arrow = static fn (): string => password_hash($arrowCaptured, PASSWORD_DEFAULT);

    return [$later, $arrow];
}

function marksAfterAMarkedParameter(#[\SensitiveParameter] string $pin, string $password): string
{
    return password_hash($pin, PASSWORD_DEFAULT) . password_hash($password, PASSWORD_DEFAULT);
}

final class MarksForwardedParameters
{
    public function __construct(private readonly MarksVault $vault)
    {
    }

    public function build(string $masterKey): MarksVault
    {
        return new MarksVault($masterKey);
    }

    public function connect(string $dsn, string $user, string $password): \PDO
    {
        return new \PDO($dsn, $user, $password);
    }
}

?>
-----
<?php

namespace Bluenostrum\Rector\Tests\Rule\AddForwardedSensitiveParameterRector\Fixture;

final class MarksVault
{
    public function __construct(#[\SensitiveParameter] string $masterKey)
    {
    }

    public static function unlock(string $label, #[\SensitiveParameter] string ...$pins): void
    {
    }

    public function store(string $name, #[\SensitiveParameter] string $secret): void
    {
    }
}

function marksBuiltIn(#[\SensitiveParameter]
string $password, string $data, #[\SensitiveParameter]
string $key): array
{
    return [password_hash($password, PASSWORD_DEFAULT), hash_hmac('sha256', $data, $key)];
}

function marksNamedSpreadAndVariadic(MarksVault $vault, string $name, #[\SensitiveParameter]
string $value, #[\SensitiveParameter]
string $first, #[\SensitiveParameter]
string $second): void
{
    $vault->store(secret: $value, name: $name);
    MarksVault::unlock('door', $first, $second);
}

function marksCapturedByClosures(#[\SensitiveParameter]
string $captured, #[\SensitiveParameter]
string $arrowCaptured): array
{
    $later = static function () use ($captured): string {
        return password_hash($captured, PASSWORD_DEFAULT);
    };
    $arrow = static fn (): string => password_hash($arrowCaptured, PASSWORD_DEFAULT);

    return [$later, $arrow];
}

function marksAfterAMarkedParameter(#[\SensitiveParameter] string $pin, #[\SensitiveParameter]
string $password): string
{
    return password_hash($pin, PASSWORD_DEFAULT) . password_hash($password, PASSWORD_DEFAULT);
}

final class MarksForwardedParameters
{
    public function __construct(private readonly MarksVault $vault)
    {
    }

    public function build(#[\SensitiveParameter]
    string $masterKey): MarksVault
    {
        return new MarksVault($masterKey);
    }

    public function connect(string $dsn, string $user, #[\SensitiveParameter]
    string $password): \PDO
    {
        return new \PDO($dsn, $user, $password);
    }
}

?>
