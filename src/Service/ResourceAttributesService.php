<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The attributes that instances of a resource can have, with the type of each one. Conditions of a
 * resource set can use them.
 */
final readonly class ResourceAttributesService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
