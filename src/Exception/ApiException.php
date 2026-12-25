<?php

declare(strict_types=1);

namespace Permit\Exception;

use Permit\Internal\Dump;

/**
 * An error reply from the Permit API or a PDP. Common statuses have their own class, such as
 * {@see NotFoundException}.
 */
class ApiException extends PermitException
{
    /**
     * @internal
     *
     * @param int $status The HTTP status, such as 404
     * @param string|null $errorCode The code of the API, such as "NOT_FOUND", or null if the reply
     *     has none
     * @param string|null $detail What the server says about the error, or null if it says nothing.
     *     It is safe for a log: credentials are removed, a line break is a space, and a long text
     *     is cut. With status 400 from {@see \Permit\Service\UserInvitesService::approve()} it can
     *     have personal data, so do not log it there. The message does not repeat it.
     * @param string|null $requestId What Permit support can find the request by, or null if the
     *     reply does not say
     * @param array<array-key, mixed>|null $additionalInfo What the API adds to some errors, such as
     *     the reports on a condition set that it refuses. It can repeat what the request had, so
     *     the message shows only the text and the place of each report. The form depends on the
     *     error, and can change. Null if there is nothing, or if it is very large.
     * @param string|null $hint What to check
     * @param bool $isPrivate Whether $detail and $additionalInfo can have personal data. The
     *     message and a dump then don't show them.
     */
    public function __construct(
        string $operation,
        public readonly int $status,
        public readonly ?string $errorCode = null,
        public readonly ?string $detail = null,
        public readonly ?string $requestId = null,
        #[\SensitiveParameter]
        public readonly ?array $additionalInfo = null,
        ?string $hint = null,
        private readonly bool $isPrivate = false,
    ) {
        parent::__construct(
            $operation,
            "status {$status}"
                . ($errorCode === null ? '' : " {$errorCode}")
                . ($detail === null || $isPrivate ? '' : ": {$detail}")
                . ($requestId === null ? '' : " (request {$requestId})")
                . ($hint === null ? '' : ". {$hint}"),
            $status,
        );
    }

    /**
     * Returns what var_dump() and print_r() show: "[REDACTED]" in place of what the server says, if
     * the message does not repeat it.
     *
     * @return array<array-key, mixed>
     */
    public function __debugInfo(): array
    {
        $fields = (array) $this;

        return $this->isPrivate
            ? Dump::of(Dump::of($fields, 'detail'), 'additionalInfo')
            : $fields;
    }
}
