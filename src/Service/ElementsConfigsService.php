<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The configurations of Permit Elements.
 *
 * Early access: the API can change, and this class with it, also in a minor release.
 */
final readonly class ElementsConfigsService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
