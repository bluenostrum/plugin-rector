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
