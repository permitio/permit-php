<?php

declare(strict_types=1);

namespace Permit\Tests\Docs;

use Permit\Tests\Support\StubServer;

/**
 * One request that a documented program has to send, and the reply to it.
 *
 * @phpstan-import-type Step from StubServer
 */
final readonly class Exchange
{
    /**
     * @param string $request The method and the target, such as "GET /v2/facts/p/e/users?page=1"
     * @param Step $reply
     * @param string|null $body The body as it is sent, "" for none, or null to compare nothing
     */
    public function __construct(
        public string $request,
        public array $reply,
        public ?string $body = null,
    ) {}

    /**
     * Replies as the API does. The spec kit has the form of the reply, and a value for each field
     * that has to be there.
     *
     * @param array<array-key, mixed> $values The fields that matter, or a list of them for a list
     * @param int|null $status Null for the usual one of the operation
     */
    public static function of(
        string $request,
        array $values = [],
        ?string $body = null,
        ?int $status = null,
    ): self {
        return new self($request, SampleReply::to($request, $values, $status), $body);
    }
}
