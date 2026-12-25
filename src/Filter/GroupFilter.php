<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\Arguments;
use Permit\Internal\Dump;
use Permit\Internal\Http\Query;
use Permit\NotSet;

/** Which groups {@see \Permit\Service\GroupsService} lists. Without a value, it lists all. */
final readonly class GroupFilter
{
    /**
     * @param string|NotSet $tenant Lists only the groups of the tenant with this key or ID
     * @param string|NotSet $resource Lists only the groups of the resource type with this key or
     *     ID, such as `group`. The API answers with status 400 if the type has no role `member`,
     *     for example after its last group was deleted.
     * @param string|NotSet $search Lists only the groups whose key contains this text
     */
    public function __construct(
        public string|NotSet $tenant = NotSet::Value,
        public string|NotSet $resource = NotSet::Value,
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
     * @throws \InvalidArgumentException If a text is not valid UTF-8, or the tenant or the resource
     *     type is blank
     */
    public function query(): Query
    {
        return Query::of([
            'tenant' => Arguments::filterText('tenant', $this->tenant),
            'resource' => Arguments::filterText('resource', $this->resource),
            'search' => $this->search,
        ]);
    }
}
