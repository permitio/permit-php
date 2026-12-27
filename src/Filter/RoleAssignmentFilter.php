<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\Arguments;
use Permit\Internal\Http\Query;
use Permit\NotSet;

/**
 * Which role assignments {@see \Permit\Service\RoleAssignmentsService} lists. An assignment has to
 * match every filter that has a value. Without a value, it lists all.
 */
final readonly class RoleAssignmentFilter
{
    /**
     * @param list<string>|NotSet $users Lists only the assignments of the users with these keys or
     *     IDs, up to 100
     * @param list<string>|NotSet $roles Lists only the assignments of the roles with these keys or
     *     IDs, up to 100
     * @param list<string>|NotSet $tenants Lists only the assignments in the tenants with these keys
     *     or IDs, up to 100
     * @param string|NotSet $resource Lists only the assignments on the instances of the resource
     *     with this key or ID, such as `document`
     * @param string|NotSet $resourceInstance Lists only the assignments on this resource instance,
     *     such as `document:doc-1`, or its ID. Name at most one tenant with it, because the API
     *     looks for the instance only in the last one. The call fails with a not-found error if
     *     there is no such instance.
     */
    public function __construct(
        public array|NotSet $users = NotSet::Value,
        public array|NotSet $roles = NotSet::Value,
        public array|NotSet $tenants = NotSet::Value,
        public string|NotSet $resource = NotSet::Value,
        public string|NotSet $resourceInstance = NotSet::Value,
    ) {}

    /**
     * @internal
     *
     * @throws \InvalidArgumentException If a list is empty, or a text is blank or not valid UTF-8
     */
    public function query(): Query
    {
        return Query::of([
            'user' => Arguments::filterTexts('users', $this->users),
            'role' => Arguments::filterTexts('roles', $this->roles),
            'tenant' => Arguments::filterTexts('tenants', $this->tenants),
            'resource' => Arguments::filterText('resource', $this->resource),
            'resource_instance' => Arguments::filterText(
                'resourceInstance',
                $this->resourceInstance,
            ),
        ]);
    }
}
