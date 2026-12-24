<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Facts;
use Permit\SyncPolicy;
use Permit\SyncWait;

/**
 * The resource instances of an environment, which are the objects to protect, such as one document
 * in a tenant. A method that acts on one instance takes it with its resource, such as
 * `document:doc-1`, or takes its ID.
 *
 * Attributes take numbers from -2^63 to 2^64-1. Send a larger number as text. An integer keeps
 * every digit, and a decimal is rounded to 64-bit floating point.
 */
final readonly class ResourceInstancesService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Facts $facts,
    ) {}

    /**
     * Returns a copy of this service for {@see ResourceInstancesService::create()} and
     * {@see ResourceInstancesService::update()}. The PDP container then answers such a call only
     * after the change reaches it. The other methods of the copy throw a \LogicException. This
     * service does not change.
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
