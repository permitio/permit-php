<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\Arguments;
use Permit\Internal\AttributeFilters;
use Permit\Internal\Dump;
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
     * Returns what var_dump() and print_r() show: "[REDACTED]" in place of the attributes.
     *
     * @return array<array-key, mixed>
     */
    public function __debugInfo(): array
    {
        return Dump::of(get_object_vars($this), 'attributes');
    }

    /**
     * @internal
     *
     * @throws \InvalidArgumentException If there is no attribute in $attributes, one has a blank
     *     name or a value of another type, or a text is blank or not valid UTF-8
     */
    public function query(): Query
    {
        return Query::of(['search' => Arguments::filterText('search', $this->search)])
            ->and(AttributeFilters::query($this->attributes));
    }
}
