<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Internal\Facts;
use Permit\SyncPolicy;
use Permit\SyncWait;

/**
 * The tenants of an environment, and the users that belong to them. A method takes a tenant or a
 * user by key or ID.
 */
final readonly class TenantsService
{
    /** @internal */
    public function __construct(
        // @phpstan-ignore property.onlyWritten (The methods that read it come next.)
        private Facts $facts,
    ) {}

    /**
     * Returns a copy of this service for {@see TenantsService::create()}. The PDP container then
     * answers such a call only after the change reaches it. The other methods of the copy throw a
     * \LogicException. This service does not change.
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
