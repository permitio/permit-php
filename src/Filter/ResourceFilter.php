<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\Arguments;
use Permit\Internal\AttributeFilters;
use Permit\Internal\Dump;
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
     * @throws \InvalidArgumentException If a text is blank or not valid UTF-8, or there is no
     *     attribute, one without a name, or one whose value is no text, number or boolean
     */
    public function query(): Query
    {
        $query = Query::of([
            'search' => Arguments::filterText('search', $this->search),
            'include_built_in' => $this->includeBuiltIn ? true : NotSet::Value,
        ]);

        return $query->and(AttributeFilters::query($this->attributes));
    }
}
