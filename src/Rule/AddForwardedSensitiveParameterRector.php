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
use function function_exists;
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

    /**
     * The unmarked caller parameter the argument passes as is, unless the enclosing closure
     * shadows it; null for any other argument.
     *
     * @param array<string, Param> $unmarked
     * @param array<Param>         $shadowed
     */
    private function forwardedParameter(Arg $arg, array $unmarked, array $shadowed): Param|null
    {
        if (! $arg->value instanceof Variable || ! is_string($arg->value->name)) {
            return null;
        }

        $name      = $arg->value->name;
        $parameter = $unmarked[$name] ?? null;

        if (
            $parameter === null
            || array_any($shadowed, fn (Param $param): bool => $this->isName($param, $name))
        ) {
            return null;
        }

        return $parameter;
    }

    /** @return array<class-string<Node>> */
    #[Override]
    public function getNodeTypes(): array
    {
        return [ClassMethod::class, Function_::class];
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

    private function isSensitive(FunctionReflection|MethodReflection $callee, ParameterReflection $parameter): bool
    {
        if ($this->sensitiveParameterMarker->isMarked($parameter)) {
            return true;
        }

        return $this->isNativelyMarked($this->nativeParameters($callee), $parameter);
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

    /**
     * Marks the unmarked parameters the call passes as is into a sensitive parameter of its callee,
     * and removes them from $unmarked.
     *
     * @param array<string, Param> $unmarked
     * @param array<Param>         $shadowed
     */
    private function markArguments(CallLike $call, array &$unmarked, array $shadowed): bool
    {
        if ($call->isFirstClassCallable()) {
            return false;
        }

        $callee = $this->reflectionResolver->resolveFunctionLikeReflectionFromCall($call);

        if ($callee === null) {
            return false;
        }

        $hasChanged = false;
        $position   = -1;

        foreach ($call->getArgs() as $arg) {
            ++$position;
            $parameter = $this->forwardedParameter($arg, $unmarked, $shadowed);

            if (! $parameter instanceof Param || ! $this->landsInSensitive($callee, $arg, $position)) {
                continue;
            }

            $this->sensitiveParameterMarker->mark($parameter);
            unset($unmarked[$this->getName($parameter)]);
            $hasChanged = true;
        }

        return $hasChanged;
    }

    /**
     * Marks the unmarked parameters the nodes forward into a sensitive parameter, and removes them
     * from $unmarked. A closure or arrow function is walked with its own parameters shadowing the
     * caller's, as the PHPStan rule skips the parameters of the innermost closure only.
     *
     * @param array<Node>          $nodes
     * @param array<string, Param> $unmarked
     * @param array<Param>         $shadowed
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
            if (
                ($subNode instanceof Closure || $subNode instanceof ArrowFunction)
                && $this->markForwardedInClosure($subNode, $unmarked)
            ) {
                $hasChanged = true;
            }

            if ($subNode instanceof FunctionLike || $subNode instanceof ClassLike) {
                return NodeVisitor::DONT_TRAVERSE_CHILDREN;
            }

            if ($subNode instanceof CallLike && $this->markArguments($subNode, $unmarked, $shadowed)) {
                $hasChanged = true;
            }

            return null;
        });

        return $hasChanged;
    }

    /**
     * Marks the unmarked parameters the closure's body forwards, its own parameters shadowing the
     * caller's.
     *
     * @param array<string, Param> $unmarked
     */
    private function markForwardedInClosure(Closure|ArrowFunction $closure, array &$unmarked): bool
    {
        $body = $closure instanceof Closure ? $closure->stmts : [$closure->expr];

        return $this->markForwarded($body, $unmarked, $closure->params);
    }

    /** @return list<ReflectionParameter> none when the running PHP lacks the function */
    private function nativeFunctionParameters(string $function): array
    {
        return function_exists($function) ? new ReflectionFunction($function)->getParameters() : [];
    }

    /**
     * @param class-string $class
     *
     * @return list<ReflectionParameter> none when the running PHP lacks the method
     */
    private function nativeMethodParameters(string $class, string $method): array
    {
        return method_exists($class, $method) ? new ReflectionMethod($class, $method)->getParameters() : [];
    }

    /**
     * The parameters PHP's own reflection gives a built-in callee, which PHPStan describes without
     * attributes; none for any other callee, whose attributes PHPStan reads.
     *
     * @return list<ReflectionParameter>
     */
    private function nativeParameters(FunctionReflection|MethodReflection $callee): array
    {
        if ($callee instanceof FunctionReflection) {
            return $callee->isBuiltin() ? $this->nativeFunctionParameters($callee->getName()) : [];
        }

        $declaringClass = $callee->getDeclaringClass();

        return $declaringClass->isBuiltin()
            ? $this->nativeMethodParameters($declaringClass->getName(), $callee->getName())
            : [];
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

    /** @return array<string, Param> */
    private function unmarkedParameters(ClassMethod|Function_ $functionLike): array
    {
        $unmarked = [];

        foreach ($functionLike->params as $param) {
            if ($this->phpAttributeAnalyzer->hasPhpAttribute($param, SensitiveParameter::class)) {
                continue;
            }

            $unmarked[$this->getName($param)] = $param;
        }

        return $unmarked;
    }
}
