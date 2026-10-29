<?php

namespace Bluenostrum\Rector\Tests\Rule\InterpolatedStringToSprintfRector\Fixture;

final class RewritesInterpolation
{
    public string $role = 'admin';

    /** @param array<string, int> $counts */
    public function describe(string $name, int $count, array $counts): array
    {
        return [
            "Hello $name",
            "{$this->role}: $count",
            "{$counts['open']} of ${name}",
            "100% of $name's",
            "line $name\n\ttabbed",
            "price \$5 for $name",
            "$name",
            "open: $counts[open], first: $counts[0]",
        ];
    }

    public function query(string $table, int $id): string
    {
        return <<<SQL
            SELECT * FROM $table
            WHERE id = {$id} AND rate LIKE '5%'
            SQL;
    }
}

?>
-----
<?php

namespace Bluenostrum\Rector\Tests\Rule\InterpolatedStringToSprintfRector\Fixture;

final class RewritesInterpolation
{
    public string $role = 'admin';

    /** @param array<string, int> $counts */
    public function describe(string $name, int $count, array $counts): array
    {
        return [
            sprintf('Hello %s', $name),
            sprintf('%s: %s', $this->role, $count),
            sprintf('%s of %s', $counts['open'], $name),
            sprintf('100%% of %s\'s', $name),
            sprintf("line %s\n\ttabbed", $name),
            sprintf('price $5 for %s', $name),
            sprintf('%s', $name),
            sprintf('open: %s, first: %s', $counts['open'], $counts[0]),
        ];
    }

    public function query(string $table, int $id): string
    {
        return sprintf(<<<'SQL'
        SELECT * FROM %s
        WHERE id = %s AND rate LIKE '5%%'
        SQL, $table, $id);
    }
}

?>
