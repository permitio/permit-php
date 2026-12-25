<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\Arguments;
use Permit\Internal\Http\Query;
use Permit\NotSet;

/**
 * Which condition set rules {@see \Permit\Service\ConditionSetRulesService} lists. Without a value,
 * it lists all.
 */
final readonly class ConditionSetRuleFilter
{
    /**
     * @param string|NotSet $userSet Lists only the rules of the user set with this key
     * @param string|NotSet $permission Lists only the rules that give the permission to perform the
     *     action with this key, such as `read`. The API finds no rule for an action that is given
     *     with its resource, such as `document:read`.
     * @param string|NotSet $resourceSet Lists only the rules for the resource set with this key
     */
    public function __construct(
        public string|NotSet $userSet = NotSet::Value,
        public string|NotSet $permission = NotSet::Value,
        public string|NotSet $resourceSet = NotSet::Value,
    ) {}

    /**
     * @internal
     *
     * @throws \InvalidArgumentException If a text is blank or not valid UTF-8
     */
    public function query(): Query
    {
        return Query::of([
            'user_set' => Arguments::filterText('userSet', $this->userSet),
            'permission' => Arguments::filterText('permission', $this->permission),
            'resource_set' => Arguments::filterText('resourceSet', $this->resourceSet),
        ]);
    }
}
