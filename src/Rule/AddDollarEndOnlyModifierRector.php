<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Rule;

use Override;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassConst;
use PHPStan\Type\ObjectType;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\Contract\DocumentedRuleInterface;
use Rector\RuleDoc\RuleDefinition;
use Webmozart\Assert\Assert;

use function in_array;
use function is_string;
use function ltrim;
use function rtrim;
use function str_contains;
use function str_ends_with;
use function strlen;
use function strpbrk;
use function strrpos;
use function substr;

/**
 * The fixer for plugin-phpstan's RequiredDollarEndOnlyRule: a regex ending in an unescaped `$`
 * gains the D modifier, so `$` no longer matches before a trailing newline.
 *
 * It looks where the PHPStan rule looks: the pattern of preg_match(), preg_match_all() and
 * preg_grep(), of Webmozart Assert::regex() and its nullOr/all variants, and the value of a
 * `PATTERN` or `*_PATTERN` class constant; a call passing such a constant is fixed at the
 * constant. Only a single- or double-quoted literal is rewritten; a pattern PHPStan resolves
 * from a variable, a concatenation or another constant is left for PHPStan to report. The
 * literal keeps its source text and only gains the D, as Rector's RegexDashEscapeRector does.
 */
final class AddDollarEndOnlyModifierRector extends AbstractRector implements DocumentedRuleInterface
{
    private const string ASSERT_CLASS = Assert::class;

    private const array MATCH_FUNCTIONS = ['preg_match', 'preg_match_all', 'preg_grep'];

    private const array ASSERT_METHODS = ['regex', 'nullOrRegex', 'allRegex', 'allNullOrRegex'];

    private const int ASSERT_PATTERN_POSITION = 1;

    private const array BRACKET_DELIMITERS = ['(' => ')', '[' => ']', '{' => '}', '<' => '>'];

    private function addDollarEndOnly(String_ $string): bool
    {
        $kind = $string->getAttribute(AttributeKey::KIND);

        if (! in_array($kind, [String_::KIND_SINGLE_QUOTED, String_::KIND_DOUBLE_QUOTED], true)) {
            return false;
        }

        $rawValue = $string->getAttribute(AttributeKey::RAW_VALUE);

        if (! is_string($rawValue) || ! $this->endsInBareDollar($string->value)) {
            return false;
        }

        // Modifiers are plain letters, so the D goes before the closing quote of the source text.
        $source = substr($rawValue, 1, -1) . 'D';
        $quote  = $kind === String_::KIND_DOUBLE_QUOTED ? '"' : "'";

        $string->value = $source;
        $string->setAttribute(AttributeKey::RAW_VALUE, $quote . $source . $quote);
        $string->setAttribute(AttributeKey::IS_REGULAR_PATTERN, true);

        return true;
    }

    /** @return list<Expr> */
    private function assertPattern(StaticCall $staticCall): array
    {
        if (
            ! $staticCall->class instanceof Name
            || ! $this->isNames($staticCall->name, self::ASSERT_METHODS)
            || $staticCall->isFirstClassCallable()
            || ! $this->isObjectType($staticCall->class, new ObjectType(self::ASSERT_CLASS))
        ) {
            return [];
        }

        return $this->patternArgument($staticCall->getArgs(), self::ASSERT_PATTERN_POSITION);
    }

    /** @return list<Expr> */
    private function constantPatterns(ClassConst $classConst): array
    {
        $patterns = [];

        foreach ($classConst->consts as $const) {
            if (! $this->isPatternConstant($const->name)) {
                continue;
            }

            $patterns[] = $const->value;
        }

        return $patterns;
    }

    /** The same check as RequiredDollarEndOnlyRule::endsInBareDollar(). */
    private function endsInBareDollar(string $pattern): bool
    {
        $pattern = ltrim($pattern);

        if ($pattern === '') {
            return false;
        }

        $closing = self::BRACKET_DELIMITERS[$pattern[0]] ?? $pattern[0];
        $end     = strrpos($pattern, $closing);

        if ($end === false || $end === 0) {
            return false;
        }

        $modifiers = substr($pattern, $end + 1);

        if (strpbrk($modifiers, 'Dm') !== false) {
            return false;
        }

        $body = substr($pattern, 1, $end - 1);

        if (str_contains($modifiers, 'x')) {
            $body = rtrim($body);
        }

        if (! str_ends_with($body, '$')) {
            return false;
        }

        $beforeDollar = substr($body, 0, -1);
        $backslashes  = strlen($beforeDollar) - strlen(rtrim($beforeDollar, '\\'));

        return $backslashes % 2 === 0;
    }

    /** @return list<Expr> */
    private function functionPattern(FuncCall $funcCall): array
    {
        if (! $this->isNames($funcCall, self::MATCH_FUNCTIONS) || $funcCall->isFirstClassCallable()) {
            return [];
        }

        return $this->patternArgument($funcCall->getArgs(), 0);
    }

    /** @return array<class-string<Node>> */
    #[Override]
    public function getNodeTypes(): array
    {
        return [FuncCall::class, StaticCall::class, ClassConst::class];
    }

    #[Override]
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add the D modifier to a regex that ends in $', [
            new CodeSample("preg_match('/^\\d+$/', \$value);", "preg_match('/^\\d+$/D', \$value);"),
        ]);
    }

    private function isPatternConstant(Identifier $identifier): bool
    {
        $constantName = $identifier->toString();

        return $constantName === 'PATTERN' || str_ends_with($constantName, '_PATTERN');
    }

    /**
     * @param array<Arg> $args
     *
     * @return list<Expr>
     */
    private function patternArgument(array $args, int $position): array
    {
        foreach ($args as $index => $arg) {
            if ($arg->name instanceof Identifier) {
                if ($arg->name->toString() === 'pattern') {
                    return [$arg->value];
                }

                continue;
            }

            if ($index === $position && ! $arg->unpack) {
                return [$arg->value];
            }
        }

        return [];
    }

    #[Override]
    public function refactor(Node $node): Node|null
    {
        $patterns = match (true) {
            $node instanceof FuncCall => $this->functionPattern($node),
            $node instanceof StaticCall => $this->assertPattern($node),
            $node instanceof ClassConst => $this->constantPatterns($node),
            default => [],
        };

        $hasChanged = false;

        foreach ($patterns as $pattern) {
            if (! $pattern instanceof String_ || ! $this->addDollarEndOnly($pattern)) {
                continue;
            }

            $hasChanged = true;
        }

        return $hasChanged ? $node : null;
    }
}
