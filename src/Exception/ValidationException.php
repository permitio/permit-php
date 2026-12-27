<?php

declare(strict_types=1);

namespace Permit\Exception;

/** The Permit API or the PDP did not accept a value in the request (status 422). */
final class ValidationException extends ApiException
{
    /**
     * @internal
     *
     * @param array<array-key, mixed>|null $additionalInfo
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
        /**
         * The fields that were not accepted, or an empty list if the reply does not name them.
         *
         * @var list<FieldError>
         */
        public readonly array $errors = [],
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
