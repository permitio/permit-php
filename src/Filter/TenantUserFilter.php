<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\Arguments;
use Permit\Internal\Dump;
use Permit\Internal\Http\Query;
use Permit\NotSet;

/**
 * Which users of a tenant {@see \Permit\Service\TenantsService::listTenantUsers()} lists. Without a
 * value, it lists all.
 */
final readonly class TenantUserFilter
{
    /**
     * @param string|NotSet $search Lists only the users whose email, key, first name or last name
     *     has this text
     * @param string|NotSet $role Lists only the users who have the role with this key or ID in the
     *     tenant. Roles on resource instances do not count. An empty text lists the users of the
     *     tenant who have no role at all, also none in another tenant or on a resource instance.
     * @param bool $includeResourceInstanceRoles Whether to read the roles that the users have on
     *     resource instances
     */
    public function __construct(
        #[\SensitiveParameter]
        public string|NotSet $search = NotSet::Value,
        public string|NotSet $role = NotSet::Value,
        public bool $includeResourceInstanceRoles = false,
    ) {}

    /**
     * Returns what var_dump() and print_r() show: "[REDACTED]" in place of the search text.
     *
     * @return array<array-key, mixed>
     */
    public function __debugInfo(): array
    {
        return Dump::of(get_object_vars($this), 'search');
    }

    /**
     * @internal
     *
     * @throws \InvalidArgumentException If $search is blank, or a text is not valid UTF-8
     */
    public function query(): Query
    {
        return Query::of([
            'search' => Arguments::filterText('search', $this->search),
            'role' => $this->role,
            'include_resource_instance_roles' => $this->includeResourceInstanceRoles
                ? true
                : NotSet::Value,
        ]);
    }
}
