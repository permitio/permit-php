<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The tenant roles of an environment. A user has such a role in a tenant, and it can grant
 * permissions on every resource. For the roles of one resource, see
 * {@see ResourceRolesService::create()}.
 */
final readonly class RolesService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
