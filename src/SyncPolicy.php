<?php

declare(strict_types=1);

namespace Permit;

/** What the PDP container does if a change does not reach it within the wait. */
enum SyncPolicy: string
{
    /** Answers with the result of the write, as if there was no wait. */
    case Ignore = 'ignore';

    /**
     * Answers with status 424, which throws an {@see Exception\ApiException}. Permit has made the
     * change.
     */
    case Fail = 'fail';
}
