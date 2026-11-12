<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Tests\Rule;

use Bluenostrum\Rector\Tests\TemporaryProject;
use Rector\RuleDoc\Contract\DocumentedRuleInterface;

use function assert;
use function is_string;
use function preg_replace;
use function sprintf;
use function str_replace;

/**
 * Writes each code sample of a rule's definition into a project as a fixture, the sample's code
 * before as the input and after as the expected output, so the rule's test runs its documentation
 * through it. The output is expected as a format whose whitespace runs match any whitespace: a
 * sample shows the code as a reader writes it, not where Rector's printer breaks a line.
 */
final readonly class CodeSamples
{
    /** @return list<string> the fixture paths, one per sample */
    public static function fixtures(DocumentedRuleInterface $documentedRule, TemporaryProject $project): array
    {
        $fixtures = [];

        foreach ($documentedRule->getRuleDefinition()->getCodeSamples() as $index => $codeSample) {
            $file = sprintf('sample-%d.php.inc', $index);

            $project->write(
                $file,
                sprintf(
                    "<?php\n\n%s\n-----\n<?php\n\n%s\n",
                    $codeSample->getBadCode(),
                    self::format($codeSample->getGoodCode()),
                ),
            );

            $fixtures[] = $project->root . '/' . $file;
        }

        return $fixtures;
    }

    /** The code as a format: a literal % doubled, and each whitespace run any whitespace. */
    private static function format(string $code): string
    {
        $format = preg_replace('/\s+/', '%w', str_replace('%', '%%', $code));

        assert(is_string($format));

        return $format;
    }
}
