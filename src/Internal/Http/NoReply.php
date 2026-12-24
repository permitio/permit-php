<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

/** @internal An attempt that ended without a complete reply. The message is not cleaned yet. */
final class NoReply extends \RuntimeException
{
    /** @param bool $maybeSent Whether the server may have got the request */
    public function __construct(
        string $why,
        public readonly bool $timedOut = false,
        public readonly bool $maybeSent = true,
    ) {
        parent::__construct($why);
    }
}
