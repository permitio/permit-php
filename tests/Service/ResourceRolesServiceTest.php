<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Exception\NotFoundException;
use Permit\Exception\UnexpectedResponseException;
use Permit\Model\DerivedRoleBlockEdit;
use Permit\Model\DerivedRoleRuleCreate;
use Permit\Model\DerivedRoleRuleDelete;
use Permit\Model\ResourceRoleCreate;
use Permit\Model\ResourceRoleRead;
use Permit\Model\ResourceRoleUpdate;
use Permit\Model\RoleDerivationSettings;
use Permit\RetryPolicy;
use Permit\Service\ResourceRolesService;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ResourceRolesServiceTest extends ServiceTestCase
{
    private const string ROLES = '/v2/schema/p/e/resources/a%20b/roles';
    private const string ROLE = '{"key":"%s","name":"Editor","id":"1","resource":"a b",'
        . '"resource_id":"2","organization_id":"o","project_id":"p","environment_id":"e",'
        . '"created_at":"2026-01-02T03:04:05","updated_at":"2026-01-02T03:04:05Z"}';
    private const string RULE = '{"role":"owner","on_resource":"folder",'
        . '"linked_by_relation":"parent"}';

    #[Test]
    public function readsAPageOfTheRoles(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '[' . self::role('editor') . ',' . self::role('viewer') . ']',
        ));

        $page = $this->permit->resourceRoles()->list('a b', page: 2, perPage: 2);

        self::assertSame(['editor', 'viewer'], self::keys($page));
        $this->assertSent('GET', self::ROLES . '?page=2&per_page=2');
    }

    #[Test]
    public function readsAllRolesPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::role('editor') . ']'),
            StubServer::reply(200, '[' . self::role('viewer') . ']'),
            StubServer::reply(200, '[]'),
        );

        $roles = $this->permit->resourceRoles()->all('a b');

        $this->assertNothingSent();
        self::assertSame(['editor', 'viewer'], self::keys($roles));
        $this->assertRequest(0, 'GET', self::ROLES . '?page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::ROLES . '?page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::ROLES . '?page=3&per_page=100');
    }

    #[Test]
    public function refusesABlankResourceBeforeTheLoop(): void
    {
        try {
            $this->permit->resourceRoles()->all(' ');
            self::fail('The key was not refused.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame('list_resource_roles: resource_id is blank.', $e->getMessage());
        }
    }

    #[Test]
    public function readsARole(): void
    {
        $this->server->then(StubServer::reply(200, self::role('c d')));

        self::assertSame('c d', $this->permit->resourceRoles()->get('a b', 'c d')->key);
        $this->assertSent('GET', self::ROLES . '/c%20d');
    }

    #[Test]
    public function createsARole(): void
    {
        $this->server->then(StubServer::reply(200, self::role('editor')));

        $role = $this->permit->resourceRoles()->create(
            'a b',
            new ResourceRoleCreate('editor', 'Editor', permissions: ['read']),
        );

        self::assertSame('editor', $role->key);
        $this->assertSent(
            'POST',
            self::ROLES,
            '{"key":"editor","name":"Editor","permissions":["read"]}',
        );
    }

    #[Test]
    public function addsARuleWithSettings(): void
    {
        $this->server->then(StubServer::reply(200, self::role('c d')));

        $rule = new DerivedRoleRuleCreate(
            'owner',
            'folder',
            'parent',
            new RoleDerivationSettings(noDirectRolesOnObject: true),
        );
        $role = $this->permit->resourceRoles()->update(
            'a b',
            'c d',
            new ResourceRoleUpdate(grantedTo: new DerivedRoleBlockEdit(usersWithRole: [$rule])),
        );

        self::assertSame('c d', $role->key);
        $this->assertSent(
            'PATCH',
            self::ROLES . '/c%20d',
            '{"granted_to":{"users_with_role":[{"role":"owner","on_resource":"folder",'
                . '"linked_by_relation":"parent","when":{"no_direct_roles_on_object":true}}]}}',
        );
    }

    #[Test]
    public function deletesARole(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->resourceRoles()->delete('a b', 'c d');

        $this->assertSent('DELETE', self::ROLES . '/c%20d');
    }

    /**
     * @return iterable<string, array{
     *     string,
     *     \Closure(ResourceRolesService): list<ResourceRoleRead>,
     * }>
     */
    public static function relatives(): iterable
    {
        yield 'ancestors' => [
            'ancestors',
            static fn(ResourceRolesService $roles) => $roles->ancestors('a b', 'c d'),
        ];
        yield 'descendants' => [
            'descendants',
            static fn(ResourceRolesService $roles) => $roles->descendants('a b', 'c d'),
        ];
    }

    /** @param \Closure(ResourceRolesService): list<ResourceRoleRead> $read */
    #[Test]
    #[DataProvider('relatives')]
    public function readsTheRolesOfAListAndOfAPage(string $path, \Closure $read): void
    {
        $list = '[' . self::role('editor') . ',' . self::role('viewer') . ']';
        $this->server->then(
            StubServer::reply(200, "{\"roles\":{$list}}"),
            StubServer::reply(200, "{\"roles\":{\"data\":{$list},\"total_count\":2}}"),
        );

        self::assertSame(['editor', 'viewer'], self::keys($read($this->permit->resourceRoles())));
        self::assertSame(['editor', 'viewer'], self::keys($read($this->permit->resourceRoles())));
        $this->assertRequest(0, 'GET', self::ROLES . "/c%20d/{$path}");
        $this->assertRequest(1, 'GET', self::ROLES . "/c%20d/{$path}");
    }

    /** @param \Closure(ResourceRolesService): list<ResourceRoleRead> $read */
    #[Test]
    #[DataProvider('relatives')]
    public function takesNoOtherReplyForAnEmptyList(string $path, \Closure $read): void
    {
        $this->server->then(StubServer::reply(200, '{"data":[]}'));

        try {
            $read($this->permit->resourceRoles());
            self::fail('The reply was not refused.');
        } catch (UnexpectedResponseException $e) {
            self::assertSame("get_resource_role_{$path}", $e->operation);
            self::assertStringContainsString('reply.roles is missing', $e->getMessage());
        }
    }

    #[Test]
    public function addsAndRemovesPermissions(): void
    {
        $role = StubServer::reply(200, self::role('c d'));
        $this->server->then($role, $role);
        $roles = $this->permit->resourceRoles();

        self::assertSame('c d', $roles->assignPermissions('a b', 'c d', ['read'])->key);
        self::assertSame('c d', $roles->removePermissions('a b', 'c d', ['read'])->key);

        $permissions = '{"permissions":["read"]}';
        $this->assertRequest(0, 'POST', self::ROLES . '/c%20d/permissions', $permissions);
        $this->assertRequest(1, 'DELETE', self::ROLES . '/c%20d/permissions', $permissions);
    }

    /** @return iterable<string, array{array<array-key, mixed>, string}> */
    public static function refusedPermissions(): iterable
    {
        yield 'names' => [
            ['read' => 'read'],
            'permissions is not a list, because its keys are not 0, 1, 2. Use array_values().',
        ];
        yield 'null' => [
            ['read', null],
            'permissions[1] is a value of the type null, and not a text.',
        ];
    }

    /** @param array<array-key, mixed> $permissions */
    #[Test]
    #[DataProvider('refusedPermissions')]
    public function refusesPermissionsThatAreNoTexts(array $permissions, string $message): void
    {
        $roles = $this->permit->resourceRoles();
        $calls = [
            // @phpstan-ignore argument.type (PHP takes any array, so the method has to look.)
            static fn() => $roles->assignPermissions('document', 'editor', $permissions),
            // @phpstan-ignore argument.type (PHP takes any array, so the method has to look.)
            static fn() => $roles->removePermissions('document', 'editor', $permissions),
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
            $permit->resourceRoles()->assignPermissions('document', 'editor', ['read']);
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame('assign_permissions_to_resource_role', $e->operation);
        }
        self::assertCount(1, $this->server->requests());
    }

    #[Test]
    public function createsARoleDerivation(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"role":"owner","on_resource":"folder","linked_by_relation":"parent","role_id":"1",'
                . '"resource_id":"2","relation_id":"3"}',
        ));

        $rule = $this->permit->resourceRoles()->createRoleDerivation(
            'a b',
            'c d',
            new DerivedRoleRuleCreate('owner', 'folder', 'parent'),
        );

        self::assertSame('3', $rule->relationId);
        $this->assertSent('POST', self::ROLES . '/c%20d/implicit_grants', self::RULE);
    }

    #[Test]
    public function deletesARoleDerivation(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->resourceRoles()->deleteRoleDerivation(
            'a b',
            'c d',
            new DerivedRoleRuleDelete('owner', 'folder', 'parent'),
        );

        $this->assertSent('DELETE', self::ROLES . '/c%20d/implicit_grants', self::RULE);
    }

    /** The resource or the role can be what is missing, so the derivation may still be there. */
    #[Test]
    public function doesNotTakeAMissingRoleForADeletedDerivation(): void
    {
        $this->server->then(
            StubServer::drop(),
            StubServer::reply(404, '{"error_code":"NOT_FOUND","message":"No such role"}'),
        );
        $roles = $this->client(retry: new RetryPolicy(3, 0.0))->resourceRoles();

        $this->expectException(NotFoundException::class);
        $roles->deleteRoleDerivation(
            'document',
            'editor',
            new DerivedRoleRuleDelete('owner', 'folder', 'parent'),
        );
    }

    #[Test]
    public function replacesTheConditionsOfTheDerivations(): void
    {
        $this->server->then(StubServer::reply(200, '{"no_direct_roles_on_object":true}'));

        $conditions = $this->permit->resourceRoles()->updateRoleDerivationConditions(
            'a b',
            'c d',
            new RoleDerivationSettings(noDirectRolesOnObject: true),
        );

        self::assertTrue($conditions->noDirectRolesOnObject);
        $this->assertSent(
            'PUT',
            self::ROLES . '/c%20d/implicit_grants/conditions',
            '{"no_direct_roles_on_object":true}',
        );
    }

    /**
     * @param iterable<ResourceRoleRead> $roles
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
