<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Http;

use Permit\Internal\Http\CurlTransport;
use Permit\Internal\Http\Deadline;
use Permit\Internal\Http\Request;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class StubServerTest extends TestCase
{
    #[Test]
    public function playsTheStepsInTheirOrderAndKeepsTheRequests(): void
    {
        $server = new StubServer();
        $server->then(StubServer::reply(201, '{"a":1}', ['X-One' => '1']), StubServer::reply(204));
        $server->then(StubServer::reply(404));
        // libcurl 8.22 and 8.23 could need a second connection.
        $transport = new CurlTransport(curl: 0x081800);
        $statuses = [];
        for ($number = 0; $number < 2; ++$number) {
            $request = new Request('PUT', "{$server->url}/{$number}", ['A' => 'b'], "\xFF{$number}");
            $reply = $transport->send($request, Deadline::after(5.0));
            $statuses[] = [$reply->status, $reply->body, $reply->headers['x-one'] ?? null];
        }

        self::assertSame([[201, '{"a":1}', '1'], [204, '', null]], $statuses);
        self::assertSame(1, $server->unused());
        self::assertSame(1, $server->connections());
        [$first, $second] = $server->requests();
        self::assertSame(['PUT', '/0', "\xFF0", 1], [
            $first['method'],
            $first['target'],
            $first['body'],
            $first['connection'],
        ]);
        self::assertContains(['A', 'b'], $first['headers']);
        self::assertSame('/1', $second['target']);
    }

    #[Test]
    public function saysThatNoStepIsPlanned(): void
    {
        $server = new StubServer();
        $request = new Request('GET', "{$server->url}/");

        $reply = (new CurlTransport())->send($request, Deadline::after(5.0));

        self::assertSame(500, $reply->status);
        self::assertStringContainsString('no step planned', $reply->body);
    }
}
