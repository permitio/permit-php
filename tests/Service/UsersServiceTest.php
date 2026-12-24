<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Exception\ConflictException;
use Permit\Exception\ConnectionException;
use Permit\Exception\NotFoundException;
use Permit\Filter\UserFilter;
use Permit\Model\RoleAssignmentRead;
use Permit\Model\SearchOperator;
use Permit\Model\UserCreate;
use Permit\Model\UserRead;
use Permit\Model\UserRoleCreate;
use Permit\Model\UserRoleRemove;
use Permit\Model\UserUpdate;
use Permit\NotSet;
use Permit\Paged;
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
    private const string BULK = '/v2/facts/p/e/bulk/users';
    private const string ASSIGNMENTS = '/v2/facts/p/e/role_assignments';
    private const string USER = '{"key":"%s","id":"1","organization_id":"o","project_id":"p",'
        . '"environment_id":"e","created_at":"2026-01-02T03:04:05",'
        . '"updated_at":"2026-01-02T03:04:05Z"}';
    private const string ASSIGNMENT = '{"user":"ann","role":"%s","tenant":"acme","user_id":"2",'
        . '"role_id":"3","tenant_id":"4","id":"1","organization_id":"o","project_id":"p",'
        . '"environment_id":"e","created_at":"2026-01-02T03:04:05Z"}';
    private const string ROLE = '{"role":"admin","tenant":"acme"}';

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

    #[Test]
    public function assignsARole(): void
    {
        $this->server->then(StubServer::reply(201, self::assignment('admin')));

        $assignment = $this->permit->users()->assignRole('a|b', self::toAssign());

        self::assertSame(['admin', 'acme'], [$assignment->role, $assignment->tenant]);
        $this->assertSent('POST', self::USERS . '/a%7Cb/roles', self::ROLE);
    }

    /** The API answers 409 while it is still at work on the first request. */
    #[Test]
    public function assignsARoleAgainWhileTheFirstRequestStillRuns(): void
    {
        $this->server->then(
            StubServer::drop(),
            StubServer::reply(409, '{}'),
            StubServer::reply(200, self::assignment('admin')),
        );
        $users = $this->client(retry: new RetryPolicy(3, 0.0))->users();

        self::assertSame('admin', $users->assignRole('ann', self::toAssign())->role);

        self::assertCount(3, $this->server->requests());
        $this->assertRequest(2, 'POST', self::USERS . '/ann/roles', self::ROLE);
    }

    /** The API answers 409 the second time, so the caller would see a conflict with itself. */
    #[Test]
    public function addsAUserToATenantOnlyOnce(): void
    {
        $this->server->then(StubServer::drop());
        $users = $this->client(retry: new RetryPolicy(3, 0.0))->users();
        $member = new UserRoleCreate('__role_tenant_association', tenant: 'acme');

        try {
            $users->assignRole('ann', $member);
            self::fail('The lost connection was not reported.');
        } catch (ConnectionException $e) {
            self::assertSame('assign_role_to_user', $e->operation);
        }
        self::assertCount(1, $this->server->requests());
    }

    #[Test]
    public function unassignsARole(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->users()->unassignRole('a|b', self::toUnassign());

        $this->assertSent('DELETE', self::USERS . '/a%7Cb/roles', self::ROLE);
    }

    /** The user can be missing too, so a role that is gone is no success. */
    #[Test]
    public function saysThatARoleIsGoneAlsoAfterAnUnclearFailure(): void
    {
        $this->server->then(
            StubServer::drop(),
            StubServer::reply(404, '{"error_code":"NOT_FOUND","message":"No such role"}'),
        );
        $users = $this->client(retry: new RetryPolicy(3, 0.0))->users();

        $this->expectException(NotFoundException::class);
        $users->unassignRole('ann', self::toUnassign());
    }

    #[Test]
    public function readsTheRolesOfAUserPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::assignment('admin') . ']'),
            StubServer::reply(200, '{"data":[' . self::assignment('editor') . ']}'),
            StubServer::reply(200, '[]'),
        );

        $assignments = $this->permit->users()->getAssignedRoles('a|b');

        $this->assertNothingSent();
        self::assertSame(['admin', 'editor'], self::roles($assignments));
        foreach ([1, 2, 3] as $index => $page) {
            $target = self::ASSIGNMENTS . "?user=a%7Cb&page={$page}&per_page=1000";
            $this->assertRequest($index, 'GET', $target);
        }
    }

    #[Test]
    public function readsTheRolesOfAUserInATenant(): void
    {
        $this->server->then(StubServer::reply(200, '[]'));

        self::assertSame([], self::roles($this->permit->users()->getAssignedRoles('ann', 'a b')));

        $target = self::ASSIGNMENTS . '?user=ann&tenant=a%20b&page=1&per_page=1000';
        $this->assertSent('GET', $target);
    }

    /** Only a request to the API has the scope in its path. */
    #[Test]
    public function readsTheRolesOfAUserFromTheApiAlsoIfFactsGoThroughThePdp(): void
    {
        $empty = StubServer::reply(200, '[]');
        $this->server->then($empty, $empty, $empty);
        $permit = $this->client(factsViaPdp: true);

        self::assertSame([], self::roles($permit->users()->getAssignedRoles('ann')));
        $waiting = $permit->users()->waitForSync(1.0);
        self::assertSame([], self::roles($waiting->getAssignedRoles('ann')));
        $other = $permit->withScope('p2', 'e2')->users();
        self::assertSame([], self::roles($other->getAssignedRoles('ann')));

        $query = '?user=ann&page=1&per_page=1000';
        $this->assertRequest(0, 'GET', self::ASSIGNMENTS . $query);
        $this->assertRequest(1, 'GET', self::ASSIGNMENTS . $query);
        $this->assertRequest(2, 'GET', "/v2/facts/p2/e2/role_assignments{$query}");
        self::assertSame('', $this->header(1, 'X-Wait-Timeout'));
    }

    /** @return iterable<string, array{string, string|NotSet, string}> */
    public static function blankFilters(): iterable
    {
        yield 'no user' => ['', NotSet::Value, 'user is blank.'];
        yield 'a blank user' => [' ', 'acme', 'user is blank.'];
        yield 'no tenant' => ['ann', '', 'tenant is blank.'];
        yield 'a blank tenant' => ['ann', "\u{a0}", 'tenant is blank.'];
    }

    /** Without its filter, the list would hold the roles of every user or in every tenant. */
    #[Test]
    #[DataProvider('blankFilters')]
    public function neverReadsTheRolesOfAllUsers(
        string $user,
        string|NotSet $tenant,
        string $message,
    ): void {
        try {
            $this->permit->users()->getAssignedRoles($user, $tenant);
            self::fail('The filter was not refused.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame($message, $e->getMessage());
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function refusesNullForTheTenantOfAssignedRoles(): void
    {
        try {
            // @phpstan-ignore argument.type (Null has to be refused, because it would list more.)
            $this->permit->users()->getAssignedRoles('ann', null);
            self::fail('Null was not refused.');
        } catch (\TypeError) {
            $this->assertNothingSent();
        }
    }

    #[Test]
    public function changesManyUsers(): void
    {
        $done = StubServer::reply(200, '{}');
        $this->server->then($done, $done, $done);
        $users = $this->permit->users();
        $toSave = [
            new UserCreate('a|b', email: 'a@example.com', roleAssignments: [self::toAssign()]),
            new UserCreate('c'),
        ];
        $saved = '{"operations":[{"key":"a|b","email":"a@example.com","role_assignments":['
            . self::ROLE . ']},{"key":"c"}]}';

        $users->bulkCreate($toSave);
        $users->bulkReplace($toSave);
        $users->bulkDelete(['a|b', 'c']);

        $this->assertRequest(0, 'POST', self::BULK, $saved);
        $this->assertRequest(1, 'PUT', self::BULK, $saved);
        $this->assertRequest(2, 'DELETE', self::BULK, '{"idents":["a|b","c"]}');
    }

    #[Test]
    public function doesNotCreateManyUsersTwice(): void
    {
        $this->server->then(StubServer::reply(503));
        $users = $this->client(retry: new RetryPolicy(3, 0.0))->users();

        try {
            $users->bulkCreate([new UserCreate('ann')]);
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame(['bulk_create_users', 503], [$e->operation, $e->status]);
        }
        self::assertCount(1, $this->server->requests());
    }

    /** An empty list is up to the API, which answers with status 400. */
    #[Test]
    public function reportsThatTheApiRefusesAnEmptyList(): void
    {
        $refusal = StubServer::reply(400, '{"detail":"No operations requested"}');
        $this->server->then($refusal, $refusal, $refusal);
        $users = $this->permit->users();
        $calls = [
            'bulk_create_users' => static fn() => $users->bulkCreate([]),
            'bulk_replace_users' => static fn() => $users->bulkReplace([]),
            'bulk_delete_users' => static fn() => $users->bulkDelete([]),
        ];

        foreach ($calls as $operation => $call) {
            try {
                $call();
                self::fail("{$operation} did not report the error.");
            } catch (ApiException $e) {
                self::assertSame([$operation, 400], [$e->operation, $e->status]);
            }
        }
        $this->assertRequest(0, 'POST', self::BULK, '{"operations":[]}');
        $this->assertRequest(1, 'PUT', self::BULK, '{"operations":[]}');
        $this->assertRequest(2, 'DELETE', self::BULK, '{"idents":[]}');
    }

    #[Test]
    public function refusesAListOfSomethingElse(): void
    {
        $users = $this->permit->users();
        $names = 'users is not a list, because its keys are not 0, 1, 2. Use array_values().';
        $noUser = 'users[1] is a value of the type string, and not a ' . UserCreate::class . '.';
        $ann = new UserCreate('ann');
        $calls = [
            // @phpstan-ignore argument.type (PHP only checks a list at run time.)
            [$names, static fn() => $users->bulkCreate(['ann' => $ann])],
            // @phpstan-ignore argument.type (PHP only checks a list at run time.)
            [$noUser, static fn() => $users->bulkCreate([$ann, 'bob'])],
            // @phpstan-ignore argument.type (PHP only checks a list at run time.)
            [$names, static fn() => $users->bulkReplace(['ann' => $ann])],
            // @phpstan-ignore argument.type (PHP only checks a list at run time.)
            [$noUser, static fn() => $users->bulkReplace([$ann, 'bob'])],
            // @phpstan-ignore argument.type (PHP only checks a list at run time.)
            [$names, static fn() => $users->bulkDelete([1 => 'ann'])],
            [
                'users[0] is a value of the type int, and not a text.',
                // @phpstan-ignore argument.type (PHP only checks a list at run time.)
                static fn() => $users->bulkDelete([7]),
            ],
        ];
        foreach ($calls as [$message, $call]) {
            try {
                $call();
                self::fail("The list was not refused: {$message}");
            } catch (\InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
        $this->assertNothingSent();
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
            'assign_role_to_user' => static fn() => $users->assignRole($key, self::toAssign()),
            'unassign_role_from_user' => static fn() => $users->unassignRole(
                $key,
                self::toUnassign(),
            ),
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
        $assignment = StubServer::reply(201, self::assignment('admin'));
        $this->server->then($user, $user, $user, $assignment, StubServer::reply(204));
        $users = $this->client(factsViaPdp: true)->users()->waitForSync(2.5, SyncPolicy::Fail);

        $users->create(new UserCreate('ann'));
        $users->update('ann', new UserUpdate());
        $users->sync(new UserCreate('ann'));
        $users->assignRole('ann', self::toAssign());
        $users->unassignRole('ann', self::toUnassign());

        $this->assertRequest(0, 'POST', '/facts/users', '{"key":"ann"}');
        $this->assertRequest(1, 'PATCH', '/facts/users/ann', '{}');
        $this->assertRequest(2, 'PUT', '/facts/users/ann', '{"key":"ann"}');
        $this->assertRequest(3, 'POST', '/facts/users/ann/roles', self::ROLE);
        $this->assertRequest(4, 'DELETE', '/facts/users/ann/roles', self::ROLE);
        foreach ([0, 1, 2, 3, 4] as $index) {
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
            'bulk_create_users' => static fn() => $users->bulkCreate([new UserCreate('ann')]),
            'bulk_replace_users' => static fn() => $users->bulkReplace([new UserCreate('ann')]),
            'bulk_delete_users' => static fn() => $users->bulkDelete(['ann']),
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

    /**
     * @param Paged<RoleAssignmentRead> $assignments
     * @return list<string>
     */
    private static function roles(Paged $assignments): array
    {
        $roles = [];
        foreach ($assignments as $assignment) {
            $roles[] = $assignment->role;
        }

        return $roles;
    }

    private static function toAssign(): UserRoleCreate
    {
        return new UserRoleCreate('admin', tenant: 'acme');
    }

    private static function toUnassign(): UserRoleRemove
    {
        return new UserRoleRemove('admin', 'acme');
    }

    private static function user(string $key): string
    {
        return \sprintf(self::USER, $key);
    }

    private static function assignment(string $role): string
    {
        return \sprintf(self::ASSIGNMENT, $role);
    }
}
