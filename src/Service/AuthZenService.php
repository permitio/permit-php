<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The AuthZEN Authorization API of the PDP, for an application that already uses its terms.
 * {@see \Permit\Permit::check()} and the other checks ask the same PDP.
 *
 * Every request sends the context of the client. None sends its default tenant: name the tenant as
 * `tenant` in the properties of the resource.
 *
 * The searches read every page and return all results. One timeout covers all pages.
 */
final readonly class AuthZenService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $pdp,
    ) {}
}
