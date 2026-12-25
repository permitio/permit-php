<?php

declare(strict_types=1);

namespace Permit;

/** How long the PDP container holds its answer to a write until the change reaches it. */
final readonly class SyncWait
{
    /**
     * @param float $seconds The longest wait. 0 asks for none. By default, the container ends a
     *     call after 60 seconds with status 502, also if Permit made the change.
     * @param SyncPolicy|null $policy What the container does after the wait. Null leaves that to
     *     the container, which ignores it by default.
     * @throws \InvalidArgumentException If the wait is below 0 or no finite number
     */
    public function __construct(public float $seconds, public ?SyncPolicy $policy = null)
    {
        if (!is_finite($seconds) || $seconds < 0.0) {
            throw new \InvalidArgumentException(
                'The seconds of a wait for the sync are below 0, or not a finite number.',
            );
        }
    }
}
