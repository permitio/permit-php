<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\AuthZen\AuthZenResource;
use Permit\AuthZen\AuthZenSubject;
use Permit\ClientOptions;
use Permit\Exception\ConnectionException;
use Permit\Exception\NotFoundException;
use Permit\Exception\TimeoutException;
use Permit\LogEvent;
use Permit\Permit;
use Permit\RetryPolicy;
use Permit\Scope;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PermitTest extends TestCase
{
    private const array VARIABLES = ['PERMIT_API_KEY', 'PERMIT_API_URL', 'PERMIT_PDP_URL'];
    private const string USER = '{"key":"ann","id":"1","organization_id":"o","project_id":"p",'
        . '"environment_id":"e","created_at":"2026-01-02T03:04:05Z",'
        . '"updated_at":"2026-01-02T03:04:05Z"}';

    private StubServer $server;

    /** @var array<string, string|false> */
    private array $variables = [];

    protected function setUp(): void
    {
        foreach (self::VARIABLES as $name) {
            $this->variables[$name] = getenv($name);
            putenv($name);
        }
        $this->server = new StubServer();
    }

    protected function tearDown(): void
    {
        foreach ($this->variables as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
    }

    #[Test]
    public function readsItsSettingsFromTheEnvironment(): void
    {
        putenv('PERMIT_API_KEY=' . Values::SECRET);
        putenv("PERMIT_API_URL={$this->server->url}/api/");
        putenv('PERMIT_PDP_URL=http://pdp:7766');
        $this->server->then(
            StubServer::reply(200, '{"organization_id":"o","project_id":"p","environment_id":"e"}'),
        );

        $permit = new Permit();

        self::assertEquals(new Scope('p', 'e'), $permit->getScope());
        self::assertSame(['/api/v2/api-key/scope'], $this->targets());
        self::assertContains(
            ['Authorization', 'Bearer ' . Values::SECRET],
            $this->server->requests()[0]['headers'],
        );
        self::assertSame('http://pdp:7766', $permit->__debugInfo()['pdpUrl']);
    }

    #[Test]
    public function needsAnApiKey(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'There is no API key. Pass apiKey, or set PERMIT_API_KEY.',
        ));

        new Permit();
    }

    /** @return iterable<string, array{string}> */
    public static function services(): iterable
    {
        foreach ((array) glob(\dirname(__DIR__, 2) . '/src/Service/*.php') as $path) {
            $class = basename((string) $path, '.php');
            yield $class => [$class];
        }
    }

    #[Test]
    #[DataProvider('services')]
    public function hasAMethodForEachService(string $class): void
    {
        $method = [$this->permit(), lcfirst(substr($class, 0, -\strlen('Service')))];

        self::assertIsCallable($method);
        self::assertSame("Permit\\Service\\{$class}", get_debug_type($method()));
    }

    #[Test]
    public function has28Services(): void
    {
        self::assertCount(28, iterator_to_array(self::services()));
    }

    #[Test]
    public function changesTheScopeOfACopy(): void
    {
        $this->server->then(StubServer::reply(204), StubServer::reply(204));
        $permit = $this->permit();

        $permit->withScope('my project', 'f')->users()->delete('ann');
        $permit->users()->delete('ann');

        self::assertSame(
            ['/v2/facts/my%20project/f/users/ann', '/v2/facts/p/e/users/ann'],
            $this->targets(),
        );
    }

    #[Test]
    public function refusesAScopeThatIsNoPartOfAPath(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->permit()->withScope('a/b', 'e');
    }

    #[Test]
    public function changesTheTimeLimitOfACopy(): void
    {
        $slow = StubServer::delayed(0.4, StubServer::reply(204));
        $this->server->then($slow, $slow);
        $permit = $this->permit();

        $permit->withTimeout(5.0)->users()->delete('ann');

        $this->expectException(TimeoutException::class);
        $this->expectExceptionMessage('within 100 ms.');
        $permit->withTimeout(0.1)->users()->delete('ann');
    }

    #[Test]
    public function keepsTheScopeWithAnotherTimeLimit(): void
    {
        $permit = $this->permit()->withScope('q', 'f')->withTimeout(1.0);

        self::assertEquals(new Scope('q', 'f'), $permit->getScope());
        self::assertSame(1.0, $permit->withScope('r')->__debugInfo()['apiTimeout']);
    }

    #[Test]
    public function refusesATimeLimitOfZero(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'seconds is not a finite number above 0.',
        ));

        $this->permit()->withTimeout(0.0);
    }

    #[Test]
    public function sharesTheConnectionsWithItsCopies(): void
    {
        $user = StubServer::reply(200, self::USER);
        $this->server->then($user, $user, $user);
        $permit = $this->permit();

        $permit->users()->get('ann');
        $permit->withScope('q', 'f')->users()->get('ann');
        $permit->withTimeout(5.0)->users()->get('ann');

        self::assertSame(1, $this->server->connections());
    }

    #[Test]
    public function endsAllClientsWithTheFirstOne(): void
    {
        $permit = $this->permit();
        $clients = [
            $permit,
            $permit->withScope('q', 'f'),
            $permit->withScope('q')->withTimeout(1.0),
        ];
        $users = $permit->users();
        $all = $users->all();

        $permit->close();
        $permit->close();

        $calls = [
            static fn() => $users->delete('ann'),
            static fn() => iterator_to_array($all),
        ];
        foreach ($clients as $client) {
            array_push(
                $calls,
                static fn() => $client->users()->delete('ann'),
                static fn() => $client->getScope(),
                static fn() => $client->withScope('q'),
                static fn() => $client->withTimeout(1.0),
            );
        }
        foreach ($calls as $call) {
            self::assertClosed($call);
        }
        self::assertSame([], $this->targets());
    }

    #[Test]
    public function endsTheConnectionsToBothServersWithClose(): void
    {
        $this->server->then(
            StubServer::reply(200, self::USER),
            StubServer::reply(200, '{"allow":true}'),
        );
        $permit = $this->permit();
        $permit->users()->get('ann');
        $permit->check('ann', 'read', 'document');
        self::assertSame(2, $this->server->open());

        $permit->close();

        // The server sees the end of a connection a moment later.
        for ($try = 0; $try < 100 && $this->server->open() > 0; ++$try) {
            usleep(10_000);
        }
        self::assertSame(0, $this->server->open());
    }

    #[Test]
    public function endsOnlyItsOwnCallsWithACopy(): void
    {
        $this->server->then(StubServer::reply(204), StubServer::reply(204), StubServer::reply(204));
        $permit = $this->permit();
        $copy = $permit->withScope('q', 'f');
        $copyOfCopy = $copy->withTimeout(5.0);
        $other = $permit->withTimeout(5.0);

        $copy->close();

        self::assertClosed(static fn() => $copy->users()->delete('ann'));
        self::assertClosed(static fn() => $copy->withTimeout(5.0));
        $permit->users()->delete('a');
        $copyOfCopy->users()->delete('b');
        $other->users()->delete('c');
        self::assertSame(
            ['/v2/facts/p/e/users/a', '/v2/facts/q/f/users/b', '/v2/facts/p/e/users/c'],
            $this->targets(),
        );
    }

    /** @return iterable<string, array{bool}> Whether to close a copy, or the first client */
    public static function clientsToClose(): iterable
    {
        yield 'the first client' => [false];
        yield 'a copy' => [true];
    }

    #[Test]
    #[DataProvider('clientsToClose')]
    public function sendsNoCallIfItIsClosedDuringTheLookupOfTheScope(bool $copy): void
    {
        $scope = '{"organization_id":"o","project_id":"p","environment_id":"e"}';
        $this->server->then(StubServer::reply(200, $scope), StubServer::reply(204));
        $client = $this->closedByItsFirstRequest($copy, null);

        self::assertEnded('delete_user', static fn() => $client->users()->delete('ann'));

        self::assertSame(['/v2/api-key/scope'], $this->targets());
        self::assertClosed(static fn() => $client->users()->delete('ann'));
    }

    #[Test]
    #[DataProvider('clientsToClose')]
    public function readsNoFurtherPageAfterItIsClosed(bool $copy): void
    {
        $page = '{"results":[{"name":"read"}],"page":{"next_token":"n"}}';
        $this->server->then(StubServer::reply(200, $page), StubServer::reply(200, $page));
        $client = $this->closedByItsFirstRequest($copy, new Scope('p', 'e'));
        $search = static fn() => $client->authZen()->searchActions(
            new AuthZenSubject('user', 'ann'),
            new AuthZenResource('document', 'budget'),
        );

        self::assertEnded('authzen_search_actions', $search);

        self::assertSame(['/access/v1/search/action'], $this->targets());
        self::assertClosed($search);
    }

    #[Test]
    #[DataProvider('clientsToClose')]
    public function sendsNothingAgainAfterItIsClosed(bool $copy): void
    {
        $busy = StubServer::reply(503, '', ['Retry-After' => '20']);
        $this->server->then($busy, StubServer::reply(204));
        $client = $this->closedByItsFirstRequest($copy, new Scope('p', 'e'));
        $start = hrtime(true);

        self::assertEnded('delete_user', static fn() => $client->users()->delete('ann'));

        self::assertLessThan(10.0, (hrtime(true) - $start) / 1e9);
        self::assertCount(1, $this->targets());
        self::assertClosed(static fn() => $client->users()->delete('ann'));
    }

    #[Test]
    public function worksAfterTheVariableOfTheClientIsGone(): void
    {
        $user = StubServer::reply(200, self::USER);
        $page = StubServer::reply(200, '[' . self::USER . ']');
        $this->server->then($user, $user, $page, StubServer::reply(200, '[]'));

        $copy = $this->permit()->withScope('q', 'f');
        $users = $this->permit()->users();
        $all = $this->permit()->users()->all();
        gc_collect_cycles();

        self::assertSame('ann', $copy->users()->get('ann')->key);
        self::assertSame('ann', $users->get('ann')->key);
        self::assertCount(1, iterator_to_array($all));
    }

    #[Test]
    public function freesTheConnectionsWhenNothingUsesThem(): void
    {
        // The tests before this one can leave cycles, which the count below would have in it.
        gc_collect_cycles();
        $permit = $this->permit();
        $copy = \WeakReference::create($permit->withScope('q'));
        $first = \WeakReference::create($permit);

        self::assertNull($copy->get());
        unset($permit);
        self::assertNull($first->get());
        self::assertSame(0, gc_collect_cycles());
    }

    #[Test]
    public function logsEachRequestWithoutItsKeys(): void
    {
        /** @var list<LogEvent> $events */
        $events = [];
        $this->server->then(StubServer::reply(500), StubServer::reply(204));
        $permit = $this->permit(new ClientOptions(
            retry: new RetryPolicy(1, 0.0),
            scope: new Scope('p', 'e'),
            logger: static function (LogEvent $event) use (&$events): void {
                $events[] = $event;
            },
        ));

        $permit->withTimeout(5.0)->users()->delete('ann');

        self::assertSame(['debug', 'debug'], array_column($events, 'level'));
        self::assertSame([500, 204], array_column(array_column($events, 'context'), 'status'));
        self::assertSame([1, 2], array_column(array_column($events, 'context'), 'attempt'));
        $text = print_r($events, true);
        self::assertStringContainsString('/v2/facts/{proj_id}/{env_id}/users/{user_id}', $text);
        self::assertStringNotContainsString('ann', $text);
        self::assertStringNotContainsString('CANARY', $text);
    }

    #[Test]
    public function warnsAboutItsSettings(): void
    {
        /** @var list<LogEvent> $events */
        $events = [];
        $logger = static function (LogEvent $event) use (&$events): void {
            $events[] = $event;
        };

        $permit = new Permit(
            Values::SECRET,
            'https://cloudpdp.api.permit.io',
            'http://api.example.com',
            new ClientOptions(factsViaPdp: true, logger: $logger),
        );
        $permit->withTimeout(1.0);

        self::assertSame(['warning', 'warning'], array_column($events, 'level'));
        self::assertStringContainsString('http://api.example.com uses http', $events[0]->message);
        self::assertStringContainsString('the cloud PDP does not serve', $events[1]->message);
    }

    #[Test]
    public function ignoresALoggerThatThrows(): void
    {
        $this->expectErrorLog();
        $this->server->then(StubServer::reply(200, self::USER), StubServer::reply(404, '{}'));
        $permit = $this->permit(new ClientOptions(
            scope: new Scope('p', 'e'),
            logger: static fn(LogEvent $event): never => throw new \Error($event->message),
        ));

        self::assertSame('ann', $permit->users()->get('ann')->key);

        $this->expectException(NotFoundException::class);
        $permit->users()->get('ann');
    }

    #[Test]
    public function showsItsUrlsAndTimeLimits(): void
    {
        $permit = new Permit(
            Values::SECRET,
            'http://pdp:7766/' . Values::SECRET,
            'https://api.example.com/' . Values::SECRET,
            new ClientOptions(timeout: 5.0, pdpTimeout: 1.0, context: ['private' => 'data']),
        );

        self::assertSame([
            'apiUrl' => 'https://api.example.com/[REDACTED]',
            'pdpUrl' => 'http://pdp:7766/[REDACTED]',
            'apiTimeout' => 5.0,
            'pdpTimeout' => 1.0,
        ], $permit->__debugInfo());
        self::assertStringNotContainsString('private', print_r($permit, true));
    }

    #[Test]
    public function showsNoKeyInAnyForm(): void
    {
        $this->server->then(StubServer::reply(204), StubServer::reply(204));
        $permit = $this->permit();
        $permit->users()->delete('ann');
        $users = $permit->users();
        $users->delete('ann');

        foreach ([$permit, $users, $users->all()] as $value) {
            foreach (Values::forms($value) as $form => $text) {
                self::assertStringNotContainsString('CANARY', $text, $form);
            }
        }
    }

    #[Test]
    public function showsNoContextInADump(): void
    {
        $options = new ClientOptions(context: ['ip' => '203.0.113.7']);
        $permit = $this->permit($options);
        $users = $permit->users();

        foreach ([$options, $users, $users->all(), $permit->authZen()] as $value) {
            $forms = Values::forms($value);
            foreach (['var_dump', 'print_r', 'debug_zval_dump'] as $form) {
                self::assertStringNotContainsString('203.0.113.7', $forms[$form], $form);
            }
        }
        self::assertSame('[REDACTED]', $options->__debugInfo()['context']);
    }

    #[Test]
    public function showsItsOtherOptionsInADump(): void
    {
        $shown = (new ClientOptions(timeout: 5.0, defaultTenant: 'acme'))->__debugInfo();

        self::assertSame(5.0, $shown['timeout']);
        self::assertSame('acme', $shown['defaultTenant']);
        self::assertSame([], $shown['context']);
        self::assertCount(11, $shown);
    }

    #[Test]
    public function showsNoSettingInTheTraceOfARefusedOne(): void
    {
        $text = Values::trace(static fn() => new Permit(
            Values::SECRET,
            'https://user:CANARY@pdp',
            'https://api/CANARY',
            new ClientOptions(context: ['a' => 'CANARY']),
        ));

        self::assertStringContainsString('pdpUrl is not a URL', $text);
        self::assertStringNotContainsString('CANARY', $text);
    }

    #[Test]
    public function cannotBeSerialized(): void
    {
        $this->expectExceptionObject(new \LogicException(
            'A Permit client cannot be serialized. Create one where it is used.',
        ));

        serialize($this->permit());
    }

    #[Test]
    public function cannotBeUnserialized(): void
    {
        $this->expectExceptionObject(new \LogicException(
            'A Permit client cannot be unserialized.',
        ));

        unserialize('O:13:"Permit\Permit":0:{}');
    }

    private function permit(?ClientOptions $options = null): Permit
    {
        return new Permit(
            Values::SECRET,
            $this->server->url,
            $this->server->url,
            $options ?? new ClientOptions(retry: RetryPolicy::none(), scope: new Scope('p', 'e')),
        );
    }

    /** Returns a client that its logger closes, as the handler of a signal can do during a call. */
    private function closedByItsFirstRequest(bool $copy, ?Scope $scope): Permit
    {
        /** @var Permit|null $client */
        $client = null;
        $first = $this->permit(new ClientOptions(
            scope: $scope,
            logger: static function () use (&$client): void {
                $client?->close();
            },
        ));
        $client = $copy ? $first->withTimeout(30.0) : $first;

        return $client;
    }

    /** @param \Closure(): mixed $call */
    private static function assertClosed(\Closure $call): void
    {
        try {
            $call();
            self::fail('The client is not closed.');
        } catch (\LogicException $e) {
            self::assertSame('The Permit client is closed.', $e->getMessage());
        }
    }

    /** @param \Closure(): mixed $call One that the client is closed in */
    private static function assertEnded(string $operation, \Closure $call): void
    {
        try {
            $call();
            self::fail('The call went on.');
        } catch (ConnectionException $e) {
            self::assertSame(
                "{$operation}: the client was closed during the call",
                $e->getMessage(),
            );
        }
    }

    /** @return list<string> */
    private function targets(): array
    {
        return array_column($this->server->requests(), 'target');
    }
}
