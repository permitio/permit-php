<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\Arguments;
use Permit\Internal\Http\Query;
use Permit\Model\ConditionSetType;
use Permit\NotSet;

/**
 * Which condition sets {@see \Permit\Service\ConditionSetsService} lists. Without a value, it lists
 * all.
 */
final readonly class ConditionSetFilter
{
    /**
     * @param string|NotSet $search Lists only condition sets whose name or key has this text
     * @param ConditionSetType|string|NotSet $type Lists only user sets, or only resource sets
     */
    public function __construct(
        public string|NotSet $search = NotSet::Value,
        public ConditionSetType|string|NotSet $type = NotSet::Value,
    ) {}

    /**
     * @internal
     *
     * @throws \InvalidArgumentException If a text is blank or not valid UTF-8
     */
    public function query(): Query
    {
        return Query::of([
            'search' => Arguments::filterText('search', $this->search),
            'type' => Arguments::filterText('type', $this->type),
        ]);
    }
}
