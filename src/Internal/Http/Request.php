<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

/** @internal One HTTP request. */
final readonly class Request
{
    /**
     * @param array<string, string> $headers By name, as they are sent
     * @param bool $newConnection For every request that changes something
     * @param bool $direct Not through a proxy
     */
    public function __construct(
        public string $method,
        public string $url,
        #[\SensitiveParameter]
        public array $headers = [],
        #[\SensitiveParameter]
        public ?string $body = null,
        public bool $newConnection = false,
        public bool $direct = false,
    ) {}
}
