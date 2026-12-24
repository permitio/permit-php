<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\AttributeFilters;
use Permit\Internal\Http\Query;
use Permit\NotSet;

/** Which roles {@see \Permit\Service\RolesService} lists. Without a value, it lists all. */
final readonly class RoleFilter
{
    /**
     * @param string|NotSet $search Lists only roles whose name or key has this text
     * @param array<array-key, string|int|float|bool>|NotSet $attributes Lists only roles that have
     *     each of these values, by the name of the attribute, such as `['tier' => 'gold']`. The API
     *     compares the text of the values, with the same case. So `true` also finds the text
     *     `"true"`, and `10` does not find a value that was saved as `10.0`. An empty array is
     *     refused, because it would list all roles.
     */
    public function __construct(
        public string|NotSet $search = NotSet::Value,
        #[\SensitiveParameter]
        public array|NotSet $attributes = NotSet::Value,
    ) {}

    /**
     * @internal
     *
     * @throws \InvalidArgumentException If there is no attribute in $attributes, one has a blank
     *     name or a value of another type, or a text is not valid UTF-8
     */
    public function query(): Query
    {
        if ($this->attributes === []) {
            throw new \InvalidArgumentException(
                'attributes is empty, which names nothing to look for. Leave it out to get all.',
            );
        }
        $search = Query::of(['search' => $this->search]);

        return $this->attributes === NotSet::Value
            ? $search
            : $search->and(AttributeFilters::query($this->attributes));
    }
}
