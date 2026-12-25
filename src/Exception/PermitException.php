<?php

declare(strict_types=1);

namespace Permit\Exception;

/**
 * A call that failed. The client never turns a failure into a decision: a check that throws did not
 * allow or deny anything.
 *
 * A message holds no API key, header or raw reply, so it is safe for a log.
 */
abstract class PermitException extends \RuntimeException
{
    /**
     * @internal
     *
     * @param string $operation The name of the operation that failed, such as "check" or
     *     "get_user". Each operation has its own name, which the log events show too.
     */
    public function __construct(
        public readonly string $operation,
        string $message,
        int $status = 0,
    ) {
        parent::__construct("{$operation}: {$message}", $status);
    }
}
