<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests\Rule\InterpolatedStringToSprintfRector;

use Bluenostrum\Rector\Rule\InterpolatedStringToSprintfRector;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Rector\Testing\PHPUnit\AbstractRectorTestCase;

use function assert;
use function basename;
use function glob;

#[CoversClass(InterpolatedStringToSprintfRector::class)]
final class InterpolatedStringToSprintfRectorTest extends AbstractRectorTestCase
{
    #[Override]
    public function provideConfigFilePath(): string
    {
        return __DIR__ . '/config/configured_rule.php';
    }

    /** @return iterable<string, array{string}> */
    public static function provideFixtures(): iterable
    {
        $fixtures = glob(__DIR__ . '/Fixture/*.php.inc');
        assert($fixtures !== false);

        foreach ($fixtures as $fixture) {
            yield basename($fixture) => [$fixture];
        }
    }

    #[DataProvider('provideFixtures')]
    #[TestDox('Rewrites the fixture to its expected output')]
    public function testRefactorsFixture(string $filePath): void
    {
        $this->doTestFile($filePath);
    }
}
