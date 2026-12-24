<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Facts;
use Permit\SyncPolicy;
use Permit\SyncWait;

/**
 * The relationship tuples of an environment. A tuple connects two resource instances with a
 * relation: the subject `folder:f1` is the `parent` of the object `document:doc-1`. For the
 * relations themselves, see {@see ResourceRelationsService::create()}.
 */
final readonly class RelationshipTuplesService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Facts $facts,
    ) {}

    /**
     * Returns a copy of this service for {@see RelationshipTuplesService::create()}. The PDP
     * container then answers such a call only after the change reaches it. The other methods of the
     * copy throw a \LogicException. This service does not change.
     *
     * @param float $seconds The longest wait, which is added to the time limit of the call. 0 asks
     *     for none.
     * @param SyncPolicy|null $policy What the container does after the wait. Null takes the policy
     *     of the client, or else leaves it to the container.
     * @throws \InvalidArgumentException If the wait is below 0 or no finite number
     * @throws \LogicException If the client was built without factsViaPdp
     */
    public function waitForSync(float $seconds, ?SyncPolicy $policy = null): self
    {
        return new self($this->facts->waitForSync(new SyncWait($seconds, $policy)));
    }
}
