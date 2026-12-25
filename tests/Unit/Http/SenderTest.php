<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Http;

use Permit\Internal\Http\Call;
use Permit\Internal\Http\CurlTransport;
use Permit\Internal\Http\Deadline;
use Permit\Internal\Http\Endpoint;
use Permit\Internal\Http\NoReply;
use Permit\Internal\Http\Query;
use Permit\Internal\Http\Reply;
use Permit\Internal\Http\Request;
use Permit\Internal\Http\Resend;
use Permit\Internal\Http\Route;
use Permit\Internal\Http\Sender;
use Permit\Internal\Log;
use Permit\LogEvent;
use Permit\RetryPolicy;
use Permit\Scope;
use Permit\Secret;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** @phpstan-import-type Step from StubServer */
final class SenderTest extends TestCase
{
    private StubServer $server;

    /** @var list<float> The waits that were asked for. None of them takes time. */
    private array $waits = [];

    /** @var list<LogEvent> */
    private array $events = [];

    protected function setUp(): void
    {
        $this->server = new StubServer();
    }

    protected function tearDown(): void
    {
        putenv('https_proxy');
    }

    /**
     * For each first reply and each rule: whether there is a second request, and the status of the
     * result, or null without a reply.
     *
     * @return iterable<string, array{Resend, Step, bool, int|null}>
     */
    public static function results(): iterable
    {
        $failed = [Resend::IfFailed, Resend::IfFailedOrConflict];
        $rules = [
            ['a lost connection', StubServer::drop(), null, $failed],
            ['a cut body', StubServer::cut(), null, $failed],
        ];
        foreach ([429, 500, 502, 503, 504, 409, 200, 302, 400, 404, 408, 501, 505] as $status) {
            $rules[] = ["status {$status}", StubServer::reply($status), $status, match ($status) {
                429 => [...$failed, Resend::IfRefused],
                500, 502, 503, 504 => $failed,
                409 => [Resend::IfFailedOrConflict],
                default => [],
            }];
        }
        foreach ($rules as [$name, $step, $status, $again]) {
            foreach (Resend::cases() as $resend) {
                $repeats = \in_array($resend, $again, true);
                yield "{$name} with {$resend->name}"
                    => [$resend, $step, $repeats, $repeats ? 201 : $status];
            }
        }
    }

    /** @param Step $first */
    #[Test]
    #[DataProvider('results')]
    public function sendsAgainOnlyWhatTheRuleAllows(
        Resend $resend,
        array $first,
        bool $repeats,
        ?int $status,
    ): void {
        $this->server->then($first, StubServer::reply(201));

        $result = $this->send($resend);

        self::assertSame($status, $result instanceof Reply ? $result->status : null);
        self::assertCount($repeats ? 2 : 1, $this->server->requests());
        self::assertCount($repeats ? 1 : 0, $this->waits);
    }

    /** @return iterable<string, array{Resend, Step, int}> */
    public static function conflicts(): iterable
    {
        $steps = [
            'a 503' => [StubServer::reply(503), true],
            'a lost connection' => [StubServer::drop(), true],
            'a 429' => [StubServer::reply(429), false],
        ];
        foreach ($steps as $name => [$step, $unclear]) {
            yield "after {$name}" => [Resend::IfFailed, $step, $unclear ? 201 : 409];
            yield "after {$name}, always" => [Resend::IfFailedOrConflict, $step, 201];
        }
        yield 'after a 429 of a create' => [Resend::IfRefused, StubServer::reply(429), 409];
    }

    /** @param Step $first */
    #[Test]
    #[DataProvider('conflicts')]
    public function sendsAgainAfterAConflictThatTheCallCanHaveMade(
        Resend $resend,
        array $first,
        int $status,
    ): void {
        $this->server->then($first, StubServer::reply(409), StubServer::reply(201));

        $reply = $this->send($resend);

        self::assertInstanceOf(Reply::class, $reply);
        self::assertSame($status, $reply->status);
    }

    /** @return iterable<string, array{list<Step>, bool}> */
    public static function earlierAttempts(): iterable
    {
        yield 'none' => [[], false];
        yield 'a 429' => [[StubServer::reply(429), StubServer::reply(429)], false];
        yield 'a 500' => [[StubServer::reply(500)], true];
        yield 'a lost connection' => [[StubServer::drop()], true];
        yield 'a cut body' => [[StubServer::cut()], true];
        yield 'a 503 before a 429' => [[StubServer::reply(503), StubServer::reply(429)], true];
    }

    /** @param list<Step> $earlier */
    #[Test]
    #[DataProvider('earlierAttempts')]
    public function saysWhetherAnEarlierAttemptWasUnclear(array $earlier, bool $unclear): void
    {
        $this->server->then(...$earlier, ...[StubServer::reply(404, '{}', ['X-One' => 'a'])]);

        $reply = $this->send(Resend::IfFailed);

        self::assertInstanceOf(Reply::class, $reply);
        self::assertSame(404, $reply->status);
        self::assertSame('{}', $reply->body);
        self::assertSame('a', $reply->headers['x-one'] ?? null);
        self::assertSame($unclear, $reply->afterUnclear);
    }

    #[Test]
    public function isNotUnclearWhenNothingWasSent(): void
    {
        $server = $this->server;
        $url = $server->url;
        $server->stop();
        $route = Route::delete('delete_x', '/x');

        $sender = new Sender(
            new CurlTransport(),
            new RetryPolicy(2),
            new Log(null),
            function (float $seconds): void {
                $this->waits[] = $seconds;
            },
        );
        try {
            $sender->send(new Request('DELETE', $url, direct: true), $route, Deadline::after(5.0));
            self::fail('There was a reply.');
        } catch (NoReply $e) {
            self::assertFalse($e->maybeSent);
        }
        self::assertCount(2, $this->waits);
    }

    /** @return iterable<string, array{int, int}> The status of a proxy, and the requests to it */
    public static function refusedTunnels(): iterable
    {
        yield 'the password is wrong' => [407, 1];
        yield 'the proxy is not ready' => [503, 3];
    }

    #[Test]
    #[DataProvider('refusedTunnels')]
    public function sendsAPasswordThatAProxyRefusesOnlyOnce(int $status, int $requests): void
    {
        $refusal = StubServer::closing(StubServer::reply($status));
        $this->server->then(...array_fill(0, 3, $refusal));
        putenv('https_proxy=' . str_replace('://', '://user:wrong@', $this->server->url));

        $result = $this->send(
            Resend::IfFailed,
            new RetryPolicy(2),
            url: 'https://api.example.invalid/x',
        );

        self::assertInstanceOf(NoReply::class, $result);
        self::assertSame("the proxy answered {$status} to CONNECT", $result->getMessage());
        self::assertCount($requests, $this->server->requests());
    }

    #[Test]
    public function decidesByTheStatusOfAReplyThatIsTooLong(): void
    {
        $this->server->then(StubServer::large(2 << 20, 503), StubServer::reply(201));

        $reply = $this->send(Resend::IfFailed);

        self::assertInstanceOf(Reply::class, $reply);
        self::assertSame(201, $reply->status);
    }

    #[Test]
    public function stopsAfterTheLastRepeat(): void
    {
        $this->server->then(...array_fill(0, 9, StubServer::reply(503)));

        $reply = $this->send(Resend::IfFailed, new RetryPolicy());

        self::assertInstanceOf(Reply::class, $reply);
        self::assertSame(503, $reply->status);
        self::assertTrue($reply->afterUnclear);
        self::assertCount(4, $this->server->requests());

        $this->send(Resend::IfFailed, RetryPolicy::none());
        self::assertCount(5, $this->server->requests());
    }

    #[Test]
    public function doesNotSendAgainWhenTheTimeIsOver(): void
    {
        $this->server->then(StubServer::stall(), StubServer::reply(200));

        $result = $this->send(Resend::IfFailedOrConflict, seconds: 0.3);

        self::assertInstanceOf(NoReply::class, $result);
        self::assertTrue($result->timedOut);
        self::assertCount(1, $this->server->requests());
    }

    #[Test]
    public function hasOneTimeLimitForAllAttempts(): void
    {
        $slow = StubServer::delayed(0.6, StubServer::reply(503));
        $this->server->then(StubServer::reply(503), ...array_fill(0, 9, $slow));
        $start = hrtime(true);

        $result = $this->send(Resend::IfFailed, new RetryPolicy(9, 0.0), 1.0);

        self::assertLessThan(3.0, (hrtime(true) - $start) / 1e9);
        // The last attempt has only the time that is left, which is less than its reply takes.
        self::assertInstanceOf(NoReply::class, $result);
        self::assertTrue($result->timedOut);
        // The first repeat has 0.4 s to spare. On a slow machine, the second one is not sent.
        $sent = \count($this->server->requests());
        self::assertGreaterThanOrEqual(2, $sent);
        self::assertLessThanOrEqual(3, $sent);
    }

    #[Test]
    public function waitsALongerRandomTimeAfterEachAttempt(): void
    {
        for ($round = 0; $round < 30; ++$round) {
            $this->server->then(...array_fill(0, 7, StubServer::reply(500)));
            $this->send(Resend::IfFailed, new RetryPolicy(6, 5.0), 60.0);
        }

        self::assertCount(180, $this->waits);
        foreach ([0.2, 0.4, 0.8, 1.6, 3.2, 5.0] as $index => $longest) {
            $waits = array_column(array_chunk($this->waits, 6), $index);
            self::assertGreaterThanOrEqual(0.0, min($waits));
            self::assertLessThanOrEqual($longest, max($waits));
            // The chance that 30 random times are all in one half is below one in a billion.
            self::assertLessThan($longest / 2, min($waits));
            self::assertGreaterThan($longest / 2, max($waits));
        }
    }

    #[Test]
    public function waitsNoTimeIfThePolicySaysSo(): void
    {
        $this->server->then(StubServer::reply(500), StubServer::reply(200));

        $this->send(Resend::IfFailed, new RetryPolicy(1, 0.0));

        self::assertSame([0.0], $this->waits);
    }

    /** @return iterable<string, array{string, float|null}> The header, and the wait or no repeat */
    public static function retryAfters(): iterable
    {
        yield 'at once' => ['0', 0.0];
        yield 'seconds' => ['7', 7.0];
        yield 'a minute' => ['60', 60.0];
        yield 'more than a minute' => ['61', null];
        yield 'a date in the past' => ['Thu, 01 Jan 2026 00:00:00 GMT', 0.0];
        yield 'a date far away' => ['Fri, 01 Jan 2100 00:00:00 GMT', null];
    }

    #[Test]
    #[DataProvider('retryAfters')]
    public function waitsAsLongAsTheServerAsks(string $header, ?float $wait): void
    {
        $refused = StubServer::reply(429, '', ['Retry-After' => $header]);
        $this->server->then($refused, StubServer::reply(200));

        $reply = $this->send(Resend::IfRefused, seconds: 100.0);

        self::assertInstanceOf(Reply::class, $reply);
        self::assertSame($wait === null ? 429 : 200, $reply->status);
        self::assertSame($wait === null ? [] : [$wait], $this->waits);
    }

    #[Test]
    public function takesARandomTimeForAnyOtherText(): void
    {
        $refused = StubServer::reply(429, '', ['Retry-After' => 'soon']);
        $this->server->then($refused, StubServer::reply(200));

        $this->send(Resend::IfRefused);

        self::assertCount(1, $this->waits);
        self::assertLessThanOrEqual(0.2, $this->waits[0]);
    }

    #[Test]
    public function endsAtOnceIfTheWaitIsTooLong(): void
    {
        $refused = StubServer::reply(429, '', ['Retry-After' => '5']);
        $this->server->then($refused, StubServer::reply(200));

        $reply = $this->send(Resend::IfRefused, seconds: 5.0);

        self::assertInstanceOf(Reply::class, $reply);
        self::assertSame(429, $reply->status);
        self::assertSame([], $this->waits);
    }

    #[Test]
    public function sleepsTheWholeTimeAlsoIfASignalArrives(): void
    {
        $refused = StubServer::reply(429, '', ['Retry-After' => '1']);
        $this->server->then($refused, StubServer::reply(200));
        $sender = new Sender(new CurlTransport(), new RetryPolicy(), new Log(null));
        $signals = 0;

        [$reply, $seconds] = $this->interrupt($sender, static function () use (&$signals): void {
            ++$signals;
        });

        self::assertSame(200, $reply->status);
        self::assertSame(1, $signals);
        self::assertGreaterThanOrEqual(1.0, $seconds);
    }

    #[Test]
    public function endsTheWaitWhenASignalClosesTheClient(): void
    {
        $refused = StubServer::reply(429, '', ['Retry-After' => '20']);
        $this->server->then($refused, StubServer::reply(200));
        $closed = false;
        $sender = new Sender(
            new CurlTransport(),
            new RetryPolicy(),
            new Log(null),
            isClosed: static function () use (&$closed): bool {
                return $closed;
            },
        );

        $start = hrtime(true);
        try {
            $this->interrupt($sender, static function () use (&$closed): void {
                $closed = true;
            });
            self::fail('The call was sent again.');
        } catch (NoReply $e) {
            self::assertTrue($e->closed);
        }

        self::assertLessThan(10.0, (hrtime(true) - $start) / 1e9);
        self::assertCount(1, $this->server->requests());
    }

    #[Test]
    public function tellsTheLoggerAboutEachAttempt(): void
    {
        $this->server->then(StubServer::drop(), StubServer::reply(503), StubServer::reply(200));

        $this->send(Resend::IfFailed);

        self::assertSame(
            [[null, 1], [503, 2], [200, 3]],
            array_map(
                static fn(LogEvent $event): array => [
                    $event->context['status'],
                    $event->context['attempt'],
                ],
                $this->events,
            ),
        );
    }

    #[Test]
    public function showsNoKeyInAMessageATraceOrALogLine(): void
    {
        $this->server->then(...array_fill(0, 4, StubServer::drop()));
        $events = [];
        $sender = new Sender(
            new CurlTransport(),
            new RetryPolicy(maxWait: 0.0),
            new Log(static function (LogEvent $event) use (&$events): void {
                $events[] = $event;
            }),
        );
        $key = new Secret(Values::SECRET);
        $endpoint = Endpoint::pdp($this->server->url, $key);
        $call = Call::inScope(Route::put('replace_user', '/v2/{proj_id}/{env_id}/{user_id}'), 'ann')
            ->withQuery(Query::of(['search' => Values::SECRET]))
            ->withBody('body', ['secret' => $key]);

        $shown = Values::trace(static fn(): Reply => $sender->send(
            $endpoint->request($call, new Scope('p', 'e')),
            $call->route,
            Deadline::after(5.0),
        ));

        self::assertCount(4, $events);
        self::assertStringContainsString('Sender', $shown);
        self::assertStringNotContainsString(Values::SECRET, $shown);
        self::assertStringNotContainsString(Values::SECRET, print_r($events, true));
        self::assertStringContainsString(Values::SECRET, print_r($this->server->requests(), true));
    }

    /**
     * Sends a call to the server, and runs the handler of a signal after 0.4 seconds.
     *
     * @return array{Reply, float} The reply, and the seconds of the call
     */
    private function interrupt(Sender $sender, \Closure $handler): array
    {
        $request = new Request('GET', $this->server->url, direct: true);
        pcntl_async_signals(true);
        pcntl_signal(SIGUSR1, static fn() => $handler());
        $pipes = [];
        $start = hrtime(true);
        $other = proc_open(['/bin/sh', '-c', 'sleep 0.4; kill -USR1 ' . getmypid()], [], $pipes);
        self::assertIsResource($other);
        try {
            $reply = $sender->send($request, Route::get('get_x', '/x'), Deadline::after(30.0));

            return [$reply, (hrtime(true) - $start) / 1e9];
        } finally {
            // Without its handler, a signal that comes late would end the whole test run.
            proc_close($other);
            pcntl_signal(SIGUSR1, SIG_DFL);
            pcntl_async_signals(false);
        }
    }

    /** Sends a call to the server, without the time of the waits. */
    private function send(
        Resend $resend,
        RetryPolicy $retry = new RetryPolicy(3, 0.2),
        float $seconds = 5.0,
        ?string $url = null,
    ): Reply|NoReply {
        $sender = new Sender(
            new CurlTransport(),
            $retry,
            new Log(function (LogEvent $event): void {
                $this->events[] = $event;
            }),
            function (float $wait): void {
                $this->waits[] = $wait;
            },
        );
        $url ??= $this->server->url;
        $request = new Request('POST', $url, body: '{}', newConnection: true);
        try {
            return $sender->send(
                $request,
                Route::post('send_x', '/x', $resend),
                Deadline::after($seconds),
            );
        } catch (NoReply $e) {
            return $e;
        }
    }
}
