<?php

declare(strict_types=1);

namespace Permit\Exception;

/**
 * A call that failed. The client never turns a failure into a decision: a check that throws did not
 * allow or deny anything.
 *
 * A message holds no API key, header or raw reply, so it is safe for a log.
 *
 * ```php
 * use Permit\Exception\PermitException;
 *
 * try {
 *     $allowed = $permit->check('alice', 'read', 'document:report-7');
 * } catch (PermitException $e) {
 *     error_log("Access denied, because the check failed: {$e->getMessage()}");
 *     $allowed = false;
 * }
 * ```
 */
abstract class PermitException extends \RuntimeException
{
    /** @internal */
    public function __construct(
        /**
         * The name of the operation that failed, such as "check" or "get_user". Each operation has
         * its own name.
         */
        public readonly string $operation,
        string $message,
        int $status = 0,
    ) {
        parent::__construct("{$operation}: {$message}", $status);
    }
}
