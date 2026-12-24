<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The relations of a resource to other resources, such as a folder that is the parent of a
 * document. A relation is defined on its object, which is the document in this example, and names
 * its subject.
 */
final readonly class ResourceRelationsService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
