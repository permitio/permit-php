<?php

declare(strict_types=1);

namespace Permit;

/** What the logger of the client gets. It has no key, no personal data and no body. */
final readonly class LogEvent
{
    /**
     * @param 'debug'|'warning' $level A level of PSR-3
     * @param string $message One line about the request, such as `POST /allowed 200 in 12 ms
     *     (attempt 1)`, or the text of a warning
     * @param array<string, int|float|string|null> $context For one request: method, route, status,
     *     duration_ms and attempt. The route is a path with placeholders, and the status is null
     *     without a reply.
     */
    public function __construct(
        public string $level,
        public string $message,
        public array $context,
    ) {}
}
