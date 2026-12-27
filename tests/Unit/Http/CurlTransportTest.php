<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Http;

use Permit\Internal\Http\CurlTransport;
use Permit\Internal\Http\Deadline;
use Permit\Internal\Http\NoReply;
use Permit\Internal\Http\Reply;
use Permit\Internal\Http\Request;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type Step from StubServer
 * @phpstan-import-type Received from StubServer
 */
final class CurlTransportTest extends TestCase
{
    /** The first version of libcurl after 8.22 and 8.23, which can need a new connection. */
    private const int CURL_8_24 = 0x081800;

    private StubServer $server;
    private CurlTransport $transport;

    protected function setUp(): void
    {
        $this->server = new StubServer();
        $this->transport = new CurlTransport();
    }

    protected function tearDown(): void
    {
        putenv('http_proxy');
        putenv('https_proxy');
        putenv('all_proxy');
    }

    // What is sent

    #[Test]
    public function returnsTheReply(): void
    {
        $this->server->then(StubServer::reply(200, '{"ok":true}', ['X-One' => 'a', 'x-one' => 'b']));

        $reply = $this->send('GET', '/ok');

        self::assertInstanceOf(Reply::class, $reply);
        self::assertSame(200, $reply->status);
        self::assertSame('{"ok":true}', $reply->body);
        self::assertSame('a', $reply->headers['x-one'] ?? null);
        self::assertFalse($reply->cut);
        self::assertFalse($reply->afterUnclear);
    }

    #[Test]
    public function keepsTheCaseOfTheHeaderNames(): void
    {
        $this->server->then(StubServer::reply(200));

        $this->attempt(new Request('GET', $this->server->url, [
            'Authorization' => 'Bearer x',
            'X-Permit-SDK-Version' => 'php:1.0.0',
        ]));

        self::assertContains(['Authorization', 'Bearer x'], $this->request(0)['headers']);
        self::assertContains(['X-Permit-SDK-Version', 'php:1.0.0'], $this->request(0)['headers']);
    }

    /** @return iterable<string, array{string, ?string, array<string, string>}> */
    public static function contentHeaders(): iterable
    {
        yield 'a read' => ['GET', null, []];
        yield 'a delete' => ['DELETE', null, []];
        yield 'a delete with a body' => ['DELETE', '{"a":1}', ['Content-Length' => '7']];
        yield 'a write with a body' => ['PATCH', '{"a":1}', ['Content-Length' => '7']];
        yield 'a long body' => ['POST', str_repeat('a', 2_000_000), ['Content-Length' => '2000000']];
        yield 'an empty body' => ['POST', '', ['Content-Length' => '0']];
        yield 'a POST without a body' => ['POST', null, ['Content-Length' => '0']];
        yield 'a PUT without a body' => ['PUT', null, ['Content-Length' => '0']];
        yield 'a PATCH without a body' => ['PATCH', null, ['Content-Length' => '0']];
    }

    /** @param array<string, string> $expected */
    #[Test]
    #[DataProvider('contentHeaders')]
    public function sendsTheLengthOfTheBody(string $method, ?string $body, array $expected): void
    {
        $this->server->then(StubServer::reply(200));

        $headers = ['Content-Type' => 'application/json'];
        $this->attempt(new Request($method, $this->server->url, $headers, $body));

        $request = $this->request(0);
        self::assertSame($method, $request['method']);
        self::assertSame((string) $body, $request['body']);
        self::assertSame(['Content-Type' => 'application/json'] + $expected, array_filter(
            array_column($request['headers'], 1, 0),
            static fn(string $name): bool => preg_match(
                '/\A(content-.*|expect|transfer-encoding|accept-encoding)\z/i',
                $name,
            ) === 1,
            ARRAY_FILTER_USE_KEY,
        ));
    }

    #[Test]
    public function leavesThePathAsItIs(): void
    {
        $this->server->then(StubServer::reply(200));

        $this->send('GET', '/a/%2E%2E/b%7Cc/./d?x=%2F&y=');

        self::assertSame('/a/%2E%2E/b%7Cc/./d?x=%2F&y=', $this->request(0)['target']);
    }

    #[Test]
    #[DataProvider('brokenHeaders')]
    public function refusesAHeaderWithALineBreak(string $value): void
    {
        try {
            $this->attempt(new Request('GET', $this->server->url, ['X-Tenant-ID' => $value]));
            self::fail('The header was sent.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame('The header X-Tenant-ID holds a line break.', $e->getMessage());
        }
        self::assertSame(0, $this->server->connections());
    }

    /** @return iterable<string, array{string}> */
    public static function brokenHeaders(): iterable
    {
        yield 'a line feed' => ["a\nX-Other: b"];
        yield 'a carriage return' => ["a\rb"];
        yield 'a null character' => ["a\0b"];
    }

    #[Test]
    public function doesNotFollowARedirect(): void
    {
        $elsewhere = new StubServer();
        $this->server->then(StubServer::reply(307, '', ['Location' => "{$elsewhere->url}/"]));

        $reply = $this->send('GET', '/');

        self::assertInstanceOf(Reply::class, $reply);
        self::assertSame(307, $reply->status);
        self::assertCount(1, $this->server->requests());
        self::assertSame(0, $elsewhere->connections());
    }

    #[Test]
    public function readsTheReplyAfterAnInterimOne(): void
    {
        $this->server->then([
            ...StubServer::raw("HTTP/1.1 103 Early Hints\r\nX-One: early\r\n\r\n"),
            ...StubServer::reply(200, '{}', ['X-Two' => 'late']),
        ]);

        $reply = $this->send('GET', '/');

        self::assertInstanceOf(Reply::class, $reply);
        self::assertSame(200, $reply->status);
        self::assertSame('late', $reply->headers['x-two'] ?? null);
        self::assertArrayNotHasKey('x-one', $reply->headers);
    }

    // Time

    /** @return iterable<string, array{Step}> */
    public static function slowReplies(): iterable
    {
        yield 'no headers' => [StubServer::stall()];
        yield 'a part of the body' => [StubServer::stallBody()];
        yield 'a body that never ends' => [StubServer::drip(0.05)];
    }

    /** @param Step $step */
    #[Test]
    #[DataProvider('slowReplies')]
    public function endsAtTheDeadline(array $step): void
    {
        $this->server->then($step);
        $start = hrtime(true);

        $result = $this->send('GET', '/', seconds: 0.4);

        $took = (hrtime(true) - $start) / 1e9;
        self::assertInstanceOf(NoReply::class, $result);
        self::assertTrue($result->timedOut);
        self::assertTrue($result->maybeSent);
        self::assertGreaterThan(0.35, $took);
        self::assertLessThan(1.5, $took);
    }

    #[Test]
    public function sendsNothingWithoutTime(): void
    {
        $result = $this->send('GET', '/', seconds: 0.0);

        self::assertInstanceOf(NoReply::class, $result);
        self::assertTrue($result->timedOut);
        self::assertFalse($result->maybeSent);
        self::assertSame(0, $this->server->connections());
    }

    #[Test]
    public function takesALimitOfAYear(): void
    {
        $this->server->then(StubServer::reply(200));

        $reply = $this->send('GET', '/', seconds: 366 * 86400.0);

        self::assertInstanceOf(Reply::class, $reply);
    }

    // Connections

    #[Test]
    public function reusesAConnectionForAReadAndNeverForAWrite(): void
    {
        // This test is about an open connection, so it needs one with every version of libcurl.
        $this->transport = new CurlTransport(curl: self::CURL_8_24);
        $this->server->then(...array_fill(0, 5, StubServer::reply(200)));

        $this->send('GET', '/');
        $this->send('POST', '/allowed', '{}', new: false);
        $this->send('POST', '/', '{}');
        $this->send('DELETE', '/');
        $this->send('GET', '/');

        [$get, $decision, $post, $delete, $last] = array_column(
            $this->server->requests(),
            'connection',
        );
        self::assertSame($get, $decision);
        self::assertCount(3, array_unique([$get, $post, $delete]));
        self::assertSame(3, $this->server->connections());
        self::assertContains($last, [$get, $post, $delete]);
        $this->assertOpenConnections(1);
    }

    /** @return iterable<string, array{int, int}> A libcurl, and the connections for two requests */
    public static function versionsOfLibcurl(): iterable
    {
        yield '8.21' => [0x081500, 1];
        yield '8.22' => [0x081600, 2];
        yield '8.23' => [0x081700, 2];
        yield '8.24' => [self::CURL_8_24, 1];
    }

    #[Test]
    #[DataProvider('versionsOfLibcurl')]
    public function opensANewConnectionIfLibcurlDoesNotLookAtTheOpenOne(
        int $version,
        int $connections,
    ): void {
        $this->server->then(StubServer::reply(200), StubServer::reply(200));
        $this->transport = new CurlTransport(curl: $version);

        $this->send('GET', '/');
        $this->send('POST', '/allowed', '{}', new: false);

        self::assertCount(2, $this->server->requests());
        self::assertSame($connections, $this->server->connections());
        $this->assertOpenConnections(1);
    }

    #[Test]
    public function reusesAConnectionThatEveryLibcurlLooksAt(): void
    {
        $this->server->then(StubServer::reply(200), StubServer::reply(200));
        $this->transport = new CurlTransport(curl: 0x081700);

        $this->send('GET', '/');
        // libcurl 8.23 looks at a connection that nobody used for a second.
        usleep(1_200_000);
        $this->send('GET', '/');

        self::assertCount(2, $this->server->requests());
        self::assertSame(1, $this->server->connections());
    }

    #[Test]
    public function saysThatTheConnectionWasLost(): void
    {
        $this->server->then(StubServer::drop(), StubServer::cut());

        foreach (['dropped', 'cut'] as $case) {
            $result = $this->send('POST', '/', '{}');

            self::assertInstanceOf(NoReply::class, $result, $case);
            self::assertFalse($result->timedOut, $case);
            self::assertTrue($result->maybeSent, $case);
            self::assertNotSame('', $result->getMessage(), $case);
        }
        self::assertCount(2, $this->server->requests());
    }

    /** @return iterable<string, array{string, ?string, bool}> */
    public static function requestsOnADeadConnection(): iterable
    {
        yield 'a read' => ['GET', null, false];
        yield 'a decision' => ['POST', '{}', false];
        yield 'a create' => ['POST', '{}', true];
        yield 'a delete' => ['DELETE', null, true];
    }

    #[Test]
    #[DataProvider('requestsOnADeadConnection')]
    public function sendsOneRequestWhenAConnectionDies(string $method, ?string $body, bool $new): void
    {
        // This test is about an open connection, so it needs one with every version of libcurl.
        $this->transport = new CurlTransport(curl: self::CURL_8_24);
        // The server takes the second request on the same connection, and closes it.
        $this->server->then(StubServer::reply(200), StubServer::drop());
        $this->send('GET', '/first');

        $result = $this->send($method, '/second', $body, $new);

        // Before PHP 8.4 nothing can stop libcurl from sending a read again.
        $again = !$new && !\defined('CURLOPT_PREREQFUNCTION');
        self::assertCount($again ? 3 : 2, $this->server->requests());
        if (!$again) {
            self::assertInstanceOf(NoReply::class, $result);
            self::assertFalse($result->timedOut);
            self::assertTrue($result->maybeSent);
            self::assertSame(!$new, $result->getMessage() === 'the open connection was lost');
        }
        $this->server->then(StubServer::reply(200));
        self::assertInstanceOf(Reply::class, $this->send('GET', '/third'));
    }

    #[Test]
    public function replacesAConnectionThatTheServerClosed(): void
    {
        $this->server->then(StubServer::closing(StubServer::reply(200)), StubServer::reply(200));
        $this->send('GET', '/');
        $this->assertOpenConnections(0);

        self::assertInstanceOf(Reply::class, $this->send('GET', '/'));
        self::assertCount(2, $this->server->requests());
        self::assertSame(2, $this->server->connections());
    }

    #[Test]
    public function knowsThatNothingWasSentWithoutAConnection(): void
    {
        $this->server->stop();

        $result = $this->send('POST', '/', '{}');

        self::assertInstanceOf(NoReply::class, $result);
        self::assertFalse($result->timedOut);
        self::assertFalse($result->maybeSent);
        self::assertStringContainsString('connect', $result->getMessage());
    }

    #[Test]
    public function keepsTheConnectionsOfTwoTransportsApart(): void
    {
        $this->server->then(StubServer::reply(200), StubServer::reply(200));
        $request = new Request('GET', "{$this->server->url}/");

        $this->transport->send($request, Deadline::after(5.0));
        (new CurlTransport())->send($request, Deadline::after(5.0));

        self::assertSame(2, $this->server->connections());
    }

    #[Test]
    public function sendsARequestInASignalHandlerDuringAnotherOne(): void
    {
        $this->server->then(StubServer::drip(0.02), StubServer::reply(200, '"inner"'));
        $inner = null;

        $outer = $this->interrupt(function () use (&$inner): void {
            $inner = $this->send('GET', '/inner');
            $this->server->stop();
        });

        self::assertInstanceOf(Reply::class, $inner);
        self::assertSame('"inner"', $inner->body);
        self::assertInstanceOf(NoReply::class, $outer);
        self::assertFalse($outer->timedOut);
    }

    #[Test]
    public function opensANewConnectionInAForkedProcess(): void
    {
        // This test is about an open connection, so it needs one with every version of libcurl.
        $this->transport = new CurlTransport(curl: self::CURL_8_24);
        $this->server->then(...array_fill(0, 3, StubServer::reply(200)));
        $this->send('GET', '/parent');

        $child = pcntl_fork();
        if ($child === 0) {
            $this->send('GET', '/child');
            // Ends the child without the rest of the test run.
            pcntl_exec('/bin/sh', ['-c', ':']);
        }
        pcntl_waitpid($child, $status);
        $this->send('GET', '/parent');

        $connections = array_column($this->server->requests(), 'connection', 'target');
        self::assertSame(['/parent' => 1, '/child' => 2], $connections);
        self::assertSame(2, $this->server->connections());
    }

    #[Test]
    public function refusesACallAfterClose(): void
    {
        $this->transport->close();
        $this->transport->close();

        $end = $this->send('GET', '/');

        self::assertInstanceOf(NoReply::class, $end);
        self::assertTrue($end->closed);
        self::assertFalse($end->maybeSent);
    }

    #[Test]
    public function endsTheConnectionOfACallThatIsRunningAtClose(): void
    {
        $this->server->then(StubServer::delayed(0.3, StubServer::reply(200)));

        $reply = $this->interrupt($this->transport->close(...));

        self::assertInstanceOf(Reply::class, $reply);
        $this->assertOpenConnections(0);
    }

    // Size

    /** @return iterable<string, array{int, int}> The status, and the most bytes of the body */
    public static function limits(): iterable
    {
        yield 'a result' => [200, 64 * 1024 * 1024];
        yield 'a redirect' => [300, 1024 * 1024];
        yield 'a refusal' => [422, 1024 * 1024];
        yield 'a failure' => [503, 1024 * 1024];
    }

    #[Test]
    #[DataProvider('limits')]
    public function readsAReplyUpToTheLimit(int $status, int $limit): void
    {
        $this->server->then(StubServer::large($limit, $status));

        $reply = $this->send('GET', '/', seconds: 30.0);

        self::assertInstanceOf(Reply::class, $reply);
        self::assertSame($status, $reply->status);
        self::assertSame($limit, \strlen($reply->body));
        self::assertFalse($reply->cut);
    }

    #[Test]
    #[DataProvider('limits')]
    public function keepsTheStatusOfALongerReply(int $status, int $limit): void
    {
        $this->server->then(StubServer::large($limit + 1, $status), StubServer::reply(200, '{}'));

        $reply = $this->send('GET', '/', seconds: 30.0);

        self::assertInstanceOf(Reply::class, $reply);
        self::assertSame($status, $reply->status);
        self::assertTrue($reply->cut);
        self::assertSame('', $reply->body);
        self::assertInstanceOf(Reply::class, $this->send('GET', '/'));
    }

    // Proxies

    #[Test]
    public function reachesADirectHostWithoutTheProxyOfTheEnvironment(): void
    {
        $proxy = $this->proxy();
        $this->server->then(StubServer::reply(200, '"direct"'));
        // libcurl has no rule of its own for this form of 127.0.0.1.
        $url = str_replace('127.0.0.1', '127.1', $this->server->url);

        $reply = $this->transport->send(
            new Request('GET', "{$url}/", direct: true),
            Deadline::after(5.0),
        );

        self::assertSame('"direct"', $reply->body);
        self::assertSame(0, $proxy->connections());
    }

    #[Test]
    public function hidesTheKeyFromAProxyThatRefuses(): void
    {
        $proxy = $this->proxy();
        $refusal = StubServer::reply(407, '', ['Proxy-Authenticate' => 'Basic']);
        $proxy->then(StubServer::closing($refusal));

        $result = $this->attempt(new Request(
            'DELETE',
            'https://api.example.invalid/x',
            ['Authorization' => 'Bearer ' . Values::SECRET],
            newConnection: true,
        ));

        self::assertInstanceOf(NoReply::class, $result);
        self::assertSame('the proxy answered 407 to CONNECT', $result->getMessage());
        self::assertFalse($result->maybeSent);
        self::assertFalse($result->timedOut);
        $requests = $proxy->requests();
        self::assertSame(['api.example.invalid:443'], array_column($requests, 'target'));
        self::assertStringNotContainsString(Values::SECRET, print_r($requests, true));
    }

    /** @return iterable<string, array{string, Step|null, bool}> */
    public static function failingTunnels(): iterable
    {
        yield 'the proxy closes the connection' => ['http', StubServer::drop(), false];
        yield 'the proxy does not answer' => ['http', StubServer::stall(), true];
        yield 'the server has no TLS'
            => ['http', StubServer::closing(StubServer::raw("HTTP/1.1 200 OK\r\n\r\n")), false];
        // The stub server closes a connection that does not start with HTTP.
        yield 'the SOCKS proxy closes the connection' => ['socks5h', null, false];
    }

    /** @param Step|null $step */
    #[Test]
    #[DataProvider('failingTunnels')]
    public function knowsThatNothingWasSentWithoutATunnel(
        string $scheme,
        ?array $step,
        bool $timedOut,
    ): void {
        $proxy = new StubServer();
        $proxy->then(...$step === null ? [] : [$step]);
        putenv('https_proxy=' . str_replace('http:', "{$scheme}:", $proxy->url));
        $request = new Request('DELETE', 'https://api.example.invalid/x', newConnection: true);

        $result = $this->attempt($request, seconds: 0.5);

        self::assertInstanceOf(NoReply::class, $result);
        self::assertSame($timedOut, $result->timedOut);
        self::assertFalse($result->maybeSent);
        self::assertSame(1, $proxy->connections());
        self::assertSame(0, $proxy->unused());
    }

    /** @return iterable<string, array{string}> Settings that libcurl quotes in its error */
    public static function unusableProxies(): iterable
    {
        yield 'a # in the password' => ['http://CANARY-user:CANARY#1@127.0.0.1:1'];
        yield 'a slash in the password' => ['http://CANARY-user:CANARY/1@127.0.0.1:1'];
        yield 'an @ in the password' => ['http://CANARY-user:CANARY@1@127.0.0.1:1'];
        yield 'a port that does not exist' => ['http://CANARY-user:CANARY@127.0.0.1:99999'];
        yield 'a space in the host' => ['http://CANARY-user:CANARY@127 .0.0.1:1'];
        yield 'an unknown scheme' => ['ftp://CANARY-user:CANARY@127.0.0.1:1'];
        yield 'a long password' => ['http://CANARY-user:' . str_repeat('CANARY', 99) . '#@a:1'];
    }

    #[Test]
    #[DataProvider('unusableProxies')]
    public function doesNotQuoteAProxyThatItCannotUse(string $proxy): void
    {
        putenv("https_proxy={$proxy}");

        $result = $this->attempt(new Request('GET', 'https://api.example.invalid/x'));

        self::assertInstanceOf(NoReply::class, $result);
        self::assertSame(
            'libcurl cannot use the proxy that https_proxy or all_proxy names',
            $result->getMessage(),
        );
        self::assertFalse($result->maybeSent);
        self::assertFalse($result->timedOut);
    }

    #[Test]
    public function doesNotNameTheHostOfAProxyThatIsNotFound(): void
    {
        // The host is what stands between the "@" and the slash. No server knows one of this length.
        $password = 'CANARY@' . str_repeat('CANARY', 15) . '/1';
        putenv("https_proxy=http://CANARY-user:{$password}@127.0.0.1:1");

        $result = $this->attempt(new Request('GET', 'https://api.example.invalid/x'));

        self::assertInstanceOf(NoReply::class, $result);
        self::assertSame(
            'libcurl cannot find the host of the proxy that https_proxy or all_proxy names',
            $result->getMessage(),
        );
        self::assertFalse($result->maybeSent);
        self::assertFalse($result->timedOut);
    }

    #[Test]
    public function sendsNothingToAServerWithoutTls(): void
    {
        $url = str_replace('http:', 'https:', $this->server->url);

        $result = $this->attempt(new Request('POST', "{$url}/", body: '{}', newConnection: true));

        self::assertInstanceOf(NoReply::class, $result);
        self::assertFalse($result->maybeSent);
        self::assertSame([], $this->server->requests());
    }

    // Secrets

    #[Test]
    public function showsNoSecretInATrace(): void
    {
        $this->server->then(StubServer::drop());
        $url = $this->server->url;

        $shown = Values::trace(static fn(): Reply => (new CurlTransport())->send(
            new Request('POST', $url, ['Authorization' => Values::SECRET], Values::SECRET),
            Deadline::after(5.0),
        ));

        self::assertStringContainsString('CurlTransport', $shown);
        self::assertStringNotContainsString(Values::SECRET, $shown);
    }

    /** Sends a request to the server, and runs the handler of a signal before the reply ends. */
    private function interrupt(\Closure $handler): Reply|NoReply
    {
        pcntl_async_signals(true);
        pcntl_signal(SIGUSR1, static fn() => $handler());
        $pipes = [];
        $sender = proc_open(['/bin/sh', '-c', 'sleep 0.1; kill -USR1 ' . getmypid()], [], $pipes);
        self::assertIsResource($sender);
        try {
            return $this->send('GET', '/outer', seconds: 10.0);
        } finally {
            // Without its handler, a signal that comes late would end the whole test run.
            proc_close($sender);
            pcntl_signal(SIGUSR1, SIG_DFL);
            pcntl_async_signals(false);
        }
    }

    private function assertOpenConnections(int $expected): void
    {
        self::assertSame($expected, $this->server->openSoon($expected));
    }

    private function send(
        string $method,
        string $target,
        ?string $body = null,
        ?bool $new = null,
        float $seconds = 5.0,
    ): Reply|NoReply {
        $new ??= $method !== 'GET';
        $url = $this->server->url . $target;
        $request = new Request($method, $url, body: $body, newConnection: $new, direct: true);

        return $this->attempt($request, $seconds);
    }

    private function attempt(Request $request, float $seconds = 5.0): Reply|NoReply
    {
        try {
            return $this->transport->send($request, Deadline::after($seconds));
        } catch (NoReply $e) {
            return $e;
        }
    }

    /** @return Received */
    private function request(int $index): array
    {
        return $this->server->requests()[$index] ?? self::fail("There is no request {$index}.");
    }

    /** Starts a server, and names it as the proxy in the environment. */
    private function proxy(): StubServer
    {
        $proxy = new StubServer();
        foreach (['http_proxy', 'https_proxy', 'all_proxy'] as $name) {
            putenv("{$name}={$proxy->url}");
        }

        return $proxy;
    }
}
