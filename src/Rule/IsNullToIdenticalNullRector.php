<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Rule;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\Contract\DocumentedRuleInterface;
use Rector\RuleDoc\RuleDefinition;

use function count;

/**
 * The fixer for plugin-phpstan's bluenostrum.isNull.forbidden (a ForbiddenFunctionRule): is_null($x)
 * becomes $x === null.
 *
 * Only a call with exactly one argument is rewritten; a spread is left for PHPStan to report. A
 * first-class callable is left too; PHPStan does not report it.
 */
final class IsNullToIdenticalNullRector extends AbstractRector implements DocumentedRuleInterface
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
        return new RuleDefinition('Change is_null($value) to $value === null', [
            new CodeSample('is_null($value);', '$value === null;'),
        ]);
    }

    #[Override]
    public function refactor(Node $node): Identical|null
    {
        if (! $node instanceof FuncCall || ! $this->isName($node, 'is_null')) {
            return null;
        }

        if ($node->isFirstClassCallable()) {
            return null;
        }

        $args = $node->getArgs();

        $arg = $args[0] ?? null;

        if ($arg === null || count($args) !== 1) {
            return null;
        }

        if ($arg->unpack) {
            return null;
        }

        return new Identical($arg->value, new ConstFetch(new Name('null')));
    }
}
