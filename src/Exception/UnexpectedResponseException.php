<?php

declare(strict_types=1);

namespace Permit\Exception;

/**
 * A reply that is no error, but does not have the expected content, such as a decision that is
 * missing or is not true or false.
 */
final class UnexpectedResponseException extends PermitException
{
    /**
     * @internal
     *
     * @param int $status The HTTP status, such as 200
     * @param string|null $requestId What Permit support can find the request by, or null if the
     *     reply does not say
     */
    public function __construct(
        string $operation,
        string $message,
        public readonly int $status,
        public readonly ?string $requestId = null,
    ) {
        parent::__construct($operation, $message, $status);
    }
}
