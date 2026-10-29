<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Rule;

use Override;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeVisitor;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ParameterReflection;
use Rector\Php80\NodeAnalyzer\PhpAttributeAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\Contract\DocumentedRuleInterface;
use Rector\RuleDoc\RuleDefinition;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionParameter;
use SensitiveParameter;

use function array_any;
use function array_key_exists;
use function array_key_last;
use function array_slice;
use function array_values;
use function function_exists;
use function in_array;
use function is_string;
use function method_exists;

/**
 * The fixer for plugin-phpstan's SensitiveParameterForwardingRule: a parameter passed as is into
 * a #[\SensitiveParameter] parameter is marked too.
 *
 * Only the caller's own parameter is marked. The other direction the PHPStan rule reports, a
 * marked parameter passed into an unmarked one, needs the callee changed, which is another
 * declaration and often another file; it is left for PHPStan to report.
 *
 * PHPStan describes built-in callees without attributes, so their marks are read through PHP's
 * own reflection; plugin-phpstan's map of them covers every mark the running PHP reports.
 * A caller parameter a closure or arrow function forwards is marked too, unless the closure
 * declares a parameter of the same name. A nullsafe call is not resolved.
 */
final class AddForwardedSensitiveParameterRector extends AbstractRector implements DocumentedRuleInterface
{
    private readonly SensitiveParameterMarker $sensitiveParameterMarker;

    public function __construct(
        private readonly ReflectionResolver $reflectionResolver,
        private readonly PhpAttributeAnalyzer $phpAttributeAnalyzer,
    ) {
        $this->sensitiveParameterMarker = new SensitiveParameterMarker();
    }

    #[Override]
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition(
            'Mark a parameter #[\SensitiveParameter] when it is passed into a sensitive parameter',
            [
                new CodeSample(
                    <<<'CODE_SAMPLE'
                        function hashPassword(string $password): string
                        {
                            return password_hash($password, PASSWORD_DEFAULT);
                        }
                        CODE_SAMPLE,
                    <<<'CODE_SAMPLE'
                        function hashPassword(#[\SensitiveParameter] string $password): string
                        {
                            return password_hash($password, PASSWORD_DEFAULT);
                        }
                        CODE_SAMPLE,
                ),
            ],
        );
    }

    /** @return array<class-string<Node>> */
    #[Override]
    public function getNodeTypes(): array
    {
        return [ClassMethod::class, Function_::class];
    }

    #[Override]
    public function refactor(Node $node): ClassMethod|Function_|null
    {
        if (! $node instanceof ClassMethod && ! $node instanceof Function_) {
            return null;
        }

        $unmarked = $this->unmarkedParameters($node);

        if ($unmarked === [] || $node->stmts === null) {
            return null;
        }

        return $this->markForwarded($node->stmts, $unmarked, []) ? $node : null;
    }

    /**
     * Marks the unmarked parameters the nodes forward into a sensitive parameter, and removes them
     * from $unmarked. A closure or arrow function is walked with its own parameters shadowing the
     * caller's, as the PHPStan rule skips the parameters of the innermost closure only.
     *
     * @param array<Node>          $nodes
     * @param array<string, Param> $unmarked
     * @param list<string>         $shadowed
     */
    private function markForwarded(array $nodes, array &$unmarked, array $shadowed): bool
    {
        $hasChanged = false;

        $this->traverseNodesWithCallable($nodes, function (
            Node $subNode,
        ) use (
            &$unmarked,
            &$hasChanged,
            $shadowed,
        ): int|null {
            if ($subNode instanceof Closure || $subNode instanceof ArrowFunction) {
                $body = $subNode instanceof Closure ? $subNode->stmts : [$subNode->expr];

                if ($this->markForwarded($body, $unmarked, $this->parameterNames($subNode))) {
                    $hasChanged = true;
                }

                return NodeVisitor::DONT_TRAVERSE_CHILDREN;
            }

            if ($subNode instanceof FunctionLike || $subNode instanceof ClassLike) {
                return NodeVisitor::DONT_TRAVERSE_CHILDREN;
            }

            if (! $subNode instanceof CallLike || $subNode->isFirstClassCallable()) {
                return null;
            }

            $callee = $this->reflectionResolver->resolveFunctionLikeReflectionFromCall($subNode);

            if ($callee === null) {
                return null;
            }

            foreach (array_values($subNode->getArgs()) as $position => $arg) {
                if (! $arg->value instanceof Variable || ! is_string($arg->value->name)) {
                    continue;
                }

                $name = $arg->value->name;

                if (
                    ! array_key_exists($name, $unmarked)
                    || in_array($name, $shadowed, true)
                    || ! $this->landsInSensitive($callee, $arg, $position)
                ) {
                    continue;
                }

                $this->sensitiveParameterMarker->mark($unmarked[$name]);
                unset($unmarked[$name]);
                $hasChanged = true;
            }

            return null;
        });

        return $hasChanged;
    }

    /** @return list<string> */
    private function parameterNames(Closure|ArrowFunction $closure): array
    {
        $names = [];

        foreach ($closure->params as $param) {
            if (! $param->var instanceof Variable || ! is_string($param->var->name)) {
                continue;
            }

            $names[] = $param->var->name;
        }

        return $names;
    }

    /** @return array<string, Param> */
    private function unmarkedParameters(ClassMethod|Function_ $functionLike): array
    {
        $unmarked = [];

        foreach ($functionLike->params as $param) {
            if (
                ! $param->var instanceof Variable
                || ! is_string($param->var->name)
                || $this->phpAttributeAnalyzer->hasPhpAttribute($param, SensitiveParameter::class)
            ) {
                continue;
            }

            $unmarked[$param->var->name] = $param;
        }

        return $unmarked;
    }

    /** A callee with several signatures counts a parameter as sensitive when any of them marks it. */
    private function landsInSensitive(FunctionReflection|MethodReflection $callee, Arg $arg, int $position): bool
    {
        foreach ($callee->getVariants() as $parametersAcceptor) {
            $parameters = $this->parametersFor($parametersAcceptor->getParameters(), $arg, $position);

            if (
                array_any(
                    $parameters,
                    fn (ParameterReflection $parameter): bool => $this->isSensitive($callee, $parameter),
                )
            ) {
                return true;
            }
        }

        return false;
    }

    private function isSensitive(FunctionReflection|MethodReflection $callee, ParameterReflection $parameter): bool
    {
        if ($this->sensitiveParameterMarker->isMarked($parameter)) {
            return true;
        }

        if ($callee instanceof FunctionReflection) {
            $functionName = $callee->getName();

            if (! $callee->isBuiltin() || ! function_exists($functionName)) {
                return false;
            }

            return $this->isNativelyMarked(new ReflectionFunction($functionName)->getParameters(), $parameter);
        }

        $declaringClass = $callee->getDeclaringClass();

        if (! $declaringClass->isBuiltin() || ! method_exists($declaringClass->getName(), $callee->getName())) {
            return false;
        }

        return $this->isNativelyMarked(
            new ReflectionMethod($declaringClass->getName(), $callee->getName())->getParameters(),
            $parameter,
        );
    }

    /** @param list<ReflectionParameter> $nativeParameters */
    private function isNativelyMarked(array $nativeParameters, ParameterReflection $parameter): bool
    {
        return array_any(
            $nativeParameters,
            static fn (ReflectionParameter $nativeParameter): bool => $nativeParameter->getName()
                === $parameter->getName()
                && $nativeParameter->getAttributes(SensitiveParameter::class) !== [],
        );
    }

    /**
     * The callee parameters the argument lands in: a named argument its namesake, a spread every
     * parameter from its position on, an argument past the end the variadic parameter.
     *
     * @param list<ParameterReflection> $parameters
     *
     * @return list<ParameterReflection>
     */
    private function parametersFor(array $parameters, Arg $arg, int $position): array
    {
        if ($arg->name instanceof Identifier) {
            foreach ($parameters as $parameter) {
                if ($parameter->getName() === $arg->name->toString()) {
                    return [$parameter];
                }
            }

            return [];
        }

        if (array_key_exists($position, $parameters)) {
            return $arg->unpack ? array_slice($parameters, $position) : [$parameters[$position]];
        }

        $last = array_key_last($parameters);

        if ($last === null || ! $parameters[$last]->isVariadic()) {
            return [];
        }

        return [$parameters[$last]];
    }
}
