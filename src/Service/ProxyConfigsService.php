<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The proxy configs of an environment. A proxy config has the credential that the Permit proxy adds
 * to the requests it sends on to a backend service, and the rules that map a request to a resource
 * and an action.
 *
 * The credential is a value that does not print. If the API key of the client cannot change proxy
 * configs, the API gives the text `********` in place of the credential.
 */
final readonly class ProxyConfigsService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
