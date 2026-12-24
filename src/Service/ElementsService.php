<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * Permit Elements, the embedded user interfaces.
 *
 * {@see ElementsService::loginAs()} uses the API key. The other methods act as the logged-in user:
 * they send the token of that user in place of the API key, and the client does not keep it. If
 * they fail with an unauthorized error, the token is not valid or no longer valid, so log the user
 * in again.
 */
final readonly class ElementsService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
