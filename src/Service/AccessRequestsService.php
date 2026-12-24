<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The requests of users for access. The client uses its API key, and each method acts as the user
 * that it takes: the one who asks in {@see AccessRequestsService::create()} and
 * {@see AccessRequestsService::cancel()}, and the reviewer in
 * {@see AccessRequestsService::approve()} and {@see AccessRequestsService::deny()}. The methods of
 * `elements` do the same as the logged-in user.
 *
 * These methods fail with an unauthorized error also if the user or the tenant does not exist, or
 * the user is not in the tenant.
 *
 * Early access: the API can change, and this class with it, also in a minor release.
 */
final readonly class AccessRequestsService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
