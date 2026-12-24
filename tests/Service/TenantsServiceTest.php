<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Filter\TenantFilter;
use Permit\Filter\TenantUserFilter;
use Permit\Model\TenantCreate;
use Permit\Model\TenantRead;
use Permit\Model\TenantUpdate;
use Permit\Model\UserCreate;
use Permit\Model\UserRead;
use Permit\RetryPolicy;
use Permit\Service\TenantsService;
use Permit\SyncPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TenantsServiceTest extends ServiceTestCase
{
    private const string TENANTS = '/v2/facts/p/e/tenants';
    private const string BULK = '/v2/facts/p/e/bulk/tenants';
    private const string COMMON = '"id":"1","organization_id":"o","project_id":"p",'
        . '"environment_id":"e","created_at":"2026-01-02T03:04:05Z",'
        . '"updated_at":"2026-01-02T03:04:05Z"';

    #[Test]
    public function readsAPageOfTheTenants(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::tenant('acme') . ',' . self::tenant('globex') . '],'
                . '"total_count":7,"page_count":4}',
        ));

        $filter = new TenantFilter(search: 'a&b');
        $page = $this->permit->tenants()->list($filter, page: 2, perPage: 2);

        self::assertSame(['acme', 'globex'], self::keys($page));
        self::assertSame([2, 7, 4], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent('GET', self::TENANTS . '?search=a%26b&page=2&per_page=2');
    }

    #[Test]
    public function asksForTheTotalCount(): void
    {
        $this->server->then(
            StubServer::reply(200, '{"data":[],"total_count":7}'),
            StubServer::reply(200, '[]'),
        );
        $tenants = $this->permit->tenants();

        self::assertSame(7, $tenants->list(includeTotalCount: true)->totalCount);
        self::assertNull($tenants->list()->totalCount);

        $this->assertRequest(0, 'GET', self::TENANTS . '?include_total_count=true&page=1');
        $this->assertRequest(1, 'GET', self::TENANTS . '?page=1');
    }

    /** @return iterable<string, array{TenantFilter, string}> */
    public static function filters(): iterable
    {
        yield 'nothing' => [new TenantFilter(), ''];
        yield 'everything' => [
            new TenantFilter('acme', ['tier' => 'gold', 'seats' => 10]),
            'search=acme&attr_tier=gold&attr_seats=10&',
        ];
        yield 'an empty search' => [new TenantFilter(search: ''), 'search=&'];
        yield 'an attribute that is false' => [
            new TenantFilter(attributes: ['active' => false]),
            'attr_active=false&',
        ];
    }

    #[Test]
    #[DataProvider('filters')]
    public function sendsAFilter(TenantFilter $filter, string $query): void
    {
        $this->server->then(StubServer::reply(200, '[]'));

        $this->permit->tenants()->list($filter);

        $this->assertSent('GET', self::TENANTS . "?{$query}page=1");
    }

    /** @return iterable<string, array{class-string, string}> */
    public static function filterParameters(): iterable
    {
        foreach (['search', 'attributes'] as $name) {
            yield "{$name} of a tenant" => [TenantFilter::class, $name];
        }
        foreach (['search', 'role', 'includeResourceInstanceRoles'] as $name) {
            yield "{$name} of a user" => [TenantUserFilter::class, $name];
        }
    }

    /**
     * Null has to be refused, because a filter without a value lists more.
     *
     * @param class-string $filter
     */
    #[Test]
    #[DataProvider('filterParameters')]
    public function refusesNullInAFilter(string $filter, string $name): void
    {
        $this->expectException(\TypeError::class);

        new $filter(...[$name => null]);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refusedAttributes(): iterable
    {
        yield 'none' => [
            [],
            'attributes is empty, which names nothing to look for. Leave it out to get all.',
        ];
        yield 'one that is null' => [
            ['tier' => null],
            'attributes.tier is a value of the type null, and not a text, a number or a boolean.',
        ];
    }

    /** @param array<string, mixed> $attributes */
    #[Test]
    #[DataProvider('refusedAttributes')]
    public function refusesAttributesThatNameNothing(array $attributes, string $message): void
    {
        $tenants = $this->permit->tenants();
        // @phpstan-ignore argument.type (Null has to be refused, because it would list more.)
        $filter = new TenantFilter(attributes: $attributes);
        foreach ([$tenants->list(...), $tenants->all(...)] as $call) {
            self::assertRefused($message, static fn(): mixed => $call($filter));
        }
        $this->assertNothingSent();
    }

    /** @return iterable<string, array{int, int|null, string}> */
    public static function refusedPages(): iterable
    {
        yield 'page zero' => [0, null, 'page is below 1.'];
        yield 'nothing on a page' => [1, 0, 'perPage is below 1.'];
    }

    #[Test]
    #[DataProvider('refusedPages')]
    public function refusesAPageThatDoesNotExist(int $page, ?int $perPage, string $message): void
    {
        $tenants = $this->permit->tenants();
        $calls = [
            static fn(): mixed => $tenants->list(null, $page, $perPage),
            static fn(): mixed => $tenants->all(null, $page, $perPage),
            static fn(): mixed => $tenants->listTenantUsers('acme', null, $page, $perPage),
            static fn(): mixed => $tenants->allTenantUsers('acme', null, $page, $perPage),
        ];
        foreach ($calls as $call) {
            self::assertRefused($message, $call);
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function readsAllTenantsPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::tenant('acme') . ']'),
            StubServer::reply(200, '{"data":[' . self::tenant('globex') . ']}'),
            StubServer::reply(200, '[]'),
        );

        $tenants = $this->permit->tenants()->all(new TenantFilter(attributes: ['tier' => 'gold']));

        $this->assertNothingSent();
        self::assertSame(['acme', 'globex'], self::keys($tenants));
        $target = self::TENANTS . '?attr_tier=gold&page=%d&per_page=100';
        foreach ([1, 2, 3] as $page) {
            $this->assertRequest($page - 1, 'GET', \sprintf($target, $page));
        }
    }

    #[Test]
    public function readsATenant(): void
    {
        $this->server->then(StubServer::reply(200, self::tenant('a|b')));

        $tenant = $this->permit->tenants()->get('a|b');

        self::assertSame('a|b', $tenant->key);
        $this->assertSent('GET', self::TENANTS . '/a%7Cb');
    }

    #[Test]
    public function createsATenant(): void
    {
        $this->server->then(StubServer::reply(200, self::tenant('acme')));

        $tenant = $this->permit->tenants()->create(
            new TenantCreate('acme', 'Acme', attributes: ['tier' => 'gold']),
        );

        self::assertSame('acme', $tenant->key);
        $this->assertSent(
            'POST',
            self::TENANTS,
            '{"key":"acme","name":"Acme","attributes":{"tier":"gold"}}',
        );
    }

    #[Test]
    public function clearsTheDescription(): void
    {
        $this->server->then(StubServer::reply(200, self::tenant('acme')));

        $update = new TenantUpdate(description: null, name: 'Acme');
        $tenant = $this->permit->tenants()->update('acme', $update);

        self::assertSame('acme', $tenant->key);
        $this->assertSent('PATCH', self::TENANTS . '/acme', '{"description":null,"name":"Acme"}');
    }

    #[Test]
    public function deletesATenant(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->tenants()->delete('acme');

        $this->assertSent('DELETE', self::TENANTS . '/acme');
    }

    #[Test]
    public function findsWhatAnEarlierAttemptDeleted(): void
    {
        $gone = StubServer::reply(404, '{"error_code":"NOT_FOUND","message":"There is none"}');
        $this->server->then(StubServer::drop(), $gone, StubServer::drop(), $gone, $gone);
        $tenants = $this->client(retry: new RetryPolicy(3, 0.0))->tenants();

        $tenants->delete('acme');
        $tenants->removeUser('acme', 'ann');
        self::assertCount(4, $this->server->requests());

        $this->expectException(NotFoundException::class);
        $tenants->delete('acme');
    }

    #[Test]
    public function readsAPageOfTheUsersOfATenant(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::user('ann') . '],"total_count":3,"page_count":3}',
        ));

        $page = $this->permit->tenants()->listTenantUsers(
            'a b',
            new TenantUserFilter('ann', 'editor', true),
            page: 2,
            perPage: 1,
        );

        self::assertSame(['ann'], self::keys($page));
        self::assertSame([2, 3, 3], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent('GET', self::TENANTS . '/a%20b/users?search=ann&role=editor'
            . '&include_resource_instance_roles=true&page=2&per_page=1');
    }

    /** @return iterable<string, array{TenantUserFilter|null, string}> */
    public static function userFilters(): iterable
    {
        yield 'no filter' => [null, ''];
        yield 'nothing' => [new TenantUserFilter(), ''];
        yield 'users without a role' => [new TenantUserFilter(role: ''), 'role=&'];
        yield 'an empty search' => [new TenantUserFilter(search: ''), 'search=&'];
    }

    #[Test]
    #[DataProvider('userFilters')]
    public function sendsAFilterOfUsers(?TenantUserFilter $filter, string $query): void
    {
        $this->server->then(StubServer::reply(200, '{"data":[]}'));

        self::assertCount(0, $this->permit->tenants()->listTenantUsers('acme', $filter));
        $this->assertSent('GET', self::TENANTS . "/acme/users?{$query}page=1");
    }

    #[Test]
    public function readsAllUsersOfATenantPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '{"data":[' . self::user('ann') . ']}'),
            StubServer::reply(200, '{"data":[' . self::user('bob') . ']}'),
            StubServer::reply(200, '{"data":[]}'),
        );

        $users = $this->permit->tenants()->allTenantUsers(
            'acme',
            new TenantUserFilter(role: 'editor'),
            perPage: 1,
        );

        $this->assertNothingSent();
        self::assertSame(['ann', 'bob'], self::keys($users));
        $target = self::TENANTS . '/acme/users?role=editor&page=%d&per_page=1';
        foreach ([1, 2, 3] as $page) {
            $this->assertRequest($page - 1, 'GET', \sprintf($target, $page));
        }
    }

    #[Test]
    public function addsAUser(): void
    {
        $this->server->then(StubServer::reply(200, self::user('ann')));

        $user = $this->permit->tenants()->addUser('a b', new UserCreate('ann', firstName: 'Ann'));

        self::assertSame('ann', $user->key);
        $this->assertSent(
            'POST',
            self::TENANTS . '/a%20b/users',
            '{"key":"ann","first_name":"Ann"}',
        );
    }

    #[Test]
    public function removesAUser(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->tenants()->removeUser('a b', 'c|d');

        $this->assertSent('DELETE', self::TENANTS . '/a%20b/users/c%7Cd');
    }

    #[Test]
    public function createsSeveralTenants(): void
    {
        $this->server->then(StubServer::reply(200, '{}'));

        $this->permit->tenants()->bulkCreate([
            new TenantCreate('acme', 'Acme', attributes: ['tier' => 'gold']),
            new TenantCreate('globex', 'Globex'),
        ]);

        $this->assertSent('POST', self::BULK, '{"operations":['
            . '{"key":"acme","name":"Acme","attributes":{"tier":"gold"}},'
            . '{"key":"globex","name":"Globex"}]}');
    }

    #[Test]
    public function deletesSeveralTenants(): void
    {
        $this->server->then(StubServer::reply(200, '{}'));

        $this->permit->tenants()->bulkDelete(['acme', 'a b']);

        $this->assertSent('DELETE', self::BULK, '{"idents":["acme","a b"]}');
    }

    /** No attempt says which tenants it deleted, so nobody can tell that all of them are gone. */
    #[Test]
    public function saysThatATenantOfABulkDeleteIsMissing(): void
    {
        $this->server->then(
            StubServer::drop(),
            StubServer::reply(404, '{"error_code":"NOT_FOUND","message":"There is none"}'),
        );
        $tenants = $this->client(retry: new RetryPolicy(3, 0.0))->tenants();

        $this->expectException(NotFoundException::class);
        $tenants->bulkDelete(['acme']);
    }

    /** @return iterable<string, array{\Closure(TenantsService): void, string}> */
    public static function refusedLists(): iterable
    {
        $acme = new TenantCreate('acme', 'Acme');
        $isNoList = 'tenants is not a list, because its keys are not 0, 1, 2. Use array_values().';
        yield 'names to create' => [
            // @phpstan-ignore argument.type (PHP cannot type a list.)
            static fn(TenantsService $tenants) => $tenants->bulkCreate(['acme' => $acme]),
            $isNoList,
        ];
        yield 'a key to create' => [
            // @phpstan-ignore argument.type (PHP cannot type a list.)
            static fn(TenantsService $tenants) => $tenants->bulkCreate([$acme, 'globex']),
            'tenants[1] is a value of the type string, and not a ' . TenantCreate::class . '.',
        ];
        yield 'names to delete' => [
            // @phpstan-ignore argument.type (PHP cannot type a list.)
            static fn(TenantsService $tenants) => $tenants->bulkDelete(['a' => 'acme']),
            $isNoList,
        ];
        yield 'null to delete' => [
            // @phpstan-ignore argument.type (PHP cannot type a list.)
            static fn(TenantsService $tenants) => $tenants->bulkDelete(['acme', null]),
            'tenants[1] is a value of the type null, and not a text.',
        ];
    }

    /** @param \Closure(TenantsService): void $call */
    #[Test]
    #[DataProvider('refusedLists')]
    public function refusesAListOfSomethingElse(\Closure $call, string $message): void
    {
        self::assertRefused($message, fn() => $call($this->permit->tenants()));
        $this->assertNothingSent();
    }

    #[Test]
    public function createsNothingTwice(): void
    {
        $error = StubServer::reply(500, '{}');
        $this->server->then($error, $error, $error, $error);
        $tenants = $this->client(retry: new RetryPolicy(3, 0.0))->tenants();
        $calls = [
            'create_tenant' => static fn() => $tenants->create(new TenantCreate('acme', 'Acme')),
            'update_tenant' => static fn() => $tenants->update('acme', new TenantUpdate()),
            'add_user_to_tenant' => static fn() => $tenants->addUser('acme', new UserCreate('ann')),
            'bulk_create_tenants' => static fn() => $tenants->bulkCreate([]),
        ];
        foreach ($calls as $operation => $call) {
            try {
                $call();
                self::fail("The error of {$operation} was not thrown.");
            } catch (ApiException $e) {
                self::assertSame($operation, $e->operation);
            }
        }
        self::assertCount(4, $this->server->requests());
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedKeys(): iterable
    {
        yield 'a blank key' => [' ', 'is blank.'];
        yield 'a slash' => ['a/b', 'has a slash, which this client does not send.'];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyThatIsNoPartOfAPath(string $key, string $message): void
    {
        $tenants = $this->permit->tenants();
        $calls = [
            'get_tenant: tenant_id' => static fn() => $tenants->get($key),
            'update_tenant: tenant_id' => static fn() => $tenants->update($key, new TenantUpdate()),
            'delete_tenant: tenant_id' => static fn() => $tenants->delete($key),
            'list_tenant_users: tenant_id' => static fn() => $tenants->listTenantUsers($key),
            'add_user_to_tenant: tenant_id' => static fn()
                => $tenants->addUser($key, new UserCreate('ann')),
            'delete_tenant_user: tenant_id' => static fn() => $tenants->removeUser($key, 'ann'),
            'delete_tenant_user: user_id' => static fn() => $tenants->removeUser('acme', $key),
        ];
        foreach ($calls as $name => $call) {
            self::assertRefused("{$name} {$message}", $call);
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function waitsForTheSync(): void
    {
        $this->server->then(StubServer::reply(200, self::tenant('acme')));
        $tenants = $this->client(factsViaPdp: true)->tenants();

        $tenants->waitForSync(2.5, SyncPolicy::Fail)->create(new TenantCreate('acme', 'Acme'));

        $this->assertSent('POST', '/facts/tenants', '{"key":"acme","name":"Acme"}');
        self::assertSame('2.5', $this->header(0, 'X-Wait-Timeout'));
        self::assertSame('fail', $this->header(0, 'X-Timeout-Policy'));
    }

    #[Test]
    public function waitsForNoOtherCall(): void
    {
        $tenants = $this->client(factsViaPdp: true)->tenants()->waitForSync(1.0);
        $calls = [
            'list_tenants' => static fn() => $tenants->list(),
            'get_tenant' => static fn() => $tenants->get('acme'),
            'update_tenant' => static fn() => $tenants->update('acme', new TenantUpdate()),
            'delete_tenant' => static fn() => $tenants->delete('acme'),
            'list_tenant_users' => static fn() => $tenants->listTenantUsers('acme'),
            'add_user_to_tenant' => static fn() => $tenants->addUser('acme', new UserCreate('ann')),
            'delete_tenant_user' => static fn() => $tenants->removeUser('acme', 'ann'),
            'bulk_create_tenants' => static fn() => $tenants->bulkCreate([]),
            'bulk_delete_tenants' => static fn() => $tenants->bulkDelete([]),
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
            $this->permit->tenants()->bulkCreate([new TenantCreate('acme', 'Acme')]);
            self::fail('The error was not thrown.');
        } catch (ConflictException $e) {
            self::assertSame('Bearer [REDACTED] sent it', $e->detail);
        }
        $this->assertSent('POST', self::BULK, '{"operations":[{"key":"acme","name":"Acme"}]}');
    }

    /** @param \Closure(): mixed $call */
    private static function assertRefused(string $message, \Closure $call): void
    {
        try {
            $call();
            self::fail("The call was not refused with: {$message}");
        } catch (\InvalidArgumentException $e) {
            self::assertSame($message, $e->getMessage());
        }
    }

    /**
     * @param iterable<TenantRead|UserRead> $items
     * @return list<string>
     */
    private static function keys(iterable $items): array
    {
        $keys = [];
        foreach ($items as $item) {
            $keys[] = $item->key;
        }

        return $keys;
    }

    private static function tenant(string $key): string
    {
        return "{\"key\":\"{$key}\",\"name\":\"The name\","
            . '"last_action_at":"2026-01-02T03:04:05Z",' . self::COMMON . '}';
    }

    private static function user(string $key): string
    {
        return "{\"key\":\"{$key}\"," . self::COMMON . '}';
    }
}
