<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\Arguments;
use Permit\Internal\Http\Query;
use Permit\NotSet;

/**
 * Which resource instances {@see \Permit\Service\ResourceInstancesService} lists. Without a value,
 * it lists all.
 */
final readonly class ResourceInstanceFilter
{
    /**
     * @param string|NotSet $tenant Lists only the instances in the tenant with this key or ID
     * @param string|NotSet $resource Lists only the instances of the resource with this key or ID,
     *     such as `document`
     * @param list<string>|NotSet $search Lists only the instances that match one of these keys or
     *     IDs. A key is given without its resource, such as `doc-1`.
     *     {@see \Permit\Service\ResourceInstancesService::list()} and
     *     {@see \Permit\Service\ResourceInstancesService::all()} find each key that contains a
     *     value, in upper or lower case, and take up to 25 values.
     *     {@see \Permit\Service\ResourceInstancesService::listDetailed()} and
     *     {@see \Permit\Service\ResourceInstancesService::allDetailed()} find only equal keys, and
     *     take up to 100.
     */
    public function __construct(
        public string|NotSet $tenant = NotSet::Value,
        public string|NotSet $resource = NotSet::Value,
        public array|NotSet $search = NotSet::Value,
    ) {}

    /**
     * @internal
     *
     * @throws \InvalidArgumentException If a text is blank or not valid UTF-8, or $search is empty
     */
    public function query(): Query
    {
        return Query::of([
            'tenant' => Arguments::filterText('tenant', $this->tenant),
            'resource' => Arguments::filterText('resource', $this->resource),
            'search' => Arguments::filterTexts('search', $this->search),
        ]);
    }
}
