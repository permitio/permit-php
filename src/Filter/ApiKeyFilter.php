<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\Arguments;
use Permit\Internal\Http\Query;
use Permit\Model\ApiKeyObjectType;
use Permit\NotSet;

/** Which API keys {@see \Permit\Service\ApiKeysService} lists. Without a value, it lists all. */
final readonly class ApiKeyFilter
{
    /**
     * @param ApiKeyObjectType|string|NotSet $objectType Lists only the keys of one level, such as
     *     `env` for keys that act on one environment
     * @param string|NotSet $projectId Lists only the keys that act on the project with this ID, or
     *     on an environment of it. The API does not find a project by its key here.
     */
    public function __construct(
        public ApiKeyObjectType|string|NotSet $objectType = NotSet::Value,
        public string|NotSet $projectId = NotSet::Value,
    ) {}

    /**
     * @internal
     *
     * @throws \InvalidArgumentException If a text is blank or not valid UTF-8
     */
    public function query(): Query
    {
        return Query::of([
            'object_type' => Arguments::filterText('objectType', $this->objectType),
            'proj_id' => Arguments::filterText('projectId', $this->projectId),
        ]);
    }
}
