<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Rule;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PHPStan\Reflection\MethodReflection;
use PHPUnit\Framework\Assert;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\Contract\DocumentedRuleInterface;
use Rector\RuleDoc\RuleDefinition;

use function str_starts_with;

/**
 * The fixer for plugin-phpstan's NoInheritedAssertCallRule: an assertion PHPUnit's Assert
 * declares, called as $this->assertX(), self::assertX(), static::assertX(), parent::assertX() or
 * through a subclass name, becomes Assert::assertX().
 *
 * A call is rewritten only on $this or a class name, so dropping the receiver drops no side
 * effect. The name is written fully qualified; phpcbf imports it.
 */
final class InheritedAssertCallToAssertRector extends AbstractRector implements DocumentedRuleInterface
{
    private const string ASSERT_CLASS = Assert::class;

    public function __construct(
        private readonly ReflectionResolver $reflectionResolver,
    ) {
    }

    /** @return array<class-string<Node>> */
    #[Override]
    public function getNodeTypes(): array
    {
        return [MethodCall::class, StaticCall::class];
    }

    #[Override]
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Call PHPUnit assertions as Assert::assertX(), not through the test case', [
            new CodeSample(
                <<<'CODE_SAMPLE'
                    use PHPUnit\Framework\TestCase;

                    final class SomeTest extends TestCase
                    {
                        public function testIt(): void
                        {
                            $this->assertSame(1, 1);
                            self::assertTrue(true);
                        }
                    }
                    CODE_SAMPLE,
                <<<'CODE_SAMPLE'
                    use PHPUnit\Framework\TestCase;

                    final class SomeTest extends TestCase
                    {
                        public function testIt(): void
                        {
                            \PHPUnit\Framework\Assert::assertSame(1, 1);
                            \PHPUnit\Framework\Assert::assertTrue(true);
                        }
                    }
                    CODE_SAMPLE,
            ),
        ]);
    }

    #[Override]
    public function refactor(Node $node): StaticCall|null
    {
        if (! $node instanceof MethodCall && ! $node instanceof StaticCall) {
            return null;
        }

        if ($node->isFirstClassCallable()) {
            return null;
        }

        $methodName = $this->getName($node->name);

        if ($methodName === null) {
            return null;
        }

        if (! str_starts_with($methodName, 'assert')) {
            return null;
        }

        $methodReflection = $this->resolveMethodReflection($node);

        if (! $methodReflection instanceof MethodReflection) {
            return null;
        }

        if ($methodReflection->getDeclaringClass()->getName() !== self::ASSERT_CLASS) {
            return null;
        }

        return new StaticCall(new FullyQualified(self::ASSERT_CLASS), $methodName, $node->getArgs());
    }

    private function resolveMethodReflection(MethodCall|StaticCall $node): MethodReflection|null
    {
        if ($node instanceof MethodCall) {
            if (! $node->var instanceof Variable || ! $this->isName($node->var, 'this')) {
                return null;
            }

            return $this->reflectionResolver->resolveMethodReflectionFromMethodCall($node);
        }

        if (! $node->class instanceof Name || $this->isName($node->class, self::ASSERT_CLASS)) {
            return null;
        }

        return $this->reflectionResolver->resolveMethodReflectionFromStaticCall($node);
    }
}
