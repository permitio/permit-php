<?php

declare(strict_types=1);

namespace Permit\Tests\Support;

use Permit\ClientOptions;
use Permit\Permit;
use Permit\RetryPolicy;
use Permit\Scope;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\PostCondition;
use PHPUnit\Framework\TestCase;

/**
 * A test of one service. The client has the scope p/e, sends nothing twice, and uses the stub
 * server as the Permit API and as the PDP.
 *
 * @phpstan-import-type Received from StubServer
 */
abstract class ServiceTestCase extends TestCase
{
    protected StubServer $server;

    protected Permit $permit;

    #[Before]
    final protected function startServer(): void
    {
        $this->server = new StubServer();
        $this->permit = $this->client();
    }

    #[After]
    final protected function stopServer(): void
    {
        $this->server->stop();
    }

    #[PostCondition]
    final protected function assertEveryReplyWasUsed(): void
    {
        self::assertSame(0, $this->server->unused(), 'Some planned replies were not used.');
    }

    /**
     * Returns another client for the same stub server. Without the options, it is like $permit.
     *
     * @param RetryPolicy|null $retry Use a maxWait of 0, so that a test does not wait
     */
    final protected function client(
        bool $factsViaPdp = false,
        ?RetryPolicy $retry = null,
        ?\Closure $logger = null,
    ): Permit {
        return new Permit(Values::SECRET, $this->server->url, $this->server->url, new ClientOptions(
            timeout: 5.0,
            retry: $retry ?? RetryPolicy::none(),
            scope: new Scope('p', 'e'),
            factsViaPdp: $factsViaPdp,
            logger: $logger,
        ));
    }

    /**
     * Checks that the client sent exactly one request, and this one.
     *
     * @param string $target The path and the query, compared as bytes
     * @param string|null $json The body, compared as a value, or null for a request without one
     */
    final protected function assertSent(string $method, string $target, ?string $json = null): void
    {
        self::assertCount(1, $this->server->requests(), 'The number of requests is not 1.');
        $this->assertRequest(0, $method, $target, $json);
    }

    /** Checks one of several requests. The first one has the index 0. */
    final protected function assertRequest(
        int $index,
        string $method,
        string $target,
        ?string $json = null,
    ): void {
        $request = $this->request($index);
        self::assertSame("{$method} {$target}", "{$request['method']} {$request['target']}");
        if ($json === null) {
            self::assertSame('', $request['body'], 'The request has a body.');
        } else {
            self::assertJsonStringEqualsJsonString($json, $request['body']);
        }
    }

    final protected function assertNothingSent(): void
    {
        self::assertSame([], $this->server->requests());
    }

    /** Returns the values of one header of a request. Its name has any case. */
    final protected function header(int $index, string $name): string
    {
        $values = [];
        foreach ($this->request($index)['headers'] as [$header, $value]) {
            if (strcasecmp($header, $name) === 0) {
                $values[] = $value;
            }
        }

        return implode(', ', $values);
    }

    /** @return Received */
    private function request(int $index): array
    {
        return $this->server->requests()[$index]
            ?? self::fail("There is no request with the index {$index}.");
    }
}
