<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\ClientOptions;
use Permit\Exception\ApiException;
use Permit\Exception\NotFoundException;
use Permit\Exception\TimeoutException;
use Permit\Internal\Config;
use Permit\Internal\Facts;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Route;
use Permit\Internal\Json\Read;
use Permit\Internal\Shared;
use Permit\RetryPolicy;
use Permit\Scope;
use Permit\SyncPolicy;
use Permit\SyncWait;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FactsTest extends TestCase
{
    private const string USERS = '/v2/facts/{proj_id}/{env_id}/users';
    private const string USER = self::USERS . '/{user_id}';

    private StubServer $api;

    private StubServer $pdp;

    protected function setUp(): void
    {
        $this->api = new StubServer();
        $this->pdp = new StubServer();
    }

    #[Test]
    public function goesToTheApi(): void
    {
        $this->api->then(StubServer::reply(204), StubServer::reply(200, '["a"]'));
        $facts = $this->shared(new ClientOptions(scope: new Scope('p', 'e')))->facts();

        $facts->run(self::create());
        $facts->list(self::list(), Read::string(...), 1, null);

        self::assertSame(
            ['POST /v2/facts/p/e/users', 'GET /v2/facts/p/e/users?page=1'],
            self::requests($this->api),
        );
        self::assertSame([], self::waits($this->api, 0));
        self::assertSame([], self::requests($this->pdp));
    }

    #[Test]
    public function goesThroughTheContainerWithoutAScope(): void
    {
        $one = StubServer::reply(200, '"a"');
        $many = StubServer::reply(200, '["a"]');
        $this->pdp->then($one, $one, $one, $many, $many, StubServer::reply(200, '[]'));
        $facts = $this->shared(new ClientOptions(factsViaPdp: true))->facts();

        self::assertSame('a', $facts->call(self::get('a|b'), Read::string(...)));
        self::assertSame(200, $facts->answer(self::get('a'), Read::string(...))->status);
        $facts->run(self::create());
        self::assertCount(1, $facts->list(self::list(), Read::string(...), 1, 7));
        $all = $facts->all(self::list(), Read::string(...), 1, null, 1000);
        self::assertSame(['a'], iterator_to_array($all));

        self::assertSame([
            'GET /facts/users/a%7Cb',
            'GET /facts/users/a',
            'POST /facts/users',
            'GET /facts/users?page=1&per_page=7',
            'GET /facts/users?page=1&per_page=1000',
            'GET /facts/users?page=2&per_page=1000',
        ], self::requests($this->pdp));
        foreach ([0, 1, 2, 3, 4, 5] as $index) {
            self::assertSame([], self::waits($this->pdp, $index));
        }
        self::assertSame([], self::requests($this->api));
    }

    #[Test]
    public function acceptsAScopeOfTheOptions(): void
    {
        $this->pdp->then(StubServer::reply(204));
        $options = new ClientOptions(scope: new Scope('p', 'e'), factsViaPdp: true);

        $this->shared($options)->facts()->run(self::create());

        self::assertSame(['POST /facts/users'], self::requests($this->pdp));
    }

    #[Test]
    public function saysThatOnlyTheContainerServesFacts(): void
    {
        $this->pdp->then(StubServer::reply(404), StubServer::reply(404, '{}'));
        $facts = $this->shared(new ClientOptions(factsViaPdp: true))->facts();

        $texts = [];
        foreach ([0, 1] as $ignored) {
            try {
                $facts->run(self::create());
                self::fail('The error was not thrown.');
            } catch (NotFoundException $e) {
                $texts[] = $e->getMessage();
            }
        }

        self::assertSame([
            'create_user: status 404. Only the PDP container serves this call. The cloud PDP does'
                . ' not',
            'create_user: status 404',
        ], $texts);
    }

    #[Test]
    public function hasTheTimeLimitOfTheApi(): void
    {
        $this->pdp->then(StubServer::stall());
        $options = new ClientOptions(apiTimeout: 0.15, pdpTimeout: 60.0, factsViaPdp: true);

        $this->expectException(TimeoutException::class);
        $this->expectExceptionMessage('from the PDP at ' . $this->pdp->url . ' within 150 ms.');

        $this->shared($options)->facts()->run(self::create());
    }

    /** @return iterable<string, array{SyncWait|null, SyncWait|null, list<string>}> */
    public static function waitsOfAClientAndAService(): iterable
    {
        yield 'none' => [null, null, []];
        yield 'that of the client' => [new SyncWait(0.5), null, ['0.5']];
        yield 'no time at all' => [new SyncWait(0.0), null, ['0']];
        yield 'with a policy' => [new SyncWait(100.0, SyncPolicy::Ignore), null, ['100', 'ignore']];
        yield 'that of the service' => [null, new SyncWait(10.0, SyncPolicy::Fail), ['10', 'fail']];
        yield 'that of the service, with the policy of the client' => [
            new SyncWait(1.0, SyncPolicy::Fail),
            new SyncWait(2.0),
            ['2', 'fail'],
        ];
        yield 'that of the service, with its own policy' => [
            new SyncWait(1.0, SyncPolicy::Fail),
            new SyncWait(2.0, SyncPolicy::Ignore),
            ['2', 'ignore'],
        ];
        yield 'more than a year' => [new SyncWait(1e9), null, ['31536000']];
    }

    /** @param list<string> $headers */
    #[Test]
    #[DataProvider('waitsOfAClientAndAService')]
    public function sendsTheWait(?SyncWait $ofClient, ?SyncWait $ofService, array $headers): void
    {
        $this->pdp->then(StubServer::reply(204));
        $options = new ClientOptions(factsViaPdp: true, waitForSync: $ofClient);
        $facts = $this->shared($options)->facts();

        ($ofService === null ? $facts : $facts->waitForSync($ofService))->run(self::create());

        self::assertSame($headers, self::waits($this->pdp, 0));
    }

    #[Test]
    public function addsTheWaitToTheTimeLimit(): void
    {
        $this->pdp->then(StubServer::delayed(0.4, StubServer::reply(204)));
        $options = new ClientOptions(
            timeout: 0.2,
            factsViaPdp: true,
            waitForSync: new SyncWait(5.0),
        );

        $this->shared($options)->facts()->run(self::create());

        self::assertSame(['5'], self::waits($this->pdp, 0));
    }

    #[Test]
    public function sendsNoWaitWithACallThatCannotWait(): void
    {
        $this->pdp->then(StubServer::reply(204));
        $options = new ClientOptions(factsViaPdp: true, waitForSync: new SyncWait(5.0));

        $this->shared($options)->facts()->run(self::get('a'));

        self::assertSame([], self::waits($this->pdp, 0));
    }

    #[Test]
    public function doesNotChangeTheFactsThatItCopies(): void
    {
        $this->pdp->then(StubServer::reply(204));
        $facts = $this->shared(new ClientOptions(factsViaPdp: true))->facts();

        $facts->waitForSync(new SyncWait(5.0));
        $facts->run(self::create());

        self::assertSame([], self::waits($this->pdp, 0));
    }

    #[Test]
    public function refusesACallThatCannotWait(): void
    {
        $facts = $this->shared(new ClientOptions(factsViaPdp: true))
            ->facts()
            ->waitForSync(new SyncWait(5.0));

        $this->expectExceptionObject(new \LogicException(
            'The PDP does not wait for list_users. Call it on the service without waitForSync.',
        ));

        $facts->all(self::list(), Read::string(...), 1, null);
    }

    #[Test]
    public function doesNotWaitForTheApi(): void
    {
        $this->expectExceptionObject(new \LogicException(
            'Only the PDP container waits for the sync. Set factsViaPdp in the options of the'
                . ' client.',
        ));

        $this->shared(new ClientOptions())->facts()->waitForSync(new SyncWait(5.0));
    }

    #[Test]
    public function saysThatPermitMadeAChangeThatDidNotArrive(): void
    {
        $this->pdp->then(StubServer::reply(424, '{}'));
        $facts = $this->shared(new ClientOptions(factsViaPdp: true))->facts();

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage(
            'create_user: status 424. Permit made the change, and it did not reach the PDP within'
                . ' the wait',
        );

        $facts->waitForSync(new SyncWait(0.1, SyncPolicy::Fail))->run(self::create());
    }

    #[Test]
    public function refusesAScopeThatTheContainerDoesNotKnow(): void
    {
        $facts = $this->shared(new ClientOptions(factsViaPdp: true))
            ->withScope(new Scope('p', 'e'))
            ->withTimeout(5.0)
            ->facts();
        $message = ' cannot use the scope of withScope, because facts go through the PDP, which'
            . ' acts on the environment of its own API key. Use a client without factsViaPdp for'
            . ' another scope.';
        $calls = [
            'create_user' => static fn() => $facts->run(self::create()),
            'get_user' => static fn() => $facts->call(self::get('a'), Read::string(...)),
            'list_users' => static fn() => $facts->all(self::list(), Read::string(...), 1, null),
        ];

        foreach ($calls as $operation => $call) {
            try {
                $call();
                self::fail("{$operation} was not refused.");
            } catch (\LogicException $e) {
                self::assertSame($operation . $message, $e->getMessage());
            }
        }
        self::assertSame([], self::requests($this->pdp));
    }

    #[Test]
    public function reachesTheApiToo(): void
    {
        $this->api->then(StubServer::reply(204), StubServer::reply(204));
        $options = new ClientOptions(scope: new Scope('p', 'e'), factsViaPdp: true);
        $shared = $this->shared($options);

        $shared->facts()->waitForSync(new SyncWait(5.0))->api->run(self::get('a'));
        $shared->withScope(new Scope('q', 'f'))->facts()->api->run(self::get('a'));

        self::assertSame(
            ['GET /v2/facts/p/e/users/a', 'GET /v2/facts/q/f/users/a'],
            self::requests($this->api),
        );
        self::assertSame([], self::requests($this->pdp));
    }

    private function shared(ClientOptions $options): Shared
    {
        return Shared::of(Config::of(
            'key-0123456789',
            $this->pdp->url,
            $this->api->url,
            new ClientOptions(
                $options->timeout,
                $options->apiTimeout,
                $options->pdpTimeout,
                RetryPolicy::none(),
                $options->scope,
                $options->factsViaPdp,
                $options->waitForSync,
            ),
            static fn(): false => false,
        ));
    }

    private static function create(): Call
    {
        return Call::inScope(Route::post('create_user', self::USERS)->thatWaits());
    }

    private static function get(string $user): Call
    {
        return Call::inScope(Route::get('get_user', self::USER), $user);
    }

    private static function list(): Call
    {
        return Call::inScope(Route::get('list_users', self::USERS));
    }

    /** @return list<string> */
    private static function requests(StubServer $server): array
    {
        return array_map(
            static fn(array $request): string => "{$request['method']} {$request['target']}",
            $server->requests(),
        );
    }

    /** @return list<string> The values of the headers about the wait */
    private static function waits(StubServer $server, int $index): array
    {
        $values = ['x-wait-timeout' => null, 'x-timeout-policy' => null];
        foreach ($server->requests()[$index]['headers'] ?? [] as [$name, $value]) {
            if (\array_key_exists(strtolower($name), $values)) {
                $values[strtolower($name)] = $value;
            }
        }

        return array_values(array_filter($values, is_string(...)));
    }
}
