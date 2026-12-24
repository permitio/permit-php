<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

/** @internal The end of a call, on a clock that nobody sets back. */
final readonly class Deadline
{
    private function __construct(private int $end) {}

    public static function after(float $seconds): self
    {
        return new self(hrtime(true) + (int) ($seconds * 1e9));
    }

    /** Returns the seconds that are left, and 0 after the end. */
    public function left(): float
    {
        return max(0.0, ($this->end - hrtime(true)) / 1e9);
    }
}
