<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Caller;

/**
 * The condition set rules of an environment. A rule gives the users of a user set a permission on
 * the resources of a resource set, see {@see ConditionSetsService::create()}.
 */
final readonly class ConditionSetRulesService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Caller $api,
    ) {}
}
