<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\AttributeFilters;
use Permit\Internal\Http\Query;
use Permit\NotSet;

/**
 * Which resources {@see \Permit\Service\ResourcesService} lists. Without a value, it lists all but
 * those that Permit defines itself.
 */
final readonly class ResourceFilter
{
    /**
     * @param string|NotSet $search Lists only resources whose name or key has this text
     * @param bool $includeBuiltIn Whether to list the resources that Permit defines itself too
     * @param array<array-key, string|int|float|bool>|NotSet $attributes Lists only resources that
     *     have all these values among their type attributes, such as `['owner' => 'billing']`. The
     *     API compares the text of the values, with the same case. So `true` also finds the text
     *     `"true"`, and `10` does not find a value that was saved as `10.0`. An empty array is
     *     refused, because it would list all resources.
     */
    public function __construct(
        public string|NotSet $search = NotSet::Value,
        public bool $includeBuiltIn = false,
        #[\SensitiveParameter]
        public array|NotSet $attributes = NotSet::Value,
    ) {}

    /**
     * @internal
     *
     * @throws \InvalidArgumentException If a text is not valid UTF-8, or there is no attribute,
     *     one without a name, or one whose value is no text, number or boolean
     */
    public function query(): Query
    {
        $query = Query::of([
            'search' => $this->search,
            'include_built_in' => $this->includeBuiltIn ? true : NotSet::Value,
        ]);

        return match ($this->attributes) {
            NotSet::Value => $query,
            [] => throw new \InvalidArgumentException(
                'attributes is empty, which names nothing to look for. Leave it out to get all.',
            ),
            default => $query->and(AttributeFilters::query($this->attributes)),
        };
    }
}
