<?php

declare(strict_types=1);

namespace Bluenostrum\Rector\Rule;

use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Param;
use PHPStan\Reflection\AttributeReflection;
use PHPStan\Reflection\ExtendedParameterReflection;
use PHPStan\Reflection\ParameterReflection;
use SensitiveParameter;

use function array_any;
use function strtolower;

/**
 * Reads #[\SensitiveParameter] from PHPStan reflection and adds it to a parameter node, for the
 * fixers of plugin-phpstan's SensitiveParameter rules.
 */
final readonly class SensitiveParameterMarker
{
    public function isMarked(ParameterReflection $parameterReflection): bool
    {
        if (! $parameterReflection instanceof ExtendedParameterReflection) {
            return false;
        }

        return array_any(
            $parameterReflection->getAttributes(),
            static fn (AttributeReflection $attributeReflection): bool => strtolower($attributeReflection->getName())
                === strtolower(SensitiveParameter::class),
        );
    }

    /**
     * The name is written fully qualified; phpcbf imports it. Rector's printer targets PHP 7.4, so
     * the attribute lands on its own line before the parameter.
     */
    public function mark(Param $param): void
    {
        $param->attrGroups[] = new AttributeGroup([new Attribute(new FullyQualified(SensitiveParameter::class))]);
    }
}
