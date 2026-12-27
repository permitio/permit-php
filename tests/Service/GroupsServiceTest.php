<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Exception\NotFoundException;
use Permit\Filter\GroupFilter;
use Permit\Model\GroupAddRole;
use Permit\Model\GroupAssignment;
use Permit\Model\GroupAssignUser;
use Permit\Model\GroupCreate;
use Permit\Model\GroupRead;
use Permit\Model\GroupRoleRead;
use Permit\Model\GroupUserRead;
use Permit\RetryPolicy;
use Permit\Service\GroupsService;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class GroupsServiceTest extends ServiceTestCase
{
    private const string GROUPS = '/v2/schema/p/e/groups';
    private const string GROUP = '{"group_instance_key":"%s","group_resource_type_key":"team",'
        . '"group_tenant":"acme","id":"1"}';
    private const string WITH_MEMBERS = '{"group_instance_key":"support",'
        . '"group_resource_type_key":"team","group_tenant":"acme",'
        . '"assigned_roles":["document:budget#editor"],"users":["2"]}';
    private const string USER = '{"id":"2","key":"%s"}';
    private const string ROLE = '{"key":"%s","resource":{"id":"3","key":"document"},'
        . '"resource_instance":{"id":"4","key":"budget"}}';
    private const string EDITOR = '{"role":"editor","resource_instance":"budget",'
        . '"resource":"document","tenant":"acme"}';

    #[Test]
    public function readsAPageOfTheGroups(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::group('sales') . ',' . self::group('support') . '],'
                . '"total_count":7,"page_count":4}',
        ));

        $page = $this->permit->groups()->list(new GroupFilter(tenant: 'a&b'), page: 2, perPage: 2);

        self::assertSame(['sales', 'support'], self::keys($page));
        self::assertSame([2, 7, 4], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent('GET', self::GROUPS . '/direct?tenant=a%26b&page=2&per_page=2');
    }

    /** @return iterable<string, array{GroupFilter|null, string}> */
    public static function filters(): iterable
    {
        yield 'no filter' => [null, ''];
        yield 'nothing' => [new GroupFilter(), ''];
        yield 'everything' => [
            new GroupFilter('acme', 'team', 'sup'),
            'tenant=acme&resource=team&search=sup&',
        ];
    }

    #[Test]
    #[DataProvider('filters')]
    public function sendsAFilter(?GroupFilter $filter, string $query): void
    {
        $this->server->then(StubServer::reply(200, '{"data":[]}'));

        self::assertCount(0, $this->permit->groups()->list($filter));

        $this->assertSent('GET', self::GROUPS . "/direct?{$query}page=1");
    }

    /** @return iterable<string, array{array<string, null>}> */
    public static function missingValues(): iterable
    {
        foreach (['tenant', 'resource', 'search'] as $name) {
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
            $this->permit->groups()->list(new GroupFilter(...$values));
            self::fail('Null was not refused.');
        } catch (\TypeError) {
            $this->assertNothingSent();
        }
    }

    /** @return iterable<string, array{GroupFilter, string}> */
    public static function refusedFilters(): iterable
    {
        $blank = 'is blank. Give a value, or leave it out.';
        yield 'an empty tenant' => [new GroupFilter(tenant: ''), "tenant {$blank}"];
        yield 'a blank resource type' => [new GroupFilter(resource: ' '), "resource {$blank}"];
        yield 'an empty search' => [new GroupFilter(search: ''), "search {$blank}"];
        yield 'invalid UTF-8' => [new GroupFilter(tenant: "\xff"), 'tenant is not valid UTF-8.'];
    }

    #[Test]
    #[DataProvider('refusedFilters')]
    public function refusesAFilterThatNamesNothing(GroupFilter $filter, string $message): void
    {
        $groups = $this->permit->groups();
        $calls = [
            static fn(): mixed => $groups->list($filter),
            static fn(): mixed => $groups->all($filter),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('The filter was not refused.');
            } catch (\InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function readsAllGroupsPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '{"data":[' . self::group('sales') . ']}'),
            StubServer::reply(200, '{"data":[' . self::group('support') . ']}'),
            StubServer::reply(200, '{"data":[]}'),
        );

        $groups = $this->permit->groups()->all(new GroupFilter(resource: 'team'));

        $this->assertNothingSent();
        self::assertSame(['sales', 'support'], self::keys($groups));
        $path = self::GROUPS . '/direct?resource=team';
        $this->assertRequest(0, 'GET', "{$path}&page=1&per_page=100");
        $this->assertRequest(1, 'GET', "{$path}&page=2&per_page=100");
        $this->assertRequest(2, 'GET', "{$path}&page=3&per_page=100");
    }

    #[Test]
    public function readsAGroup(): void
    {
        $this->server->then(StubServer::reply(200, self::group('my support')));

        $group = $this->permit->groups()->get('team:my support');

        self::assertSame('my support', $group->groupInstanceKey);
        self::assertSame('team', $group->groupResourceTypeKey);
        $this->assertSent('GET', self::GROUPS . '/direct/team%3Amy%20support');
    }

    #[Test]
    public function createsAGroup(): void
    {
        $this->server->then(StubServer::reply(200, self::WITH_MEMBERS));

        $group = $this->permit->groups()->create(
            new GroupCreate('support', 'acme', groupResourceTypeKey: 'team'),
        );

        self::assertSame('support', $group->groupInstanceKey);
        $this->assertSent(
            'POST',
            self::GROUPS,
            '{"group_instance_key":"support","group_tenant":"acme",'
                . '"group_resource_type_key":"team"}',
        );
    }

    #[Test]
    public function deletesAGroup(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->groups()->delete('team:support');

        $this->assertSent('DELETE', self::GROUPS . '/team%3Asupport');
    }

    /** The method takes the user first, and the path has the group first. */
    #[Test]
    public function assignsAUserToAGroup(): void
    {
        $this->server->then(StubServer::reply(200, self::WITH_MEMBERS));

        $group = $this->permit->groups()->assignUserToGroup(
            'ann@example.com',
            'support',
            new GroupAssignUser('acme'),
        );

        self::assertSame(['2'], $group->users);
        $this->assertSent(
            'PUT',
            self::GROUPS . '/support/users/ann%40example.com',
            '{"tenant":"acme"}',
        );
    }

    #[Test]
    public function removesAUserFromAGroup(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->groups()->removeUserFromGroup(
            'ann@example.com',
            'support',
            new GroupAssignUser('acme'),
        );

        $this->assertSent(
            'DELETE',
            self::GROUPS . '/support/users/ann%40example.com',
            '{"tenant":"acme"}',
        );
    }

    #[Test]
    public function assignsARoleToAGroupAgainAfterAnUnclearFailure(): void
    {
        $this->server->then(
            StubServer::reply(503),
            StubServer::drop(),
            StubServer::reply(200, self::WITH_MEMBERS),
        );

        $group = $this->client(retry: new RetryPolicy(3, 0.0))
            ->groups()
            ->assignRoleToGroup('support', self::editor());

        self::assertSame(['document:budget#editor'], $group->assignedRoles);
        self::assertCount(3, $this->server->requests());
        $this->assertRequest(2, 'POST', self::GROUPS . '/support/roles', self::EDITOR);
    }

    #[Test]
    public function removesARoleFromAGroup(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->groups()->removeRoleFromGroup('support', self::editor());

        $this->assertSent('DELETE', self::GROUPS . '/support/roles', self::EDITOR);
    }

    #[Test]
    public function joinsAGroup(): void
    {
        $this->server->then(StubServer::reply(200, self::WITH_MEMBERS));

        $group = $this->permit->groups()->joinGroup('team:support', new GroupAssignment('sales'));

        self::assertSame('support', $group->groupInstanceKey);
        $this->assertSent(
            'PUT',
            self::GROUPS . '/team%3Asupport/assign_group',
            '{"group_instance_key":"sales"}',
        );
    }

    /** The API refuses a group that has joined already, so a second request would mislead. */
    #[Test]
    public function doesNotJoinAGroupTwice(): void
    {
        $this->server->then(StubServer::reply(503));
        $groups = $this->client(retry: new RetryPolicy(3, 0.0))->groups();

        try {
            $groups->joinGroup('support', new GroupAssignment('sales'));
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame(503, $e->status);
        }
        self::assertCount(1, $this->server->requests());
    }

    #[Test]
    public function leavesAGroup(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->groups()->leaveGroup('support', new GroupAssignment('sales'));

        $this->assertSent(
            'DELETE',
            self::GROUPS . '/support/assign_group',
            '{"group_instance_key":"sales"}',
        );
    }

    /**
     * A 404 can also mean that the user, the role or the other group does not exist, so it is an
     * error after an unclear failure too.
     *
     * @return iterable<string, array{\Closure(GroupsService): void}>
     */
    public static function removals(): iterable
    {
        yield 'a user' => [static fn(GroupsService $groups) => $groups->removeUserFromGroup(
            'ann',
            'support',
            new GroupAssignUser('acme'),
        )];
        yield 'a role' => [static fn(GroupsService $groups) => $groups->removeRoleFromGroup(
            'support',
            self::editor(),
        )];
        yield 'a group' => [static fn(GroupsService $groups) => $groups->leaveGroup(
            'support',
            new GroupAssignment('sales'),
        )];
    }

    /** @param \Closure(GroupsService): void $remove */
    #[Test]
    #[DataProvider('removals')]
    public function reportsWhatARemovalDoesNotFind(\Closure $remove): void
    {
        $this->server->then(
            StubServer::drop(),
            StubServer::reply(404, '{"error_code":"NOT_FOUND"}'),
        );

        $this->expectException(NotFoundException::class);
        $remove($this->client(retry: new RetryPolicy(3, 0.0))->groups());
    }

    #[Test]
    public function findsAGroupDeletedByAnEarlierAttempt(): void
    {
        $this->server->then(
            StubServer::drop(),
            StubServer::reply(404, '{"error_code":"NOT_FOUND"}'),
            StubServer::reply(404, '{"error_code":"NOT_FOUND"}'),
        );
        $groups = $this->client(retry: new RetryPolicy(3, 0.0))->groups();

        $groups->delete('support');
        self::assertCount(2, $this->server->requests());

        $this->expectException(NotFoundException::class);
        $groups->delete('support');
    }

    /**
     * @return iterable<string, array{
     *     \Closure(GroupsService): iterable<GroupRead|GroupRoleRead|GroupUserRead>,
     *     \Closure(GroupsService): iterable<GroupRead|GroupRoleRead|GroupUserRead>,
     *     string,
     *     string,
     * }>
     */
    public static function listsOfAGroup(): iterable
    {
        yield 'users' => [
            static fn(GroupsService $groups) => $groups->listUsers('a b', 2, 5),
            static fn(GroupsService $groups) => $groups->allUsers('a b'),
            'users',
            self::USER,
        ];
        yield 'roles' => [
            static fn(GroupsService $groups) => $groups->listRoles('a b', 2, 5),
            static fn(GroupsService $groups) => $groups->allRoles('a b'),
            'roles',
            self::ROLE,
        ];
        yield 'children' => [
            static fn(GroupsService $groups) => $groups->listChildren('a b', 2, 5),
            static fn(GroupsService $groups) => $groups->allChildren('a b'),
            'children',
            self::GROUP,
        ];
        yield 'parents' => [
            static fn(GroupsService $groups) => $groups->listParents('a b', 2, 5),
            static fn(GroupsService $groups) => $groups->allParents('a b'),
            'parents',
            self::GROUP,
        ];
    }

    /**
     * @param \Closure(GroupsService): iterable<GroupRead|GroupRoleRead|GroupUserRead> $list
     * @param \Closure(GroupsService): iterable<GroupRead|GroupRoleRead|GroupUserRead> $all
     */
    #[Test]
    #[DataProvider('listsOfAGroup')]
    public function readsAListOfAGroup(
        \Closure $list,
        \Closure $all,
        string $path,
        string $item,
    ): void {
        $this->server->then(
            StubServer::reply(200, '{"data":[' . \sprintf($item, 'one') . ']}'),
            StubServer::reply(200, '{"data":[' . \sprintf($item, 'one') . ']}'),
            StubServer::reply(200, '{"data":[' . \sprintf($item, 'two') . ']}'),
            StubServer::reply(200, '{"data":[]}'),
        );

        self::assertSame(['one'], self::keys($list($this->permit->groups())));
        self::assertSame(['one', 'two'], self::keys($all($this->permit->groups())));

        $target = self::GROUPS . "/a%20b/{$path}";
        $this->assertRequest(0, 'GET', "{$target}?page=2&per_page=5");
        $this->assertRequest(1, 'GET', "{$target}?page=1&per_page=100");
        $this->assertRequest(2, 'GET', "{$target}?page=2&per_page=100");
        $this->assertRequest(3, 'GET', "{$target}?page=3&per_page=100");
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedKeys(): iterable
    {
        yield 'a blank key' => [' ', 'is blank.'];
        yield 'a slash' => ['a/b', 'has a slash, which this client does not send.'];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyThatIsNoPartOfAPath(string $key, string $problem): void
    {
        $groups = $this->permit->groups();
        $tenant = new GroupAssignUser('acme');
        $other = new GroupAssignment('sales');
        $calls = [
            'get_direct_group' => static fn() => $groups->get($key),
            'delete_group' => static fn() => $groups->delete($key),
            'assign_user_to_group' => static fn() => $groups->assignUserToGroup(
                'ann',
                $key,
                $tenant,
            ),
            'remove_user_from_group' => static fn() => $groups->removeUserFromGroup(
                'ann',
                $key,
                $tenant,
            ),
            'assign_role_to_group' => static fn() => $groups->assignRoleToGroup(
                $key,
                self::editor(),
            ),
            'remove_role_from_group' => static fn() => $groups->removeRoleFromGroup(
                $key,
                self::editor(),
            ),
            'assign_group_to_group' => static fn() => $groups->joinGroup($key, $other),
            'remove_group_from_group' => static fn() => $groups->leaveGroup($key, $other),
            'list_group_users' => static fn() => $groups->listUsers($key),
            'list_group_roles' => static fn() => $groups->listRoles($key),
            'list_group_children' => static fn() => $groups->listChildren($key),
            'list_group_parents' => static fn() => $groups->listParents($key),
        ];
        foreach ($calls as $operation => $call) {
            try {
                $call();
                self::fail("{$operation} did not refuse the key.");
            } catch (\InvalidArgumentException $e) {
                self::assertSame(
                    "{$operation}: group_instance_key {$problem}",
                    $e->getMessage(),
                );
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function refusesABlankUser(): void
    {
        $groups = $this->permit->groups();
        $tenant = new GroupAssignUser('acme');
        $calls = [
            static fn(): mixed => $groups->assignUserToGroup('', 'support', $tenant),
            static fn() => $groups->removeUserFromGroup('', 'support', $tenant),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('The user was not refused.');
            } catch (\InvalidArgumentException $e) {
                self::assertStringEndsWith(': user_id is blank.', $e->getMessage());
            }
        }
        $this->assertNothingSent();
    }

    /**
     * @param iterable<GroupRead|GroupRoleRead|GroupUserRead> $items
     * @return list<string>
     */
    private static function keys(iterable $items): array
    {
        $keys = [];
        foreach ($items as $item) {
            $keys[] = $item instanceof GroupRead ? $item->groupInstanceKey : $item->key;
        }

        return $keys;
    }

    private static function group(string $key): string
    {
        return \sprintf(self::GROUP, $key);
    }

    private static function editor(): GroupAddRole
    {
        return new GroupAddRole(
            role: 'editor',
            resourceInstance: 'budget',
            resource: 'document',
            tenant: 'acme',
        );
    }
}
