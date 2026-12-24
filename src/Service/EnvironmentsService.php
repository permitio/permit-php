<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The environments of a project. The scope of the client does not matter here: each method takes
 * the project and the environment that it acts on.
 *
 * An API key of the organization works for every project, and the key of a project for the
 * environments of that project. The key of an environment works only for that environment, and
 * cannot create or copy one. A change needs a key with write or admin access.
 */
final readonly class EnvironmentsService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
