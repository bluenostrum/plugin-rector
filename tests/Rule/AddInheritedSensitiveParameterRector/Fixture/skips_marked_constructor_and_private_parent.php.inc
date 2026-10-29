<?php

namespace Bluenostrum\Rector\Tests\Rule\AddInheritedSensitiveParameterRector\Fixture;

interface SkipsVault
{
    public function open(#[\SensitiveParameter] string $key): void;
}

abstract class SkipsBaseVault
{
    public function __construct(#[\SensitiveParameter] string $masterKey)
    {
    }

    private function unlock(#[\SensitiveParameter] string $pin): void
    {
    }
}

final class SkipsMarkedConstructorAndPrivateParent extends SkipsBaseVault implements SkipsVault
{
    public function __construct(string $masterKey)
    {
        parent::__construct($masterKey);
    }

    public function open(#[\SensitiveParameter] string $key): void
    {
    }

    public function unlock(string $pin): void
    {
    }

    public function describe(string $label): void
    {
    }
}

?>
