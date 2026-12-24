<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The condition sets of an environment. A user set holds the users, and a resource set the
 * resources, whose attributes match its conditions. A rule gives a user set a permission on a
 * resource set, see {@see ConditionSetRulesService::create()}.
 *
 * A set can have a parent of the same type, and for the same resource. It then holds only what
 * matches its own conditions and those of all sets above it.
 */
final readonly class ConditionSetsService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
