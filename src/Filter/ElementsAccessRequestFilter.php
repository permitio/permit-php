<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\Arguments;
use Permit\Internal\Http\Query;
use Permit\Model\RequestStatus;
use Permit\NotSet;

/**
 * Which access requests {@see \Permit\Service\ElementsService::listAccessRequests()} lists. Without
 * a value, it lists all that the user can see.
 *
 * Early access: the API can change, and this class with it, also in a minor release.
 */
final readonly class ElementsAccessRequestFilter
{
    /**
     * @param RequestStatus|string|NotSet $status Lists only the requests with this status
     * @param string|NotSet $tenant Lists only the requests in the tenant with this key or ID. Give
     *     it also for the tenant that the user logged in to.
     * @param string|NotSet $role Lists only the requests for the role with this key or ID
     * @param string|NotSet $resource Lists only the requests for the resource with this key or ID
     * @param string|NotSet $resourceInstance Lists only the requests for this resource instance.
     *     Give its ID, or its key without the resource, such as `doc-1`. An Elements configuration
     *     for the instances of a resource needs it: without it, the API answers with status 400.
     *     For a configuration for tenants, the API ignores it.
     */
    public function __construct(
        public RequestStatus|string|NotSet $status = NotSet::Value,
        public string|NotSet $tenant = NotSet::Value,
        public string|NotSet $role = NotSet::Value,
        public string|NotSet $resource = NotSet::Value,
        public string|NotSet $resourceInstance = NotSet::Value,
    ) {}

    /**
     * @internal
     *
     * @throws \InvalidArgumentException If a text is blank or not valid UTF-8
     */
    public function query(): Query
    {
        return Query::of([
            'status' => Arguments::filterText('status', $this->status),
            'tenant' => Arguments::filterText('tenant', $this->tenant),
            'role' => Arguments::filterText('role', $this->role),
            'resource' => Arguments::filterText('resource', $this->resource),
            'resource_instance_id' => Arguments::filterText(
                'resourceInstance',
                $this->resourceInstance,
            ),
        ]);
    }
}
