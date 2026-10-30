<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Rule;

use Override;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedMethodReflection;
use Rector\Php80\NodeAnalyzer\PhpAttributeAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\Contract\DocumentedRuleInterface;
use Rector\RuleDoc\RuleDefinition;
use SensitiveParameter;

use function array_key_exists;
use function array_values;

/**
 * The fixer for plugin-phpstan's SensitiveParameterInheritanceRule: a parameter its parent class
 * or an interface marks #[\SensitiveParameter] is marked on the overriding method too.
 *
 * Parameters are matched by position, as PHP matches them. A constructor is compared only with
 * interfaces and a private parent method is skipped, as the PHPStan rule does.
 */
final class AddInheritedSensitiveParameterRector extends AbstractRector implements DocumentedRuleInterface
{
    private const string CONSTRUCTOR = '__construct';

    private readonly SensitiveParameterMarker $sensitiveParameterMarker;

    public function __construct(
        private readonly ReflectionResolver $reflectionResolver,
        private readonly PhpAttributeAnalyzer $phpAttributeAnalyzer,
    ) {
        $this->sensitiveParameterMarker = new SensitiveParameterMarker();
    }

    /** @return list<ExtendedMethodReflection> */
    private function ancestorMethods(ClassReflection $classReflection, string $methodName): array
    {
        $ancestors = [];

        foreach ($classReflection->getInterfaces() as $interface) {
            if (! $interface->hasNativeMethod($methodName)) {
                continue;
            }

            $ancestors[] = $interface->getNativeMethod($methodName);
        }

        if ($methodName === self::CONSTRUCTOR) {
            return $ancestors;
        }

        foreach ($classReflection->getParents() as $parent) {
            if (! $parent->hasNativeMethod($methodName)) {
                continue;
            }

            $parentMethod = $parent->getNativeMethod($methodName);

            if ($parentMethod->isPrivate()) {
                continue;
            }

            $ancestors[] = $parentMethod;
        }

        return $ancestors;
    }

    /** @return array<class-string<Node>> */
    #[Override]
    public function getNodeTypes(): array
    {
        return [ClassMethod::class];
    }

    #[Override]
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Mark a parameter #[\SensitiveParameter] where the parent method marks it', [
            new CodeSample(
                <<<'CODE_SAMPLE'
                    interface Authenticator
                    {
                        public function login(#[\SensitiveParameter] string $password): void;
                    }

                    final class PasswordAuthenticator implements Authenticator
                    {
                        public function login(string $password): void
                        {
                        }
                    }
                    CODE_SAMPLE,
                <<<'CODE_SAMPLE'
                    interface Authenticator
                    {
                        public function login(#[\SensitiveParameter] string $password): void;
                    }

                    final class PasswordAuthenticator implements Authenticator
                    {
                        public function login(#[\SensitiveParameter] string $password): void
                        {
                        }
                    }
                    CODE_SAMPLE,
            ),
        ]);
    }

    /** @param list<ExtendedMethodReflection> $ancestors */
    private function isMarkedByAncestor(array $ancestors, int $position): bool
    {
        foreach ($ancestors as $ancestor) {
            foreach ($ancestor->getVariants() as $variant) {
                $parameters = $variant->getParameters();

                if (
                    array_key_exists($position, $parameters)
                    && $this->sensitiveParameterMarker->isMarked($parameters[$position])
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    #[Override]
    public function refactor(Node $node): ClassMethod|null
    {
        if (! $node instanceof ClassMethod) {
            return null;
        }

        $classReflection = $this->reflectionResolver->resolveClassReflection($node);

        if (! $classReflection instanceof ClassReflection) {
            return null;
        }

        $ancestors = $this->ancestorMethods($classReflection, $this->getName($node));

        if ($ancestors === []) {
            return null;
        }

        $hasChanged = false;

        foreach (array_values($node->params) as $position => $param) {
            if ($this->phpAttributeAnalyzer->hasPhpAttribute($param, SensitiveParameter::class)) {
                continue;
            }

            if (! $this->isMarkedByAncestor($ancestors, $position)) {
                continue;
            }

            $this->sensitiveParameterMarker->mark($param);
            $hasChanged = true;
        }

        return $hasChanged ? $node : null;
    }
}
