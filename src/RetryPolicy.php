<?php

declare(strict_types=1);

namespace Permit;

/**
 * How often the client sends a request again after a failure that can pass. A request that could
 * then do its work twice is not sent again.
 */
final readonly class RetryPolicy
{
    /**
     * @param int $retries Requests after the first one, from 0 to 10
     * @param float $maxWait The longest wait before a request in seconds. A server can ask for up
     *     to 60 seconds.
     * @throws \InvalidArgumentException If a value is outside of its limits
     */
    public function __construct(public int $retries = 3, public float $maxWait = 5.0)
    {
        if ($retries < 0 || $retries > 10) {
            throw new \InvalidArgumentException('retries is not between 0 and 10.');
        }
        if (!is_finite($maxWait) || $maxWait < 0.0) {
            throw new \InvalidArgumentException('maxWait is below 0, or not a finite number.');
        }
    }

    /** Sends each request once. */
    public static function none(): self
    {
        return new self(0);
    }
}
