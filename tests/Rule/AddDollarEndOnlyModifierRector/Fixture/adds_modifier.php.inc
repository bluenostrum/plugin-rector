<?php

namespace Bluenostrum\Rector\Tests\Rule\AddDollarEndOnlyModifierRector\Fixture;

use Webmozart\Assert\Assert;

final class AddsModifier
{
    private const string PATTERN = '/^[a-z]+$/';

    private const string SLUG_PATTERN = '#^[a-z-]+$#i', OTHER = '/^x$/';

    /** @param list<string> $lines */
    public function match(string $value, array $lines): void
    {
        preg_match('/^\d+$/', $value);
        preg_match("/^\\d+$/u", $value);
        preg_match_all('{^\w+$}', $value);
        preg_grep('/^a$/', $lines);
        \preg_match(subject: $value, pattern: '/^b$/');
        preg_match('/^c\\\\$/', $value);
        Assert::regex($value, '/^[0-9]+$/');
        Assert::nullOrRegex($value, '~^v\d$~');
    }
}

?>
-----
<?php

namespace Bluenostrum\Rector\Tests\Rule\AddDollarEndOnlyModifierRector\Fixture;

use Webmozart\Assert\Assert;

final class AddsModifier
{
    private const string PATTERN = '/^[a-z]+$/D';

    private const string SLUG_PATTERN = '#^[a-z-]+$#iD', OTHER = '/^x$/';

    /** @param list<string> $lines */
    public function match(string $value, array $lines): void
    {
        preg_match('/^\d+$/D', $value);
        preg_match("/^\\d+$/uD", $value);
        preg_match_all('{^\w+$}D', $value);
        preg_grep('/^a$/D', $lines);
        \preg_match(subject: $value, pattern: '/^b$/D');
        preg_match('/^c\\\\$/D', $value);
        Assert::regex($value, '/^[0-9]+$/D');
        Assert::nullOrRegex($value, '~^v\d$~D');
    }
}

?>
