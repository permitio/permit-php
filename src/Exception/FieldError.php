<?php

declare(strict_types=1);

namespace Permit\Exception;

/** One field of a request that the server did not accept. */
final readonly class FieldError
{
    /** @internal */
    public function __construct(
        /** Where the field is, such as "body.email", or an empty text. */
        public string $location,
        /** Why the server did not accept the field. */
        public string $message,
        /** The kind of failure, such as "value_error.missing", or null if the reply has none. */
        public ?string $type,
    ) {}
}
