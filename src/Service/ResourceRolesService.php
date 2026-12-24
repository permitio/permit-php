<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The roles of a resource, and their derivations. A user has such a role on one instance of the
 * resource, such as `editor` on one document.
 *
 * A role derivation gives the role to users who have another role on a related resource. For
 * example, the owner of a folder is an editor of each document in it.
 */
final readonly class ResourceRolesService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
