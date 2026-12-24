<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The action groups of a resource. A group names several actions of the resource, so that one
 * permission can stand for all of them.
 */
final readonly class ResourceActionGroupsService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
