<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The actions of a resource, such as `read`. A role or a condition set permits a user to perform an
 * action on a resource.
 */
final readonly class ResourceActionsService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
