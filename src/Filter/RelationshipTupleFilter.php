<?php

declare(strict_types=1);

namespace Permit\Filter;

use Permit\Internal\Arguments;
use Permit\Internal\Http\Query;
use Permit\NotSet;

/**
 * Which relationship tuples {@see \Permit\Service\RelationshipTuplesService} lists. Without a
 * value, it lists all.
 */
final readonly class RelationshipTupleFilter
{
    /**
     * @param string|NotSet $tenant Lists only the tuples in the tenant with this key or ID
     * @param string|NotSet $subject Lists only the tuples with this subject, a resource instance
     *     such as `folder:f1`, or its ID
     * @param string|NotSet $relation Lists only the tuples with the relation with this key or ID,
     *     such as `parent`
     * @param string|NotSet $objectKey Lists only the tuples with this object, a resource instance
     *     such as `document:doc-1`, or its ID
     * @param string|NotSet $subjectType Lists only the tuples whose subject is an instance of the
     *     resource with this key or ID, such as `folder`
     * @param string|NotSet $objectType Lists only the tuples whose object is an instance of the
     *     resource with this key or ID, such as `document`
     */
    public function __construct(
        public string|NotSet $tenant = NotSet::Value,
        public string|NotSet $subject = NotSet::Value,
        public string|NotSet $relation = NotSet::Value,
        public string|NotSet $objectKey = NotSet::Value,
        public string|NotSet $subjectType = NotSet::Value,
        public string|NotSet $objectType = NotSet::Value,
    ) {}

    /**
     * @internal
     *
     * @throws \InvalidArgumentException If a text is blank or not valid UTF-8
     */
    public function query(): Query
    {
        return Query::of([
            'tenant' => Arguments::filterText('tenant', $this->tenant),
            'subject' => Arguments::filterText('subject', $this->subject),
            'relation' => Arguments::filterText('relation', $this->relation),
            'object' => Arguments::filterText('objectKey', $this->objectKey),
            'subject_type' => Arguments::filterText('subjectType', $this->subjectType),
            'object_type' => Arguments::filterText('objectType', $this->objectType),
        ]);
    }
}
