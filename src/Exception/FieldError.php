<?php

declare(strict_types=1);

namespace Permit\Exception;

/** One field of a request that the server did not accept. */
final readonly class FieldError
{
    /**
     * @internal
     *
     * @param string $location Where the field is, such as "body.email", or an empty text
     * @param string $message Why the server did not accept it
     * @param string|null $type The kind of failure, such as "value_error.missing"
     */
    public function __construct(
        public string $location,
        public string $message,
        public ?string $type,
    ) {}
}
