<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\Arguments;
use Permit\Internal\Http\Query;
use Permit\NotSet;

/**
 * Which role assignments {@see \Permit\Permit::getLocalRoleAssignments()} lists. Without a value,
 * it lists all.
 */
final readonly class LocalRoleAssignmentFilter
{
    /**
     * @param string|NotSet $user Lists only the role assignments of the user with this key
     * @param string|NotSet $role Lists only the assignments of the role with this key
     * @param string|NotSet $tenant Lists only the role assignments in the tenant with this key
     * @param string|NotSet $resource Lists only the role assignments on objects of the resource
     *     type with this key, such as `document`
     * @param string|NotSet $resourceInstance Lists only the role assignments on this object, such
     *     as `document:budget`
     */
    public function __construct(
        public string|NotSet $user = NotSet::Value,
        public string|NotSet $role = NotSet::Value,
        public string|NotSet $tenant = NotSet::Value,
        public string|NotSet $resource = NotSet::Value,
        public string|NotSet $resourceInstance = NotSet::Value,
    ) {}

    /**
     * @internal
     *
     * @throws \InvalidArgumentException If a text is blank or not valid UTF-8
     */
    public function query(): Query
    {
        return Query::of([
            'user' => Arguments::filterText('user', $this->user),
            'role' => Arguments::filterText('role', $this->role),
            'tenant' => Arguments::filterText('tenant', $this->tenant),
            'resource' => Arguments::filterText('resource', $this->resource),
            'resource_instance' => Arguments::filterText(
                'resourceInstance',
                $this->resourceInstance,
            ),
        ]);
    }
}
