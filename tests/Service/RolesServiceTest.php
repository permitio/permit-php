<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Exception\UnexpectedResponseException;
use Permit\Filter\RoleFilter;
use Permit\Model\RoleCreate;
use Permit\Model\RoleCreateBulk;
use Permit\Model\RoleRead;
use Permit\Model\RoleUpdate;
use Permit\RetryPolicy;
use Permit\Service\RolesService;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class RolesServiceTest extends ServiceTestCase
{
    private const string ROLES = '/v2/schema/p/e/roles';
    private const string ROLE = '{"key":"%s","name":"Editor","id":"1","organization_id":"o",'
        . '"project_id":"p","environment_id":"e","created_at":"2026-01-02T03:04:05",'
        . '"updated_at":"2026-01-02T03:04:05Z"}';

    #[Test]
    public function readsAPageOfTheRoles(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::role('admin') . ',' . self::role('editor') . '],"total_count":7,'
                . '"page_count":4}',
        ));

        $page = $this->permit->roles()->list(
            new RoleFilter(search: 'a&b'),
            page: 2,
            perPage: 2,
            includeTotalCount: true,
        );

        self::assertSame(['admin', 'editor'], self::keys($page));
        self::assertSame([2, 7, 4], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent(
            'GET',
            self::ROLES . '?search=a%26b&include_total_count=true&page=2&per_page=2',
        );
    }

    #[Test]
    public function asksForNoCountByItself(): void
    {
        $this->server->then(StubServer::reply(200, '[]'));

        self::assertNull($this->permit->roles()->list()->totalCount);
        $this->assertSent('GET', self::ROLES . '?page=1');
    }

    /** @return iterable<string, array{RoleFilter, string}> */
    public static function filters(): iterable
    {
        yield 'nothing' => [new RoleFilter(), ''];
        yield 'everything' => [
            new RoleFilter('ed', ['tier name' => 'a&b', 'seats' => 10]),
            'search=ed&attr_tier%20name=a%26b&attr_seats=10&',
        ];
        yield 'values that are no text' => [
            new RoleFilter(attributes: ['active' => true, 'ratio' => 1.0, '12' => 'x']),
            'attr_active=true&attr_ratio=1.0&attr_12=x&',
        ];
        yield 'an attribute with an empty text' => [
            new RoleFilter(attributes: ['tier' => '']),
            'attr_tier=&',
        ];
        yield 'an empty search' => [new RoleFilter(search: ''), 'search=&'];
    }

    #[Test]
    #[DataProvider('filters')]
    public function sendsAFilter(RoleFilter $filter, string $query): void
    {
        $this->server->then(StubServer::reply(200, '[]'));

        $this->permit->roles()->list($filter);

        $this->assertSent('GET', self::ROLES . "?{$query}page=1");
    }

    /** @return iterable<string, array{array<string, null>}> */
    public static function missingValues(): iterable
    {
        foreach (['search', 'attributes'] as $name) {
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
            $this->permit->roles()->list(new RoleFilter(...$values));
            self::fail('Null was not refused.');
        } catch (\TypeError) {
            $this->assertNothingSent();
        }
    }

    /** @return iterable<string, array{array<array-key, mixed>, string}> */
    public static function refusedAttributes(): iterable
    {
        yield 'none' => [
            [],
            'attributes is empty, which names nothing to look for. Leave it out to get all.',
        ];
        yield 'a blank name' => [[' ' => 'gold'], 'The name of an attribute is blank.'];
        yield 'null' => [
            ['tier' => null],
            'attributes.tier is a value of the type null, and not a text, a number or a boolean.',
        ];
        yield 'a list' => [
            ['tier' => ['gold']],
            'attributes.tier is a value of the type array, and not a text, a number or a boolean.',
        ];
    }

    /** @param array<array-key, mixed> $attributes */
    #[Test]
    #[DataProvider('refusedAttributes')]
    public function refusesAttributesThatFilterNothing(array $attributes, string $message): void
    {
        // @phpstan-ignore argument.type (PHP takes any array, so the filter has to look into it.)
        $filter = new RoleFilter(attributes: $attributes);
        $roles = $this->permit->roles();
        foreach ([$roles->list(...), $roles->all(...)] as $call) {
            try {
                $call($filter);
                self::fail('The attributes were not refused.');
            } catch (\InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function readsAllRolesPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::role('admin') . ',' . self::role('editor') . ']'),
            StubServer::reply(200, '{"data":[' . self::role('viewer') . ']}'),
            StubServer::reply(200, '{"data":[]}'),
        );

        $roles = $this->permit->roles()->all(new RoleFilter(attributes: ['tier' => 'gold']));

        $this->assertNothingSent();
        self::assertSame(['admin', 'editor', 'viewer'], self::keys($roles));
        $this->assertRequest(0, 'GET', self::ROLES . '?attr_tier=gold&page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::ROLES . '?attr_tier=gold&page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::ROLES . '?attr_tier=gold&page=3&per_page=100');
    }

    #[Test]
    public function readsARole(): void
    {
        $this->server->then(StubServer::reply(200, self::role('a b')));

        self::assertSame('a b', $this->permit->roles()->get('a b')->key);
        $this->assertSent('GET', self::ROLES . '/a%20b');
    }

    #[Test]
    public function createsARole(): void
    {
        $this->server->then(StubServer::reply(200, self::role('editor')));

        $role = $this->permit->roles()->create(
            new RoleCreate('editor', 'Editor', permissions: ['document:read']),
        );

        self::assertSame('editor', $role->key);
        $this->assertSent(
            'POST',
            self::ROLES,
            '{"key":"editor","name":"Editor","permissions":["document:read"]}',
        );
    }

    #[Test]
    public function changesOnlyWhatAnUpdateHas(): void
    {
        $this->server->then(StubServer::reply(200, self::role('a b')));

        $update = new RoleUpdate(description: null, permissions: []);
        $role = $this->permit->roles()->update('a b', $update);

        self::assertSame('Editor', $role->name);
        $this->assertSent(
            'PATCH',
            self::ROLES . '/a%20b',
            '{"description":null,"permissions":[]}',
        );
    }

    #[Test]
    public function deletesARole(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->roles()->delete('a b');

        $this->assertSent('DELETE', self::ROLES . '/a%20b');
    }

    /** @return iterable<string, array{string, \Closure(RolesService): list<RoleRead>}> */
    public static function relatives(): iterable
    {
        yield 'ancestors' => [
            'ancestors',
            static fn(RolesService $roles) => $roles->ancestors('a b'),
        ];
        yield 'descendants' => [
            'descendants',
            static fn(RolesService $roles) => $roles->descendants('a b'),
        ];
    }

    /** @param \Closure(RolesService): list<RoleRead> $read */
    #[Test]
    #[DataProvider('relatives')]
    public function readsTheRolesOfAListAndOfAPage(string $path, \Closure $read): void
    {
        $list = '[' . self::role('admin') . ',' . self::role('viewer') . ']';
        $this->server->then(
            StubServer::reply(200, "{\"roles\":{$list}}"),
            StubServer::reply(200, "{\"roles\":{\"data\":{$list},\"total_count\":2}}"),
        );

        self::assertSame(['admin', 'viewer'], self::keys($read($this->permit->roles())));
        self::assertSame(['admin', 'viewer'], self::keys($read($this->permit->roles())));
        $this->assertRequest(0, 'GET', self::ROLES . "/a%20b/{$path}");
        $this->assertRequest(1, 'GET', self::ROLES . "/a%20b/{$path}");
    }

    /** @param \Closure(RolesService): list<RoleRead> $read */
    #[Test]
    #[DataProvider('relatives')]
    public function takesNoOtherReplyForAnEmptyList(string $path, \Closure $read): void
    {
        $this->server->then(StubServer::reply(200, '{"data":[]}'));

        try {
            $read($this->permit->roles());
            self::fail('The reply was not refused.');
        } catch (UnexpectedResponseException $e) {
            self::assertSame("get_role_{$path}", $e->operation);
            self::assertStringContainsString('reply.roles is missing', $e->getMessage());
        }
    }

    #[Test]
    public function addsAndRemovesPermissions(): void
    {
        $role = StubServer::reply(200, self::role('a b'));
        $this->server->then($role, $role);
        $roles = $this->permit->roles();

        self::assertSame('a b', $roles->assignPermissions('a b', ['document:read'])->key);
        self::assertSame('a b', $roles->removePermissions('a b', ['document:read'])->key);

        $permissions = '{"permissions":["document:read"]}';
        $this->assertRequest(0, 'POST', self::ROLES . '/a%20b/permissions', $permissions);
        $this->assertRequest(1, 'DELETE', self::ROLES . '/a%20b/permissions', $permissions);
    }

    /** @return iterable<string, array{array<array-key, mixed>, string}> */
    public static function refusedPermissions(): iterable
    {
        yield 'names' => [
            ['read' => 'document:read'],
            'permissions is not a list, because its keys are not 0, 1, 2. Use array_values().',
        ];
        yield 'null' => [
            ['document:read', null],
            'permissions[1] is a value of the type null, and not a text.',
        ];
        yield 'invalid UTF-8' => [["\xff"], 'body.permissions[0] is not valid UTF-8.'];
    }

    /** @param array<array-key, mixed> $permissions */
    #[Test]
    #[DataProvider('refusedPermissions')]
    public function refusesPermissionsThatAreNoTexts(array $permissions, string $message): void
    {
        $roles = $this->permit->roles();
        $calls = [
            // @phpstan-ignore argument.type (PHP takes any array, so the method has to look.)
            static fn() => $roles->assignPermissions('editor', $permissions),
            // @phpstan-ignore argument.type (PHP takes any array, so the method has to look.)
            static fn() => $roles->removePermissions('editor', $permissions),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('The permissions were not refused.');
            } catch (\InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function doesNotAddPermissionsTwice(): void
    {
        $this->server->then(StubServer::reply(500, '{}'));
        $permit = $this->client(retry: new RetryPolicy(3, 0.0));

        try {
            $permit->roles()->assignPermissions('editor', ['document:read']);
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame('assign_permissions_to_role', $e->operation);
        }
        self::assertCount(1, $this->server->requests());
    }

    #[Test]
    public function createsOrReplacesSeveralRoles(): void
    {
        $this->server->then(
            StubServer::reply(500, '{}'),
            StubServer::reply(200, '{"created":["document#editor"],"updated":["admin"]}'),
        );

        $result = $this->client(retry: new RetryPolicy(1, 0.0))->roles()->bulkReplace([
            new RoleCreateBulk('editor', 'Editor', resource: 'document'),
            new RoleCreateBulk('admin', 'Admin'),
        ]);

        self::assertSame(['document#editor'], $result->created);
        self::assertSame(['admin'], $result->updated);
        $this->assertRequest(
            1,
            'PUT',
            '/v2/schema/p/e/bulk/roles',
            '{"operations":[{"key":"editor","name":"Editor","resource":"document"},'
                . '{"key":"admin","name":"Admin"}]}',
        );
    }

    /** @return iterable<string, array{array<array-key, mixed>, string}> */
    public static function refusedRoles(): iterable
    {
        yield 'names' => [
            ['editor' => new RoleCreateBulk('editor', 'Editor')],
            'roles is not a list, because its keys are not 0, 1, 2. Use array_values().',
        ];
        yield 'a role for a create' => [
            [new RoleCreate('editor', 'Editor')],
            'roles[0] is a value of the type Permit\Model\RoleCreate, and not a '
                . 'Permit\Model\RoleCreateBulk.',
        ];
    }

    /** @param array<array-key, mixed> $roles */
    #[Test]
    #[DataProvider('refusedRoles')]
    public function refusesAListOfSomethingElse(array $roles, string $message): void
    {
        try {
            // @phpstan-ignore argument.type (PHP takes any array, so the method has to look.)
            $this->permit->roles()->bulkReplace($roles);
            self::fail('The list was not refused.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame($message, $e->getMessage());
        }
        $this->assertNothingSent();
    }

    /**
     * @param iterable<RoleRead> $roles
     * @return list<string>
     */
    private static function keys(iterable $roles): array
    {
        $keys = [];
        foreach ($roles as $role) {
            $keys[] = $role->key;
        }

        return $keys;
    }

    private static function role(string $key): string
    {
        return \sprintf(self::ROLE, $key);
    }
}
