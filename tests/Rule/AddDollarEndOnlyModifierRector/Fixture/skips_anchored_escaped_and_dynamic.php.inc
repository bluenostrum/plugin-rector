<?php

namespace Bluenostrum\Rector\Tests\Rule\AddDollarEndOnlyModifierRector\Fixture;

use Webmozart\Assert\Assert;

final class SkipsAnchoredEscapedAndDynamic
{
    private const string NAME_PATTERN = '/^[a-z]+$/D';

    private const string LABEL = '/^[a-z]+$/';

    public function match(string $value, string $suffix): void
    {
        preg_match('/^\d+$/D', $value);
        preg_match('/^\d+\z/', $value);
        preg_match('/^\d+$/m', $value);
        preg_match('/price \$/', $value);
        preg_match('/\$/', $value);
        preg_match('/^a$ /', $value);
        preg_match('/^a$$', $value);
        SkipsValidator::regex($value, '/^a$/');
        preg_match('/^\d+/', $value);
        preg_match('/^' . $suffix . '$/', $value);
        preg_match(self::NAME_PATTERN, $value);
        preg_replace('/^a$/', '', $value);
        Assert::string($value, '/^a$/');
        Assert::regex('/^a$/', $value);
        $callable = preg_match(...);
        preg_match('', $value);
        preg_match(...[$suffix, $value]);
        preg_match( // left to PHPStan
            <<<'REGEX'
                /^a$/
                REGEX,
            $value,
        );
    }
}

final class SkipsValidator
{
    public static function regex(string $value, string $pattern): void
    {
    }
}

?>
