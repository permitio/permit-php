<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\CheckUser;
use Permit\Exception\ApiException;
use Permit\Exception\ConflictException;
use Permit\Exception\ConnectionException;
use Permit\Exception\NotFoundException;
use Permit\Filter\RoleAssignmentFilter;
use Permit\Model\MissingUserPolicy;
use Permit\Model\RoleAssignmentCreate;
use Permit\Model\RoleAssignmentDetailedRead;
use Permit\Model\RoleAssignmentRead;
use Permit\Model\RoleAssignmentRemove;
use Permit\RetryPolicy;
use Permit\SyncPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class RoleAssignmentsServiceTest extends ServiceTestCase
{
    private const string ASSIGNMENTS = '/v2/facts/p/e/role_assignments';
    private const string COMMON = '"id":"1","organization_id":"o","project_id":"p",'
        . '"environment_id":"e","created_at":"2026-01-02T03:04:05Z"';
    private const string ASSIGNMENT = '{"user":"%s","role":"editor","tenant":"acme",'
        . '"resource_instance":"document:doc-1","resource_instance_id":"5","user_id":"2",'
        . '"role_id":"3","tenant_id":"4",' . self::COMMON . '}';
    private const string DETAILED = '{"user":{"id":"2","key":"%s"},'
        . '"role":{"id":"3","key":"admin","name":"Admin"},'
        . '"tenant":{"id":"4","key":"acme","name":"Acme"},"resource_instance":null,'
        . self::COMMON . '}';
    private const string IN_TENANT = '{"role":"admin","tenant":"acme","user":"ann"}';
    private const string ON_INSTANCE = '{"resource_instance":"document:doc-1","role":"editor",'
        . '"tenant":"acme","user":"bob"}';

    #[Test]
    public function readsAPageOfTheAssignments(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::assignment('ann') . '],"total_count":7,"page_count":4}',
        ));

        $page = $this->permit->roleAssignments()->list(
            new RoleAssignmentFilter(users: ['ann', 'c&d']),
            page: 2,
            perPage: 5,
            includeTotalCount: true,
        );

        self::assertSame(['ann'], self::users($page));
        self::assertSame([2, 7, 4], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent('GET', self::ASSIGNMENTS
            . '?user=ann&user=c%26d&include_total_count=true&page=2&per_page=5');
    }

    /** @return iterable<string, array{RoleAssignmentFilter, string}> */
    public static function filters(): iterable
    {
        yield 'nothing' => [new RoleAssignmentFilter(), ''];
        yield 'everything' => [
            new RoleAssignmentFilter(
                ['ann', 'bob'],
                ['editor', 'admin'],
                ['acme', 'umbrella'],
                'document',
                'document:doc-1',
            ),
            'user=ann&user=bob&role=editor&role=admin&tenant=acme&tenant=umbrella'
                . '&resource=document&resource_instance=document%3Adoc-1&',
        ];
    }

    #[Test]
    #[DataProvider('filters')]
    public function sendsAFilterToBothLists(RoleAssignmentFilter $filter, string $query): void
    {
        $this->server->then(StubServer::reply(200, '[]'), StubServer::reply(200, '{"data":[]}'));

        $this->permit->roleAssignments()->list($filter);
        $this->permit->roleAssignments()->listDetailed($filter);

        $this->assertRequest(0, 'GET', self::ASSIGNMENTS . "?{$query}page=1");
        $this->assertRequest(1, 'GET', self::ASSIGNMENTS . "/detailed?{$query}page=1");
    }

    /** @return iterable<string, array{array<string, null>}> */
    public static function missingValues(): iterable
    {
        foreach (['users', 'roles', 'tenants', 'resource', 'resourceInstance'] as $name) {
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
            $this->permit->roleAssignments()->list(new RoleAssignmentFilter(...$values));
            self::fail('Null was not refused.');
        } catch (\TypeError) {
            $this->assertNothingSent();
        }
    }

    /** @return iterable<string, array{RoleAssignmentFilter, string}> */
    public static function refusedFilters(): iterable
    {
        $empty = 'is an empty list, which names nothing to look for. Leave it out to get all.';
        yield 'no users' => [new RoleAssignmentFilter(users: []), "users {$empty}"];
        yield 'no roles' => [new RoleAssignmentFilter(roles: []), "roles {$empty}"];
        yield 'no tenants' => [new RoleAssignmentFilter(tenants: []), "tenants {$empty}"];
        yield 'a blank user' => [
            new RoleAssignmentFilter(users: ['ann', '']),
            'users[1] is blank.',
        ];
        yield 'a blank role' => [new RoleAssignmentFilter(roles: [' ']), 'roles[0] is blank.'];
        yield 'a blank tenant' => [new RoleAssignmentFilter(tenants: ['']), 'tenants[0] is blank.'];
        yield 'a blank resource' => [
            new RoleAssignmentFilter(resource: ''),
            'resource is blank. Give a value, or leave it out.',
        ];
        yield 'a blank resource instance' => [
            new RoleAssignmentFilter(resourceInstance: ' '),
            'resourceInstance is blank. Give a value, or leave it out.',
        ];
    }

    #[Test]
    #[DataProvider('refusedFilters')]
    public function refusesAFilterThatNamesNothing(
        RoleAssignmentFilter $filter,
        string $message,
    ): void {
        $assignments = $this->permit->roleAssignments();
        $calls = [
            static fn(): mixed => $assignments->list($filter),
            static fn(): mixed => $assignments->all($filter),
            static fn(): mixed => $assignments->listDetailed($filter),
            static fn(): mixed => $assignments->allDetailed($filter),
        ];
        foreach ($calls as $call) {
            self::assertRefuses($message, $call);
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function readsAllAssignmentsPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::assignment('ann') . ']'),
            StubServer::reply(200, '{"data":[' . self::assignment('bob') . ']}'),
            StubServer::reply(200, '[]'),
        );

        $assignments = $this->permit->roleAssignments()->all(
            new RoleAssignmentFilter(tenants: ['acme']),
        );

        $this->assertNothingSent();
        self::assertSame(['ann', 'bob'], self::users($assignments));
        foreach ([1, 2, 3] as $index => $page) {
            $target = self::ASSIGNMENTS . "?tenant=acme&page={$page}&per_page=1000";
            $this->assertRequest($index, 'GET', $target);
        }
    }

    #[Test]
    public function readsAPageWithDetails(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::detailed('ann') . '],"total_count":1,"page_count":1}',
        ));

        $page = $this->permit->roleAssignments()->listDetailed(page: 3, perPage: 20);

        self::assertCount(1, $page);
        self::assertSame('ann', $page->items[0]->user->key);
        self::assertSame('Admin', $page->items[0]->role->name);
        self::assertSame('Acme', $page->items[0]->tenant->name);
        self::assertNull($page->items[0]->resourceInstance);
        self::assertSame(1, $page->totalCount);
        $this->assertSent('GET', self::ASSIGNMENTS . '/detailed?page=3&per_page=20');
    }

    #[Test]
    public function readsAllAssignmentsWithDetails(): void
    {
        $this->server->then(
            StubServer::reply(200, '{"data":[' . self::detailed('ann') . ']}'),
            StubServer::reply(200, '{"data":[' . self::detailed('bob') . ']}'),
            StubServer::reply(200, '{"data":[]}'),
        );

        $assignments = $this->permit->roleAssignments()->allDetailed();

        self::assertSame(['ann', 'bob'], array_map(
            static fn(RoleAssignmentDetailedRead $assignment): string => $assignment->user->key,
            iterator_to_array($assignments),
        ));
        foreach ([1, 2, 3] as $index => $page) {
            $target = self::ASSIGNMENTS . "/detailed?page={$page}&per_page=1000";
            $this->assertRequest($index, 'GET', $target);
        }
    }

    #[Test]
    public function readsUpToAThousandAssignmentsInARequest(): void
    {
        $empty = StubServer::reply(200, '[]');
        $this->server->then($empty, $empty, $empty);
        $assignments = $this->permit->roleAssignments();

        self::assertSame([], self::users($assignments->all(page: 2, perPage: 999)));
        self::assertSame([], self::users($assignments->all(perPage: 1001)));
        self::assertCount(0, iterator_to_array($assignments->allDetailed(perPage: 1001)));

        $this->assertRequest(0, 'GET', self::ASSIGNMENTS . '?page=2&per_page=999');
        $this->assertRequest(1, 'GET', self::ASSIGNMENTS . '?page=1&per_page=1000');
        $this->assertRequest(2, 'GET', self::ASSIGNMENTS . '/detailed?page=1&per_page=1000');
    }

    #[Test]
    public function assignsARole(): void
    {
        $this->server->then(StubServer::reply(201, self::assignment('bob')));

        $assignment = $this->permit->roleAssignments()->assign(self::toAssign()[1]);

        self::assertSame('editor', $assignment->role);
        self::assertSame('document:doc-1', $assignment->resourceInstance);
        $this->assertSent('POST', self::ASSIGNMENTS, self::ON_INSTANCE);
    }

    /** The API answers 409 while it is still at work on the first request. */
    #[Test]
    public function assignsAgainWhileTheFirstRequestStillRuns(): void
    {
        $this->server->then(
            StubServer::drop(),
            StubServer::reply(409, '{}'),
            StubServer::reply(200, self::assignment('ann')),
        );
        $permit = $this->client(retry: new RetryPolicy(3, 0.0));

        self::assertSame('ann', $permit->roleAssignments()->assign(self::toAssign()[0])->user);

        self::assertCount(3, $this->server->requests());
        $this->assertRequest(2, 'POST', self::ASSIGNMENTS, self::IN_TENANT);
    }

    /** The API answers 409 the second time, so the caller would see a conflict with itself. */
    #[Test]
    public function addsAUserToATenantOnlyOnce(): void
    {
        $this->server->then(StubServer::drop());
        $assignments = $this->client(retry: new RetryPolicy(3, 0.0))->roleAssignments();
        $member = new RoleAssignmentCreate('__role_tenant_association', 'ann', tenant: 'acme');

        try {
            $assignments->assign($member);
            self::fail('The lost connection was not reported.');
        } catch (ConnectionException $e) {
            self::assertSame('assign_role', $e->operation);
        }
        self::assertCount(1, $this->server->requests());
    }

    #[Test]
    public function unassignsARole(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->roleAssignments()->unassign(self::toUnassign()[0]);

        $this->assertSent('DELETE', self::ASSIGNMENTS, self::IN_TENANT);
    }

    /** The user, the role or the tenant can be missing too, so this is no success. */
    #[Test]
    public function saysThatAnAssignmentIsGoneAlsoAfterAnUnclearFailure(): void
    {
        $this->server->then(
            StubServer::drop(),
            StubServer::reply(404, '{"error_code":"NOT_FOUND","message":"No such role"}'),
        );
        $assignments = $this->client(retry: new RetryPolicy(3, 0.0))->roleAssignments();

        $this->expectException(NotFoundException::class);
        $assignments->unassign(self::toUnassign()[0]);
    }

    /** @return iterable<string, array{MissingUserPolicy|string, string}> */
    public static function policies(): iterable
    {
        yield 'fail' => [MissingUserPolicy::Fail, 'fail'];
        yield 'ignore' => [MissingUserPolicy::Ignore, 'ignore'];
        yield 'create' => [MissingUserPolicy::Create, 'create'];
        yield 'one that this version does not know' => ['ask', 'ask'];
    }

    #[Test]
    #[DataProvider('policies')]
    public function assignsManyRoles(MissingUserPolicy|string $policy, string $sent): void
    {
        $this->server->then(StubServer::reply(200, '{"assignments_created":1}'));

        $report = $this->permit->roleAssignments()->bulkAssign(self::toAssign(), $policy);

        self::assertSame(1, $report->assignmentsCreated);
        $this->assertSent(
            'POST',
            self::ASSIGNMENTS . "/bulk?missing_user_policy={$sent}",
            '[' . self::IN_TENANT . ',' . self::ON_INSTANCE . ']',
        );
    }

    #[Test]
    public function failsForAMissingUserIfNobodySaysOtherwise(): void
    {
        $this->server->then(
            StubServer::reply(503),
            StubServer::reply(404, '{"error_code":"NOT_FOUND","message":"No user bob"}'),
        );
        $assignments = $this->client(retry: new RetryPolicy(3, 0.0))->roleAssignments();

        try {
            $assignments->bulkAssign(self::toAssign());
            self::fail('The error was not thrown.');
        } catch (NotFoundException $e) {
            self::assertSame('No user bob', $e->detail);
        }
        foreach ([0, 1] as $index) {
            $this->assertRequest(
                $index,
                'POST',
                self::ASSIGNMENTS . '/bulk?missing_user_policy=fail',
                '[' . self::IN_TENANT . ',' . self::ON_INSTANCE . ']',
            );
        }
    }

    #[Test]
    public function unassignsManyRoles(): void
    {
        $this->server->then(StubServer::reply(200, '{"assignments_removed":1}'));

        $report = $this->permit->roleAssignments()->bulkUnassign(self::toUnassign());

        self::assertSame(1, $report->assignmentsRemoved);
        $this->assertSent(
            'DELETE',
            self::ASSIGNMENTS . '/bulk',
            '[' . self::IN_TENANT . ',' . self::ON_INSTANCE . ']',
        );
    }

    /** An empty list is up to the API, which answers with status 400. */
    #[Test]
    public function reportsThatTheApiRefusesAnEmptyList(): void
    {
        $refusal = StubServer::reply(400, '{"detail":"No operations requested"}');
        $this->server->then($refusal, $refusal);
        $assignments = $this->permit->roleAssignments();
        $calls = [
            'bulk_assign_role' => static fn(): mixed => $assignments->bulkAssign([]),
            'bulk_unassign_role' => static fn(): mixed => $assignments->bulkUnassign([]),
        ];

        foreach ($calls as $operation => $call) {
            try {
                $call();
                self::fail("{$operation} did not report the error.");
            } catch (ApiException $e) {
                self::assertSame([$operation, 400], [$e->operation, $e->status]);
            }
        }
        $this->assertRequest(
            0,
            'POST',
            self::ASSIGNMENTS . '/bulk?missing_user_policy=fail',
            '[]',
        );
        $this->assertRequest(1, 'DELETE', self::ASSIGNMENTS . '/bulk', '[]');
    }

    #[Test]
    public function refusesAListOfSomethingElse(): void
    {
        $assignments = $this->permit->roleAssignments();
        [$create] = self::toAssign();
        [$remove] = self::toUnassign();
        $names = 'assignments is not a list, because its keys are not 0, 1, 2. Use array_values().';
        $isNot = 'assignments[1] is a value of the type %s, and not a %s.';
        $noCreate = \sprintf($isNot, RoleAssignmentRemove::class, RoleAssignmentCreate::class);
        $noRemove = \sprintf($isNot, RoleAssignmentCreate::class, RoleAssignmentRemove::class);

        // @phpstan-ignore argument.type (PHP only checks a list at run time.)
        self::assertRefuses($names, static fn() => $assignments->bulkAssign([1 => $create]));
        // @phpstan-ignore argument.type (PHP only checks a list at run time.)
        self::assertRefuses($names, static fn() => $assignments->bulkUnassign([1 => $remove]));
        // @phpstan-ignore argument.type (PHP only checks a list at run time.)
        self::assertRefuses($noCreate, static fn() => $assignments->bulkAssign([$create, $remove]));
        self::assertRefuses(
            $noRemove,
            // @phpstan-ignore argument.type (PHP only checks a list at run time.)
            static fn() => $assignments->bulkUnassign([$remove, $create]),
        );
        $this->assertNothingSent();
    }

    /** PHP makes this text of a user if the file of the caller has no strict types. */
    #[Test]
    public function refusesAModelInPlaceOfAKey(): void
    {
        $assignments = $this->permit->roleAssignments();
        $user = (string) new CheckUser('ann');
        $remove = new RoleAssignmentRemove('admin', $user, 'acme');
        $create = new RoleAssignmentCreate('admin', $user, tenant: 'acme');
        $message = '%s.user is the text form of a model. Pass the key that the model has.';
        $one = \sprintf($message, 'assignment');
        $second = \sprintf($message, 'assignments[1]');

        self::assertRefuses($one, static fn() => $assignments->assign($create));
        self::assertRefuses($one, static fn() => $assignments->unassign($remove));
        self::assertRefuses($second, static fn() => $assignments->bulkAssign(
            [self::toAssign()[0], $create],
            MissingUserPolicy::Create,
        ));
        self::assertRefuses($second, static fn() => $assignments->bulkUnassign(
            [self::toUnassign()[0], $remove],
        ));
        $this->assertNothingSent();
    }

    #[Test]
    public function waitsForTheSync(): void
    {
        $this->server->then(
            StubServer::reply(200, self::assignment('ann')),
            StubServer::reply(204),
        );
        $assignments = $this->client(factsViaPdp: true)
            ->roleAssignments()
            ->waitForSync(2.5, SyncPolicy::Fail);

        $assignments->assign(self::toAssign()[0]);
        $assignments->unassign(self::toUnassign()[0]);

        $this->assertRequest(0, 'POST', '/facts/role_assignments', self::IN_TENANT);
        $this->assertRequest(1, 'DELETE', '/facts/role_assignments', self::IN_TENANT);
        foreach ([0, 1] as $index) {
            self::assertSame('2.5', $this->header($index, 'X-Wait-Timeout'));
            self::assertSame('fail', $this->header($index, 'X-Timeout-Policy'));
        }
    }

    #[Test]
    public function waitsForNoOtherCall(): void
    {
        $assignments = $this->client(factsViaPdp: true)->roleAssignments()->waitForSync(1.0);
        $calls = [
            'list_role_assignments' => static fn() => $assignments->list(),
            'list_role_assignments_detailed' => static fn() => $assignments->listDetailed(),
            'bulk_assign_role' => static fn() => $assignments->bulkAssign(self::toAssign()),
            'bulk_unassign_role' => static fn() => $assignments->bulkUnassign(self::toUnassign()),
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
            $this->permit->roleAssignments()->assign(self::toAssign()[0]);
            self::fail('The error was not thrown.');
        } catch (ConflictException $e) {
            self::assertSame('Bearer [REDACTED] sent it', $e->detail);
        }
    }

    /** @param \Closure(): mixed $call */
    private static function assertRefuses(string $message, \Closure $call): void
    {
        try {
            $call();
            self::fail("The call was not refused: {$message}");
        } catch (\InvalidArgumentException $e) {
            self::assertSame($message, $e->getMessage());
        }
    }

    /** @return list<RoleAssignmentCreate> */
    private static function toAssign(): array
    {
        return [
            new RoleAssignmentCreate('admin', 'ann', tenant: 'acme'),
            new RoleAssignmentCreate('editor', 'bob', 'document:doc-1', 'acme'),
        ];
    }

    /** @return list<RoleAssignmentRemove> */
    private static function toUnassign(): array
    {
        return [
            new RoleAssignmentRemove('admin', 'ann', 'acme'),
            new RoleAssignmentRemove('editor', 'bob', 'acme', 'document:doc-1'),
        ];
    }

    /**
     * @param iterable<RoleAssignmentRead> $assignments
     * @return list<string>
     */
    private static function users(iterable $assignments): array
    {
        $users = [];
        foreach ($assignments as $assignment) {
            $users[] = $assignment->user;
        }

        return $users;
    }

    private static function assignment(string $user): string
    {
        return \sprintf(self::ASSIGNMENT, $user);
    }

    private static function detailed(string $user): string
    {
        return \sprintf(self::DETAILED, $user);
    }
}
