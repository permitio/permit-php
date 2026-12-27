<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

/** @internal When a request can be sent again without doing the operation twice. */
enum Resend
{
    /**
     * After status 429, 500, 502, 503 or 504, or without a complete reply. After an unclear failure
     * also after 409, because the server can still be at work on the earlier request. Never after a
     * proxy refused the password: each attempt would be one more failed login.
     */
    case IfFailed;

    /** After status 429 only: the server did nothing. This is the rule for a create. */
    case IfRefused;

    /** As IfFailed, and after 409, for an operation that another request can disturb. */
    case IfFailedOrConflict;

    /** A second request would do something new, such as rotating a key again. */
    case Never;

    /** @param bool $unclear Whether the server may have acted on an earlier attempt of the call */
    public function allows(Reply|NoReply $result, bool $unclear): bool
    {
        $ifFailed = $this === self::IfFailed || $this === self::IfFailedOrConflict;
        if ($result instanceof NoReply) {
            return $ifFailed && !$result->timedOut && !$result->loginRefused;
        }

        return match ($result->status) {
            409 => $this === self::IfFailedOrConflict || ($ifFailed && $unclear),
            429 => $this !== self::Never,
            500, 502, 503, 504 => $ifFailed,
            default => false,
        };
    }
}
