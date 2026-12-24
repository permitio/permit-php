<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The projects of the organization that the API key belongs to. The scope of the client does not
 * matter here: each method takes the project that it acts on.
 *
 * An API key of the organization works for every project. The key of a project or an environment
 * reads only its own project, and cannot create one. A change needs a key with write or admin
 * access to the project.
 */
final readonly class ProjectsService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
