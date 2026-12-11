<?php

declare(strict_types=1);

namespace Rector\Rector {
    use Rector\Contract\Rector\RectorInterface;
    use Rector\NodeNameResolver\NodeNameResolver;
    use Rector\NodeTypeResolver\NodeTypeResolver;
    use Rector\PhpParser\Comparing\NodeComparator;
    use Rector\PhpParser\Node\NodeFactory;

    /**
     * AbstractRector with its protected services nullable: Rector sets them through autowire() after
     * construction, which Psalm cannot see, so it would report them as never initialised in every rule
     * declaring a constructor. Psalm merges this declaration into the real class.
     */
    abstract class AbstractRector implements RectorInterface
    {
        protected NodeComparator|null $nodeComparator = null;

        protected NodeFactory|null $nodeFactory = null;

        protected NodeNameResolver|null $nodeNameResolver = null;

        protected NodeTypeResolver|null $nodeTypeResolver = null;
    }
}

namespace Rector\Testing\Contract {
    /**
     * Only Rector's PHPUnit test cases implement it, so its method runs from the command line alone.
     *
     * @psalm-cli-only
     */
    interface RectorTestInterface
    {
        public function provideConfigFilePath(): string;
    }
}
