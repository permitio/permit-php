<?php

declare(strict_types=1);

namespace Permit\Exception;

/**
 * A reply that is no error, but does not have the expected content, such as a decision that is
 * missing or is not true or false.
 */
final class UnexpectedResponseException extends PermitException
{
    /** @internal */
    public function __construct(
        string $operation,
        string $message,
        /** The HTTP status, such as 200. */
        public readonly int $status,
        /** What Permit support can find the request by, or null if the reply does not say. */
        public readonly ?string $requestId = null,
    ) {
        parent::__construct($operation, $message, $status);
    }
}
