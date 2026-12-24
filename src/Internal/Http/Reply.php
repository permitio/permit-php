<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

/** @internal A reply. */
final readonly class Reply
{
    /**
     * @param array<string, string> $headers By name in lower case; of two equal names the first
     * @param bool $cut Whether the body was longer than the limit. It is empty then.
     * @param bool $afterUnclear Whether the server may have acted on an earlier attempt of the call
     */
    public function __construct(
        public int $status,
        #[\SensitiveParameter]
        public array $headers,
        #[\SensitiveParameter]
        public string $body,
        public bool $cut = false,
        public bool $afterUnclear = false,
    ) {}
}
