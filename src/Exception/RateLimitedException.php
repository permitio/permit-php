<?php

declare(strict_types=1);

namespace Permit\Exception;

/** The Permit API or the PDP got too many requests (status 429). */
final class RateLimitedException extends ApiException
{
    /**
     * @internal
     *
     * @param array<array-key, mixed>|null $additionalInfo
     * @param float|null $retryAfter The seconds that the server asks to wait before the next
     *     request, or null if the reply does not say
     */
    public function __construct(
        string $operation,
        int $status,
        ?string $errorCode = null,
        ?string $detail = null,
        ?string $requestId = null,
        #[\SensitiveParameter]
        ?array $additionalInfo = null,
        ?string $hint = null,
        public readonly ?float $retryAfter = null,
    ) {
        parent::__construct(
            $operation,
            $status,
            $errorCode,
            $detail,
            $requestId,
            $additionalInfo,
            $hint,
        );
    }
}
