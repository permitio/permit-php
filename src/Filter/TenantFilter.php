<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\AttributeFilters;
use Permit\Internal\Http\Query;
use Permit\NotSet;

/** Which tenants {@see \Permit\Service\TenantsService} lists. Without a value, it lists all. */
final readonly class TenantFilter
{
    /**
     * @param string|NotSet $search Lists only the tenants whose name or key has this text. An empty
     *     text does not filter.
     * @param array<array-key, string|int|float|bool>|NotSet $attributes Lists only the tenants that
     *     have all of these attribute values, such as `['tier' => 'gold']`. The API compares the
     *     text of the values, with the same case. So `true` also finds the text `"true"`, and `10`
     *     does not find a value that was saved as `10.0`.
     */
    public function __construct(
        public string|NotSet $search = NotSet::Value,
        #[\SensitiveParameter]
        public array|NotSet $attributes = NotSet::Value,
    ) {}

    /**
     * @internal
     *
     * @throws \InvalidArgumentException If a text is not valid UTF-8, there are no attributes, or
     *     one has a blank name or a value of another type
     */
    public function query(): Query
    {
        $query = Query::of(['search' => $this->search]);
        if ($this->attributes === NotSet::Value) {
            return $query;
        }
        if ($this->attributes === []) {
            throw new \InvalidArgumentException(
                'attributes is empty, which names nothing to look for. Leave it out to get all.',
            );
        }

        return $query->and(AttributeFilters::query($this->attributes));
    }
}
