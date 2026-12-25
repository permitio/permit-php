<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\Arguments;
use Permit\Internal\Dump;
use Permit\Internal\Http\Query;
use Permit\Model\SearchOperator;
use Permit\NotSet;

/** Which users {@see \Permit\Service\UsersService} lists. Without a value, it lists all. */
final readonly class UserFilter
{
    /**
     * @param string|NotSet $search Lists only users whose key, email, first name or last name has
     *     this text, in upper or lower case
     * @param SearchOperator|string|NotSet $searchOperator Where the text of $search has to be.
     *     Without it, that is anywhere, as with `contains`.
     * @param string|NotSet $role Lists only users who have the role with this key or ID in a
     *     tenant. Roles on resource instances do not count. An empty text lists the users who have
     *     no role at all, also none on a resource instance.
     * @param bool $includeResourceInstanceRoles Whether the tenants of each user also hold the
     *     roles of the user on resource instances
     */
    public function __construct(
        #[\SensitiveParameter]
        public string|NotSet $search = NotSet::Value,
        public SearchOperator|string|NotSet $searchOperator = NotSet::Value,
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
     * @throws \InvalidArgumentException If $search or $searchOperator is blank, or a text is not
     *     valid UTF-8
     */
    public function query(): Query
    {
        return Query::of([
            'search' => Arguments::filterText('search', $this->search),
            'search_operator' => Arguments::filterText('searchOperator', $this->searchOperator),
            'role' => $this->role,
            'include_resource_instance_roles' => $this->includeResourceInstanceRoles
                ? true
                : NotSet::Value,
        ]);
    }
}
