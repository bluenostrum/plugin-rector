<?php

namespace Bluenostrum\Rector\Tests\Rule\AddDollarEndOnlyModifierRector\Fixture;

use Webmozart\Assert\Assert;

final class AddsModifier
{
    private const string PATTERN = '/^[a-z]+$/';

    private const string SLUG_PATTERN = '#^[a-z-]+$#i', OTHER = '/^x$/';

    private const string LABEL = 'x', DONE_PATTERN = '/^a$/D', NEXT_PATTERN = '/^b$/';

    /** @param list<string> $lines */
    public function match(string $value, array $lines): void
    {
        preg_match('/^\d+$/', $value);
        preg_match("/^\\d+$/u", $value);
        preg_match_all('{^\w+$}', $value);
        preg_grep('/^a$/', $lines);
        \preg_match(subject: $value, pattern: '/^b$/');
        preg_match('/^c\\\\$/', $value);
        preg_match('/\d+$/', $value);
        preg_match(' /^d$/', $value);
        preg_match('/^term$/', $value);
        preg_match('/^e$ /x', $value);
        preg_match('mabc$m', $value);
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

    private const string LABEL = 'x', DONE_PATTERN = '/^a$/D', NEXT_PATTERN = '/^b$/D';

    /** @param list<string> $lines */
    public function match(string $value, array $lines): void
    {
        preg_match('/^\d+$/D', $value);
        preg_match("/^\\d+$/uD", $value);
        preg_match_all('{^\w+$}D', $value);
        preg_grep('/^a$/D', $lines);
        \preg_match(subject: $value, pattern: '/^b$/D');
        preg_match('/^c\\\\$/D', $value);
        preg_match('/\d+$/D', $value);
        preg_match(' /^d$/D', $value);
        preg_match('/^term$/D', $value);
        preg_match('/^e$ /xD', $value);
        preg_match('mabc$mD', $value);
        Assert::regex($value, '/^[0-9]+$/D');
        Assert::nullOrRegex($value, '~^v\d$~D');
    }
}

?>
