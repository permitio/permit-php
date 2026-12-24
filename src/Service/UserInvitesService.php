<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/** The invites for people to become users with a role in a tenant. */
final readonly class UserInvitesService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
