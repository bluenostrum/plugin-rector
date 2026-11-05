<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Rule;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr\Cast;
use PhpParser\Node\Expr\Cast\Bool_;
use PhpParser\Node\Expr\Cast\Double;
use PhpParser\Node\Expr\Cast\Int_;
use PhpParser\Node\Expr\Cast\String_;
use PhpParser\Node\Expr\FuncCall;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\Contract\DocumentedRuleInterface;
use Rector\RuleDoc\RuleDefinition;

use function count;

/**
 * The fixer for plugin-phpstan's bluenostrum.castFunction.forbidden (a ForbiddenFunctionRule):
 * intval($x), floatval($x), strval($x) and boolval($x) become (int) $x, (float) $x, (string) $x
 * and (bool) $x.
 *
 * Only a call with exactly one argument is rewritten, so intval() with a base stays; settype()
 * assigns by reference and has no cast to become, so it is left, as is a spread, for PHPStan to
 * report. A first-class callable has no cast to become either; PHPStan does not report it.
 */
final class CastFunctionToCastRector extends AbstractRector implements DocumentedRuleInterface
{
    /** @return array<class-string<Node>> */
    #[Override]
    public function getNodeTypes(): array
    {
        return [FuncCall::class];
    }

    #[Override]
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change intval(), floatval(), strval() and boolval() to type casts', [
            new CodeSample('intval($value);', '(int) $value;'),
        ]);
    }

    #[Override]
    public function refactor(Node $node): Cast|null
    {
        if (! $node instanceof FuncCall || $node->isFirstClassCallable()) {
            return null;
        }

        $args = $node->getArgs();

        $arg = $args[0] ?? null;

        if ($arg === null || count($args) !== 1 || $arg->unpack) {
            return null;
        }

        $value = $arg->value;

        return match (true) {
            $this->isName($node, 'intval') => new Int_($value),
            // Double prints as (double) unless told otherwise, which NoNonCanonicalCastRule rejects.
            $this->isName($node, 'floatval') => new Double($value, ['kind' => Double::KIND_FLOAT]),
            $this->isName($node, 'strval') => new String_($value),
            $this->isName($node, 'boolval') => new Bool_($value),
            default => null,
        };
    }
}
