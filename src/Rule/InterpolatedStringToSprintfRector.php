<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Rule;

use Override;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\Contract\DocumentedRuleInterface;
use Rector\RuleDoc\RuleDefinition;

use function preg_match;
use function str_replace;

/**
 * The fixer for plugin-phpstan's NoStringInterpolationRule: "Hello $name" becomes
 * sprintf('Hello %s', $name).
 *
 * Every interpolated expression becomes a %s argument, in order, and a literal % is doubled.
 * %s converts its argument as interpolation does, so the result is the same string. The format
 * is single-quoted unless it holds a control character, which needs a double-quoted escape; a
 * heredoc keeps its label and becomes a nowdoc.
 */
final class InterpolatedStringToSprintfRector extends AbstractRector implements DocumentedRuleInterface
{
    #[Override]
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change string interpolation to sprintf()', [
            new CodeSample('"Hello $name, {$user->role}";', "sprintf('Hello %s, %s', \$name, \$user->role);"),
        ]);
    }

    /** @return array<class-string<Node>> */
    #[Override]
    public function getNodeTypes(): array
    {
        return [InterpolatedString::class];
    }

    #[Override]
    public function refactor(Node $node): FuncCall|null
    {
        if (! $node instanceof InterpolatedString) {
            return null;
        }

        $format = '';
        $args   = [];

        foreach ($node->parts as $part) {
            if ($part instanceof InterpolatedStringPart) {
                $format .= str_replace('%', '%%', $part->value);

                continue;
            }

            // The part is printed anew: its source text is string syntax, such as ${name} or
            // the bare key of $items[key], which means something else outside the string.
            $this->traverseNodesWithCallable($part, static function (Node $subNode): null {
                $subNode->setAttribute(AttributeKey::ORIGINAL_NODE, null);

                return null;
            });

            $format .= '%s';
            $args[]  = new Arg($part);
        }

        return new FuncCall(new Name('sprintf'), [new Arg($this->formatString($node, $format)), ...$args]);
    }

    private function formatString(InterpolatedString $interpolatedString, string $format): String_
    {
        if ($interpolatedString->getAttribute(AttributeKey::KIND) === String_::KIND_HEREDOC) {
            return new String_($format, [
                AttributeKey::KIND => String_::KIND_NOWDOC,
                AttributeKey::DOC_LABEL => $interpolatedString->getAttribute(AttributeKey::DOC_LABEL),
            ]);
        }

        $kind = preg_match('/[\x00-\x1f\x7f]/', $format) === 1
            ? String_::KIND_DOUBLE_QUOTED
            : String_::KIND_SINGLE_QUOTED;

        return new String_($format, [AttributeKey::KIND => $kind]);
    }
}
