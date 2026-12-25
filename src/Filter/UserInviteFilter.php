<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\Arguments;
use Permit\Internal\Dump;
use Permit\Internal\Http\Query;
use Permit\NotSet;

/** Which invites {@see \Permit\Service\UserInvitesService} lists. Without a value, it lists all. */
final readonly class UserInviteFilter
{
    /**
     * @param string|NotSet $role Lists only the invites to this role
     * @param string|NotSet $tenant Lists only the invites to this tenant
     * @param string|NotSet $search Lists only the invites whose email, key or name has this text.
     *     An empty text does not filter.
     */
    public function __construct(
        public string|NotSet $role = NotSet::Value,
        public string|NotSet $tenant = NotSet::Value,
        #[\SensitiveParameter]
        public string|NotSet $search = NotSet::Value,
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
     * @throws \InvalidArgumentException If the role or the tenant is blank, or a text is not valid
     *     UTF-8
     */
    public function query(): Query
    {
        return Query::of([
            'role' => Arguments::filterText('role', $this->role),
            'tenant' => Arguments::filterText('tenant', $this->tenant),
            'search' => $this->search,
        ]);
    }
}
