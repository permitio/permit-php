<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The API keys of the organization. The scope of the client does not apply here.
 *
 * To read, create, delete or rotate a key, the client needs an API key with admin access to the
 * organization, project or environment that the key is for. {@see ApiKeysService::list()} and
 * {@see ApiKeysService::getEnvironmentKey()} say what they need.
 *
 * The secret of a key is a value that does not print.
 */
final readonly class ApiKeysService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
