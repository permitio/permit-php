<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The configurations of the PDPs of an environment. A refresh tells PDPs to read all their data
 * again now, for example after a change in an external data source. A refresh needs an API key with
 * write or admin access to the environment.
 */
final readonly class PdpsService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
