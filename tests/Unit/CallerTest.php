<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\ClientOptions;
use Permit\Exception\ConnectionException;
use Permit\Exception\NotFoundException;
use Permit\Exception\TimeoutException;
use Permit\Exception\UnexpectedResponseException;
use Permit\Internal\Caller;
use Permit\Internal\Config;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Deadline;
use Permit\Internal\Http\Query;
use Permit\Internal\Http\Route;
use Permit\Internal\Json\Read;
use Permit\Internal\Shared;
use Permit\RetryPolicy;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** @phpstan-import-type Step from StubServer */
final class CallerTest extends TestCase
{
    private const string NOT_FOUND = '{"error_code":"NOT_FOUND","message":"No such object"}';

    private StubServer $server;

    protected function setUp(): void
    {
        $this->server = new StubServer();
    }

    #[Test]
    public function readsTheReply(): void
    {
        $this->server->then(StubServer::reply(200, '"a"'), StubServer::reply(299, '"b"'));

        self::assertSame('a', $this->caller()->call(self::get(), Read::string(...)));
        $answer = $this->caller()->answer(self::get(), Read::string(...));

        self::assertSame([299, 'b'], [$answer->status, $answer->value]);
        self::assertSame(['/a', '/a'], $this->targets());
    }

    #[Test]
    public function readsNoBodyIfThereIsNothingToRead(): void
    {
        $this->server->then(
            StubServer::reply(204),
            StubServer::reply(202, 'not JSON'),
            StubServer::large(64 * 1024 * 1024 + 1),
        );

        $this->caller()->run(self::get());
        $this->caller()->run(self::get());
        $this->caller()->run(self::get());

        self::assertSame(0, $this->server->unused());
    }

    /** @return iterable<string, array{Step, int, string}> */
    public static function repliesOfNoUse(): iterable
    {
        yield 'no body' => [StubServer::reply(204), 204, 'the body is empty'];
        yield 'no JSON' => [
            StubServer::reply(200, '<html>private</html>'),
            200,
            'the body is not valid JSON, or has more than 512 levels',
        ];
        yield 'another type' => [StubServer::reply(200, '["private"]'), 200, 'reply is not a text'];
        yield 'too long' => [
            StubServer::large(64 * 1024 * 1024 + 1),
            200,
            'the body is longer than 64 MiB',
        ];
        yield 'a redirect' => [
            StubServer::reply(302, '"private"', ['Location' => '/private']),
            302,
            'a redirect, which the client does not follow',
        ];
    }

    /** @param Step $step */
    #[Test]
    #[DataProvider('repliesOfNoUse')]
    public function refusesAReplyOfNoUse(array $step, int $status, string $why): void
    {
        $this->server->then($step);

        try {
            $this->caller()->call(self::get(), Read::string(...));
            self::fail('The reply was not refused.');
        } catch (UnexpectedResponseException $e) {
            self::assertSame($status, $e->status);
            self::assertSame(
                "get_a: unexpected reply with status {$status} from the Permit API at"
                    . " {$this->server->url}: {$why}",
                $e->getMessage(),
            );
            self::assertNull($e->getPrevious());
        }
        self::assertSame(['/a'], $this->targets());
    }

    #[Test]
    public function throwsForARedirectAlsoWithoutAValue(): void
    {
        $this->server->then(StubServer::reply(301));

        $this->expectException(UnexpectedResponseException::class);

        $this->caller()->run(self::get());
    }

    /** @return iterable<string, array{Call, Step, string, bool}> */
    public static function goneObjects(): iterable
    {
        $delete = Call::of(Route::delete('delete_a', '/a'));
        $drop = StubServer::drop();
        $member = '{"message":"No such user found under tenant acme"}';

        yield 'after a lost connection' => [$delete, $drop, self::NOT_FOUND, true];
        yield 'after a server error' => [$delete, StubServer::reply(500), self::NOT_FOUND, true];
        yield 'a member without a code' => [$delete, $drop, $member, true];
        yield 'after a refusal' => [$delete, StubServer::reply(429), self::NOT_FOUND, false];
        yield 'another code' => [$delete, $drop, '{"error_code":"OTHER","message":"x"}', false];
        yield 'a member with another code' => [
            $delete,
            $drop,
            '{"error_code":"OTHER","message":"No such user found under tenant acme"}',
            false,
        ];
        yield 'another message' => [$delete, $drop, '{"message":"No such page found"}', false];
        yield 'no body' => [$delete, $drop, '', false];
        yield 'a delete with a body' => [
            $delete->withBody('body', ['user' => 'ann']),
            $drop,
            self::NOT_FOUND,
            false,
        ];
        $put = Call::of(Route::put('put_a', '/a'));
        yield 'another method' => [$put, $drop, self::NOT_FOUND, false];
    }

    /** @param Step $first */
    #[Test]
    #[DataProvider('goneObjects')]
    public function takesAnObjectAsDeletedOnlyAfterAnUnclearAttempt(
        Call $call,
        array $first,
        string $body,
        bool $isDeleted,
    ): void {
        $this->server->then($first, StubServer::reply(404, $body));

        try {
            $this->caller()->run($call);
            self::assertTrue($isDeleted);
        } catch (NotFoundException) {
            self::assertFalse($isDeleted);
        }
        self::assertCount(2, $this->server->requests());
    }

    #[Test]
    public function doesNotFindAnObjectAtTheFirstAttempt(): void
    {
        $this->server->then(StubServer::reply(404, self::NOT_FOUND));

        $this->expectException(NotFoundException::class);

        $this->caller()->run(Call::of(Route::delete('delete_a', '/a')));
    }

    #[Test]
    public function readsAPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '{"data":["a","b"],"total_count":5,"page_count":3}'),
            StubServer::reply(200, '["c"]'),
        );
        $call = self::get()->withQuery(Query::of(['search' => 'x']));

        $page = $this->caller()->list($call, Read::string(...), 2, 500);
        $last = $this->caller()->list($call, Read::string(...), 3, null);

        self::assertSame(['a', 'b'], $page->items);
        self::assertSame([2, 5, 3], [$page->page, $page->totalCount, $page->pageCount]);
        self::assertSame(['c'], $last->items);
        self::assertSame([3, null, null], [$last->page, $last->totalCount, $last->pageCount]);
        self::assertSame(
            ['/a?search=x&page=2&per_page=500', '/a?search=x&page=3'],
            $this->targets(),
        );
    }

    #[Test]
    public function readsAllPagesInTheLargestSize(): void
    {
        $empty = StubServer::reply(200, '[]');
        $this->server->then(StubServer::reply(200, '["a"]'), $empty, $empty, $empty, $empty);
        $all = fn(?int $perPage, int ...$max): array => iterator_to_array(
            $this->caller()->all(self::get(), Read::string(...), 1, $perPage, ...$max),
        );

        self::assertSame(['a'], $all(null));
        self::assertSame([], $all(99));
        self::assertSame([], $all(101));
        self::assertSame([], $all(2000, 1000));

        self::assertSame([
            '/a?page=1&per_page=100',
            '/a?page=2&per_page=100',
            '/a?page=1&per_page=99',
            '/a?page=1&per_page=100',
            '/a?page=1&per_page=1000',
        ], $this->targets());
    }

    #[Test]
    public function checksTheKeysOfAListBeforeTheLoop(): void
    {
        $call = Call::of(Route::get('list_of', '/of/{key}'), '..');

        $this->expectExceptionObject(new \InvalidArgumentException(
            'list_of: key has a dot segment, which this client does not send.',
        ));

        $this->caller()->all($call, Read::string(...), 1, null);
    }

    #[Test]
    public function endsACallAtItsTimeLimit(): void
    {
        $this->server->then(StubServer::stall());
        $start = hrtime(true);

        try {
            $this->caller(new ClientOptions(timeout: 0.2))->run(self::get());
            self::fail('The call did not end.');
        } catch (TimeoutException $e) {
            self::assertSame(
                "get_a: no complete reply from the Permit API at {$this->server->url} within"
                    . ' 200 ms. Check the API URL, and that this machine can reach it',
                $e->getMessage(),
            );
        }
        $seconds = (hrtime(true) - $start) / 1e9;
        self::assertGreaterThan(0.19, $seconds);
        self::assertLessThan(3.0, $seconds);
    }

    #[Test]
    public function addsTheWaitOfACallToItsTimeLimit(): void
    {
        $this->server->then(
            StubServer::delayed(0.4, StubServer::reply(204)),
            StubServer::stall(),
        );
        $caller = $this->caller(new ClientOptions(timeout: 0.2));

        $caller->run(self::get()->withWait(5.0));

        $this->expectExceptionMessage('within 250 ms.');
        $caller->run(self::get()->withWait(0.05));
    }

    #[Test]
    public function endsSeveralCallsAtOneTime(): void
    {
        $this->server->then(
            StubServer::delayed(0.3, StubServer::reply(204)),
            StubServer::delayed(0.8, StubServer::reply(204)),
        );
        $first = $this->caller(new ClientOptions(timeout: 1.0));
        $caller = $first->until($first->deadline());
        $caller->run(self::get());

        $this->expectException(TimeoutException::class);
        $this->expectExceptionMessage('within 1000 ms.');

        $caller->run(self::get());
    }

    #[Test]
    public function looksUpTheScopeBeforeTheEndOfTheCalls(): void
    {
        $this->server->then(StubServer::stall());
        $caller = $this->caller(new ClientOptions(timeout: 2.0))->until(Deadline::after(0.1));

        $this->expectException(TimeoutException::class);
        $this->expectExceptionMessage(
            "get_api_key_scope: no complete reply from the Permit API at {$this->server->url}"
                . ' within 100 ms.',
        );

        $caller->run(Call::inScope(Route::get('list_users', '/v2/facts/{proj_id}/{env_id}/users')));
    }

    #[Test]
    public function sendsNothingAfterTheEndOfTheCalls(): void
    {
        $caller = $this->caller()->until(Deadline::after(0.0));

        try {
            $caller->run(self::get());
            self::fail('The call was sent.');
        } catch (TimeoutException) {
            self::assertSame([], $this->server->requests());
        }
    }

    #[Test]
    public function namesTheReasonOfALostConnection(): void
    {
        $this->server->stop();

        try {
            $this->caller()->run(self::get());
            self::fail('The error was not thrown.');
        } catch (ConnectionException $e) {
            self::assertStringStartsWith(
                "get_a: no reply from the Permit API at {$this->server->url} (",
                $e->getMessage(),
            );
            self::assertStringEndsWith(
                '). Check the API URL, and that this machine can reach it',
                $e->getMessage(),
            );
            self::assertNull($e->getPrevious());
        }
    }

    #[Test]
    public function showsNoCredentialOfTheCall(): void
    {
        $token = 'token-CANARY';
        $this->server->then(
            StubServer::reply(400, '{"message":"' . $token . ' and ' . Values::SECRET . '"}'),
            StubServer::reply(200, '{"' . $token . '":1}'),
        );
        $caller = $this->caller();
        $call = self::get()->withSecrets([$token])->withBody('body', ['token' => $token]);

        $texts = [
            Values::trace(static fn() => $caller->run($call)),
            Values::trace(static fn() => $caller->call($call, Read::mapOf(Read::string(...)))),
        ];

        self::assertStringContainsString('[REDACTED] and [REDACTED]', $texts[0]);
        self::assertStringContainsString('reply.* is not a text', $texts[1]);
        self::assertStringNotContainsString('CANARY', implode('', $texts));
    }

    private function caller(?ClientOptions $options = null): Caller
    {
        $config = Config::of(
            Values::SECRET,
            null,
            $this->server->url,
            $options ?? new ClientOptions(retry: new RetryPolicy(1, 0.0)),
            static fn(): false => false,
        );

        return Shared::of($config)->api();
    }

    private static function get(): Call
    {
        return Call::of(Route::get('get_a', '/a'));
    }

    /** @return list<string> */
    private function targets(): array
    {
        return array_column($this->server->requests(), 'target');
    }
}
