<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The resources of an environment. A resource is a type of object to protect, such as `document`,
 * with its actions, attributes, roles and relations.
 */
final readonly class ResourcesService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
