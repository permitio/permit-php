<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * Policy guards, which set permissions for several projects at once and lock them there. A guard
 * scope names the projects, and its rules are the permissions.
 *
 * Guards belong to the organization of the API key. The project and the environment of the client
 * do not apply. The calls need an API key of the organization with admin access. With the key of a
 * project or an environment, {@see PolicyGuardsService::listScopes()} gives no scopes and no error,
 * also when there is one. The other calls then fail with a forbidden or a not-found error.
 *
 * Early access: the API can change, and this class with it, also in a minor release.
 */
final readonly class PolicyGuardsService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
