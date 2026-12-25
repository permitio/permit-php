<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\AttributeFilters;
use Permit\Internal\Dump;
use Permit\Internal\Http\Query;
use Permit\NotSet;

/**
 * Which action groups of a resource {@see \Permit\Service\ResourceActionGroupsService} lists.
 * Without a value, it lists all.
 */
final readonly class ResourceActionGroupFilter
{
    /**
     * @param array<array-key, string|int|float|bool>|NotSet $attributes Lists only action groups
     *     that have all these values among their attributes, such as `['risk' => 'high']`. The API
     *     compares the text of the values, with the same case. So `true` also finds the text
     *     `"true"`, and `10` does not find a value that was saved as `10.0`. An empty array is
     *     refused, because it would list all action groups.
     */
    public function __construct(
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
     * @throws \InvalidArgumentException If there is no attribute, one without a name, or one whose
     *     value is no text, number or boolean
     */
    public function query(): Query
    {
        return AttributeFilters::query($this->attributes);
    }
}
