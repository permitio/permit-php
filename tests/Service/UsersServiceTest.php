<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Filter\UserFilter;
use Permit\Model\SearchOperator;
use Permit\Model\UserCreate;
use Permit\Model\UserRead;
use Permit\Model\UserUpdate;
use Permit\RetryPolicy;
use Permit\SyncPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class UsersServiceTest extends ServiceTestCase
{
    private const string USERS = '/v2/facts/p/e/users';
    private const string USER = '{"key":"%s","id":"1","organization_id":"o","project_id":"p",'
        . '"environment_id":"e","created_at":"2026-01-02T03:04:05",'
        . '"updated_at":"2026-01-02T03:04:05Z"}';

    #[Test]
    public function readsAPageOfTheUsers(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::user('ann') . ',' . self::user('bob') . '],"total_count":7,'
                . '"page_count":4}',
        ));

        $page = $this->permit->users()->list(new UserFilter(search: 'a&b'), page: 2, perPage: 2);

        self::assertSame(['ann', 'bob'], self::keys($page));
        self::assertSame([2, 7, 4], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent('GET', self::USERS . '?search=a%26b&page=2&per_page=2');
    }

    #[Test]
    public function leavesTheSizeOfAPageToTheApi(): void
    {
        $this->server->then(StubServer::reply(200, '[]'));

        self::assertCount(0, $this->permit->users()->list());
        $this->assertSent('GET', self::USERS . '?page=1');
    }

    /** @return iterable<string, array{UserFilter, string}> */
    public static function filters(): iterable
    {
        yield 'nothing' => [new UserFilter(), ''];
        yield 'everything' => [
            new UserFilter('ann', SearchOperator::Startswith, 'editor', true),
            'search=ann&search_operator=startswith&role=editor'
                . '&include_resource_instance_roles=true&',
        ];
        yield 'an operator that this version does not know' => [
            new UserFilter(searchOperator: 'like'),
            'search_operator=like&',
        ];
        yield 'users without a role' => [new UserFilter(role: ''), 'role=&'];
        yield 'an empty search' => [new UserFilter(search: ''), 'search=&'];
    }

    #[Test]
    #[DataProvider('filters')]
    public function sendsAFilter(UserFilter $filter, string $query): void
    {
        $this->server->then(StubServer::reply(200, '[]'));

        $this->permit->users()->list($filter);

        $this->assertSent('GET', self::USERS . "?{$query}page=1");
    }

    /** @return iterable<string, array{array<string, null>}> */
    public static function missingValues(): iterable
    {
        foreach (['search', 'searchOperator', 'role', 'includeResourceInstanceRoles'] as $name) {
            yield $name => [[$name => null]];
        }
    }

    /** @param array<string, null> $values */
    #[Test]
    #[DataProvider('missingValues')]
    public function refusesNullInAFilter(array $values): void
    {
        try {
            // @phpstan-ignore argument.type (Null has to be refused, because it would list more.)
            $this->permit->users()->list(new UserFilter(...$values));
            self::fail('Null was not refused.');
        } catch (\TypeError) {
            $this->assertNothingSent();
        }
    }

    /** @return iterable<string, array{int, int|null, string}> */
    public static function refusedPages(): iterable
    {
        yield 'page zero' => [0, null, 'page is below 1.'];
        yield 'no users' => [1, 0, 'perPage is below 1.'];
    }

    #[Test]
    #[DataProvider('refusedPages')]
    public function refusesAPageThatDoesNotExist(int $page, ?int $perPage, string $message): void
    {
        $users = $this->permit->users();
        $calls = [
            static fn(): mixed => $users->list(page: $page, perPage: $perPage),
            static fn(): mixed => $users->all(page: $page, perPage: $perPage),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('The page was not refused.');
            } catch (\InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function readsAllUsersPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::user('ann') . ',' . self::user('bob') . ']'),
            StubServer::reply(200, '{"data":[' . self::user('eve') . ']}'),
            StubServer::reply(200, '{"data":[]}'),
        );

        $users = $this->permit->users()->all(new UserFilter(role: 'editor'));

        $this->assertNothingSent();
        self::assertSame(['ann', 'bob', 'eve'], self::keys($users));
        $this->assertRequest(0, 'GET', self::USERS . '?role=editor&page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::USERS . '?role=editor&page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::USERS . '?role=editor&page=3&per_page=100');
    }

    #[Test]
    public function startsAtAPageAndLimitsItsSize(): void
    {
        $this->server->then(StubServer::reply(200, '[]'), StubServer::reply(200, '[]'));

        self::assertSame([], self::keys($this->permit->users()->all(page: 3, perPage: 20)));
        self::assertSame([], self::keys($this->permit->users()->all(perPage: 101)));

        $this->assertRequest(0, 'GET', self::USERS . '?page=3&per_page=20');
        $this->assertRequest(1, 'GET', self::USERS . '?page=1&per_page=100');
    }

    #[Test]
    public function readsAUser(): void
    {
        $this->server->then(StubServer::reply(200, self::user('a|b')));

        $user = $this->permit->users()->get('a|b');

        self::assertSame('a|b', $user->key);
        $this->assertSent('GET', self::USERS . '/a%7Cb');
        self::assertSame('Bearer ' . Values::SECRET, $this->header(0, 'authorization'));
    }

    #[Test]
    public function createsAUser(): void
    {
        $this->server->then(StubServer::reply(200, self::user('ann')));

        $user = $this->permit->users()->create(
            new UserCreate('ann', email: 'ann@example.com', attributes: ['level' => 3]),
        );

        self::assertSame('ann', $user->key);
        $this->assertSent(
            'POST',
            self::USERS,
            '{"key":"ann","email":"ann@example.com","attributes":{"level":3}}',
        );
    }

    #[Test]
    public function doesNotCreateAUserTwice(): void
    {
        $this->server->then(StubServer::reply(500, '{}'));
        $permit = $this->client(retry: new RetryPolicy(3, 0.0));

        try {
            $permit->users()->create(new UserCreate('ann'));
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame('create_user', $e->operation);
        }
        $this->assertSent('POST', self::USERS, '{"key":"ann"}');
    }

    #[Test]
    public function clearsTheLastName(): void
    {
        $this->server->then(StubServer::reply(200, self::user('ann')));

        $update = new UserUpdate(firstName: 'Ann', lastName: null);
        $user = $this->permit->users()->update('ann', $update);

        self::assertSame('ann', $user->key);
        $this->assertSent('PATCH', self::USERS . '/ann', '{"first_name":"Ann","last_name":null}');
    }

    #[Test]
    public function deletesAUser(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->users()->delete('ann');

        $this->assertSent('DELETE', self::USERS . '/ann');
    }

    #[Test]
    public function findsAUserDeletedByAnEarlierAttempt(): void
    {
        $this->server->then(
            StubServer::drop(),
            StubServer::reply(404, '{"error_code":"NOT_FOUND","message":"No such user"}'),
            StubServer::reply(404, '{"error_code":"NOT_FOUND","message":"No such user"}'),
        );
        $users = $this->client(retry: new RetryPolicy(3, 0.0))->users();

        $users->delete('ann');
        self::assertCount(2, $this->server->requests());

        $this->expectException(NotFoundException::class);
        $users->delete('ann');
    }

    /** @return iterable<string, array{int, bool}> */
    public static function syncs(): iterable
    {
        yield 'a new user' => [201, true];
        yield 'a user that exists' => [200, false];
    }

    #[Test]
    #[DataProvider('syncs')]
    public function saysWhetherASyncCreatedTheUser(int $status, bool $created): void
    {
        $this->server->then(StubServer::reply($status, self::user('a b')));

        $result = $this->permit->users()->sync(new UserCreate('a b', firstName: 'Ann'));

        self::assertSame('a b', $result->user->key);
        self::assertSame($created, $result->created);
        $this->assertSent('PUT', self::USERS . '/a%20b', '{"key":"a b","first_name":"Ann"}');
    }

    #[Test]
    public function syncsAgainAfterAConflict(): void
    {
        $this->server->then(
            StubServer::reply(409, '{}'),
            StubServer::reply(200, self::user('ann')),
        );

        $result = $this->client(retry: new RetryPolicy(1, 0.0))
            ->users()
            ->sync(new UserCreate('ann'));

        self::assertFalse($result->created);
        $this->assertRequest(1, 'PUT', self::USERS . '/ann', '{"key":"ann"}');
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedKeys(): iterable
    {
        yield 'a blank key' => [' ', 'user_id is blank.'];
        yield 'a slash' => ['a/b', 'user_id has a slash, which this client does not send.'];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyThatIsNoPartOfAPath(string $key, string $message): void
    {
        $users = $this->permit->users();
        $calls = [
            'get_user' => static fn() => $users->get($key),
            'update_user' => static fn() => $users->update($key, new UserUpdate()),
            'delete_user' => static fn() => $users->delete($key),
            'replace_user' => static fn() => $users->sync(new UserCreate($key)),
        ];
        foreach ($calls as $operation => $call) {
            try {
                $call();
                self::fail("{$operation} did not refuse the key.");
            } catch (\InvalidArgumentException $e) {
                self::assertSame("{$operation}: {$message}", $e->getMessage());
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function waitsForTheSync(): void
    {
        $user = StubServer::reply(200, self::user('ann'));
        $this->server->then($user, $user, $user);
        $users = $this->client(factsViaPdp: true)->users()->waitForSync(2.5, SyncPolicy::Fail);

        $users->create(new UserCreate('ann'));
        $users->update('ann', new UserUpdate());
        $users->sync(new UserCreate('ann'));

        $this->assertRequest(0, 'POST', '/facts/users', '{"key":"ann"}');
        $this->assertRequest(1, 'PATCH', '/facts/users/ann', '{}');
        $this->assertRequest(2, 'PUT', '/facts/users/ann', '{"key":"ann"}');
        foreach ([0, 1, 2] as $index) {
            self::assertSame('2.5', $this->header($index, 'X-Wait-Timeout'));
            self::assertSame('fail', $this->header($index, 'X-Timeout-Policy'));
        }
    }

    #[Test]
    public function waitsForNoOtherCall(): void
    {
        $users = $this->client(factsViaPdp: true)->users()->waitForSync(1.0);
        $calls = [
            'list_users' => static fn() => $users->list(),
            'get_user' => static fn() => $users->get('ann'),
            'delete_user' => static fn() => $users->delete('ann'),
        ];
        foreach ($calls as $operation => $call) {
            try {
                $call();
                self::fail("{$operation} was not refused.");
            } catch (\LogicException $e) {
                self::assertStringContainsString("not wait for {$operation}.", $e->getMessage());
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function showsNoCredentialThatAnErrorRepeats(): void
    {
        $this->server->then(StubServer::reply(
            409,
            '{"error_code":"DUPLICATE_ENTITY","message":"Bearer ' . Values::SECRET . ' sent it"}',
        ));

        try {
            $this->permit->users()->create(new UserCreate('ann'));
            self::fail('The error was not thrown.');
        } catch (ConflictException $e) {
            self::assertSame('Bearer [REDACTED] sent it', $e->detail);
        }
        $this->assertSent('POST', self::USERS, '{"key":"ann"}');
    }

    /**
     * @param iterable<UserRead> $users
     * @return list<string>
     */
    private static function keys(iterable $users): array
    {
        $keys = [];
        foreach ($users as $user) {
            $keys[] = $user->key;
        }

        return $keys;
    }

    private static function user(string $key): string
    {
        return \sprintf(self::USER, $key);
    }
}
