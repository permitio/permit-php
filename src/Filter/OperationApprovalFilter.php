<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\Arguments;
use Permit\Internal\Http\Query;
use Permit\Model\RequestStatus;
use Permit\NotSet;

/**
 * Which operation approvals {@see \Permit\Service\ElementsService::listOperationApprovals()} lists.
 * Without a value, it lists all that the user can review.
 *
 * Early access: the API can change, and this class with it, also in a minor release.
 */
final readonly class OperationApprovalFilter
{
    /**
     * @param RequestStatus|string|NotSet $status Lists only the approvals with this status
     * @param string|NotSet $resource Lists only the approvals for the resource with this key or ID
     * @param string|NotSet $resourceInstance Lists only the approvals for the resource instance
     *     with this key or ID
     */
    public function __construct(
        public RequestStatus|string|NotSet $status = NotSet::Value,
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
            'resource' => Arguments::filterText('resource', $this->resource),
            'resource_instance' => Arguments::filterText(
                'resourceInstance',
                $this->resourceInstance,
            ),
        ]);
    }
}
