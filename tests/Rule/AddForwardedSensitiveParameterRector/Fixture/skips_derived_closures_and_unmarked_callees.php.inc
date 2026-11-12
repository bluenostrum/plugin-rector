<?php

namespace Bluenostrum\Rector\Tests\Rule\AddForwardedSensitiveParameterRector\Fixture;

final class SkipsVault
{
    public function store(string $name, #[\SensitiveParameter] string $secret): void
    {
    }

    public function describe(string $label): void
    {
    }

    public function seal(#[\SensitiveParameter] string $secret, string ...$labels): void
    {
    }
}

interface SkipsSigner
{
    public function sign(string $key): string;
}

function skipsArgumentsPastTheLastParameter(SkipsVault $vault, string $name, #[\SensitiveParameter] string $secret, string $extra): void
{
    $vault->store($name, $secret, $extra);
}

function skipsUnresolvedCallees(string $label): void
{
    undefinedFunction($label);
}

function skipsUnknownNamedArguments(SkipsVault $vault, string $name, string $token): void
{
    $vault->store($name, token: $token);
}

function skipsNestedDeclarations(string $password): object
{
    return new class {
        public function hash(#[\SensitiveParameter] string $password): string
        {
            return password_hash($password, PASSWORD_DEFAULT);
        }
    };
}

function skipsSpreadPastTheSensitiveParameter(SkipsVault $vault, #[\SensitiveParameter] string $secret, string ...$labels): void
{
    $vault->seal($secret, ...$labels);
}

function skipsDerivedClosuresAndUnmarkedCallees(SkipsVault $vault, string $name, string $label, string $raw, #[\SensitiveParameter] string $secret): void
{
    $vault->store($name, trim($raw));
    $vault->describe($label);
    $vault->store($name, $secret);
    hash('sha256', $label);
    $store = static fn (string $value) => password_hash($value, PASSWORD_DEFAULT);
    $shadowed = static function (string $label): string {
        return password_hash($label, PASSWORD_DEFAULT);
    };
    $callable = password_hash(...);
}

?>
