<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\NotFoundException;
use Permit\Exception\ServerException;
use Permit\Model\PolicyGuardConditionSet;
use Permit\Model\PolicyGuardRuleCreate;
use Permit\Model\PolicyGuardRuleItem;
use Permit\Model\PolicyGuardRuleRead;
use Permit\Model\PolicyGuardScopeAssociate;
use Permit\Model\PolicyGuardScopeCreate;
use Permit\Model\PolicyGuardScopeDetailCreate;
use Permit\Model\PolicyGuardScopeRead;
use Permit\Model\TaskStatus;
use Permit\RetryPolicy;
use Permit\Service\PolicyGuardsService;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class PolicyGuardsServiceTest extends ServiceTestCase
{
    /** Guards belong to the organization, so the scope of the client is not in the path. */
    private const string SCOPES = '/v2/policy_guards/scopes';
    private const string SCOPE = '{"id":"%s","key":"main","organization_id":"o",'
        . '"policy_guard_scope_details":[{"project_id":"p1"}]}';
    private const string RULE = '{"id":"%s","scope_id":"s","organization_id":"o",'
        . '"resource_key":"document","action_key":"read","is_allowed":true,"role_key":null,'
        . '"user_set":{"key":"staff","attribute":"team","operator":"equals","value":"a"}}';
    private const string DONE = '{"task_id":"t","status":"success","result":{"id":"1",'
        . '"key":"main","organization_id":"o"}}';
    private const string RULE_BODY = '{"resource_key":"document","action_key":"read",'
        . '"is_allowed":true,"role_key":"viewer"}';
    private const string PROJECT_BODY = '{"project_id":"p1"}';

    #[Test]
    public function readsAPageOfTheScopes(): void
    {
        $this->server->then(StubServer::reply(200, '[' . self::scope('1') . ']'));

        $page = $this->permit->policyGuards()->listScopes(page: 2, perPage: 5);

        self::assertSame(['1'], self::ids($page));
        self::assertSame('p1', $page->items[0]->policyGuardScopeDetails[0]->projectId);
        $this->assertSent('GET', self::SCOPES . '?page=2&per_page=5');
    }

    #[Test]
    public function readsAllScopesPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::scope('1') . ']'),
            StubServer::reply(200, '[' . self::scope('2') . ']'),
            StubServer::reply(200, '[]'),
        );

        $scopes = $this->permit->policyGuards()->allScopes();

        $this->assertNothingSent();
        self::assertSame(['1', '2'], self::ids($scopes));
        $this->assertRequest(0, 'GET', self::SCOPES . '?page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::SCOPES . '?page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::SCOPES . '?page=3&per_page=100');
    }

    #[Test]
    public function readsAScope(): void
    {
        $this->server->then(StubServer::reply(200, self::scope('1')));

        self::assertSame('main', $this->permit->policyGuards()->getScope('a|b')->key);
        $this->assertSent('GET', self::SCOPES . '/a%7Cb');
    }

    #[Test]
    public function createsAScope(): void
    {
        $this->server->then(StubServer::reply(200, self::scope('1')));

        $scope = $this->permit->policyGuards()->createScope(
            new PolicyGuardScopeCreate('main', [new PolicyGuardScopeDetailCreate('p1')]),
        );

        self::assertSame('main', $scope->key);
        $this->assertSent(
            'POST',
            self::SCOPES,
            '{"key":"main","policy_guard_scope_details":[{"project_id":"p1"}]}',
        );
    }

    #[Test]
    public function deletesAScope(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->policyGuards()->deleteScope('a b');

        $this->assertSent('DELETE', self::SCOPES . '/a%20b');
    }

    #[Test]
    public function findsAScopeDeletedByAnEarlierAttempt(): void
    {
        $gone = StubServer::reply(404, '{"error_code":"NOT_FOUND","message":"No such scope"}');
        $this->server->then(StubServer::drop(), $gone, $gone);
        $guards = $this->client(retry: new RetryPolicy(3, 0.0))->policyGuards();

        $guards->deleteScope('main');
        self::assertCount(2, $this->server->requests());

        $this->expectException(NotFoundException::class);
        $guards->deleteScope('main');
    }

    #[Test]
    public function addsAProjectToAScope(): void
    {
        $this->server->then(StubServer::reply(200, self::DONE));

        $task = $this->permit->policyGuards()->associateProject(
            'a b',
            new PolicyGuardScopeAssociate('p1'),
            wait: 5.0,
        );

        self::assertSame(TaskStatus::Success, TaskStatus::tryFrom($task->status));
        self::assertSame('main', $task->result?->key);
        $this->assertSent('POST', self::SCOPES . '/a%20b/associate?wait=5', self::PROJECT_BODY);
    }

    #[Test]
    public function removesAProjectFromAScope(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->policyGuards()->disassociateProject(
            'a b',
            new PolicyGuardScopeAssociate('p1'),
        );

        $this->assertSent('DELETE', self::SCOPES . '/a%20b/disassociate', self::PROJECT_BODY);
    }

    #[Test]
    public function readsAPageOfTheRules(): void
    {
        $this->server->then(StubServer::reply(200, '[' . self::rule('1') . ']'));

        $page = $this->permit->policyGuards()->listRules('a b', page: 2, perPage: 5);

        self::assertSame(['1'], self::ids($page));
        self::assertTrue($page->items[0]->isAllowed);
        self::assertNull($page->items[0]->roleKey);
        self::assertSame('staff', $page->items[0]->userSet?->key);
        $this->assertSent('GET', self::SCOPES . '/a%20b/rules?page=2&per_page=5');
    }

    #[Test]
    public function readsAllRulesPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::rule('1') . ',' . self::rule('2') . ']'),
            StubServer::reply(200, '[' . self::rule('3') . ']'),
            StubServer::reply(200, '[]'),
        );

        $rules = $this->permit->policyGuards()->allRules('a b', perPage: 2);

        $this->assertNothingSent();
        self::assertSame(['1', '2', '3'], self::ids($rules));
        $this->assertRequest(0, 'GET', self::SCOPES . '/a%20b/rules?page=1&per_page=2');
        $this->assertRequest(1, 'GET', self::SCOPES . '/a%20b/rules?page=2&per_page=2');
        $this->assertRequest(2, 'GET', self::SCOPES . '/a%20b/rules?page=3&per_page=2');
    }

    #[Test]
    public function createsARule(): void
    {
        $this->server->then(StubServer::reply(200, self::DONE));

        $task = $this->permit->policyGuards()->createRule('a b', self::newRule(), wait: 1.5);

        self::assertSame('t', $task->taskId);
        $this->assertSent('POST', self::SCOPES . '/a%20b/rules?wait=1.5', self::RULE_BODY);
    }

    #[Test]
    public function doesNotCreateARuleTwice(): void
    {
        $this->server->then(StubServer::reply(503, '{}'));
        $permit = $this->client(retry: new RetryPolicy(3, 0.0));

        try {
            $permit->policyGuards()->createRule('main', self::newRule());
            self::fail('The error was not thrown.');
        } catch (ServerException $e) {
            self::assertSame('create_policy_guard_rule', $e->operation);
        }
        $this->assertSent('POST', self::SCOPES . '/main/rules', self::RULE_BODY);
    }

    #[Test]
    public function deletesARule(): void
    {
        $this->server->then(StubServer::reply(204));

        $staff = new PolicyGuardConditionSet('staff', 'team', 'equals', 'a');
        $this->permit->policyGuards()->deleteRule(
            'a b',
            new PolicyGuardRuleItem('document', 'read', userSet: $staff),
        );

        $this->assertSent(
            'DELETE',
            self::SCOPES . '/a%20b/rules',
            '{"resource_key":"document","action_key":"read","user_set":'
                . '{"key":"staff","attribute":"team","operator":"equals","value":"a"}}',
        );
    }

    #[Test]
    public function asksForNoWaitByItself(): void
    {
        $processing = StubServer::reply(200, '{"task_id":"t","status":"processing"}');
        $this->server->then($processing, $processing);
        $guards = $this->permit->policyGuards();

        $task = $guards->associateProject('main', new PolicyGuardScopeAssociate('p1'));
        self::assertSame(TaskStatus::Processing, TaskStatus::tryFrom($task->status));
        self::assertNull($task->result);
        $guards->createRule('main', self::newRule(), wait: 0.0);

        $this->assertRequest(0, 'POST', self::SCOPES . '/main/associate', self::PROJECT_BODY);
        $this->assertRequest(1, 'POST', self::SCOPES . '/main/rules', self::RULE_BODY);
    }

    #[Test]
    public function returnsATaskThatFailed(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"task_id":"t","status":"failure","error":{"id":"e","title":"Failed",'
                . '"error_code":"UNEXPECTED_ERROR","message":"No such project"}}',
        ));

        $task = $this->permit->policyGuards()->associateProject(
            'main',
            new PolicyGuardScopeAssociate('p1'),
            wait: 60.0,
        );

        self::assertSame(TaskStatus::Failure, TaskStatus::tryFrom($task->status));
        self::assertSame('No such project', $task->error?->message);
        $this->assertSent('POST', self::SCOPES . '/main/associate?wait=60', self::PROJECT_BODY);
    }

    #[Test]
    public function addsTheWaitToTheTimeLimit(): void
    {
        $late = StubServer::delayed(0.6, StubServer::reply(200, self::DONE));
        $this->server->then($late, $late);
        $guards = $this->permit->withTimeout(0.3)->policyGuards();

        $project = new PolicyGuardScopeAssociate('p1');
        self::assertSame('t', $guards->associateProject('main', $project, wait: 5.0)->taskId);
        self::assertSame('t', $guards->createRule('main', self::newRule(), wait: 5.0)->taskId);
    }

    /** @return iterable<string, array{float}> */
    public static function refusedWaits(): iterable
    {
        yield 'below 0' => [-0.001];
        yield 'above a minute' => [60.001];
        yield 'no number' => [NAN];
    }

    #[Test]
    #[DataProvider('refusedWaits')]
    public function refusesAWaitThatTheApiDoesNotTake(float $wait): void
    {
        $guards = $this->permit->policyGuards();
        $project = new PolicyGuardScopeAssociate('p1');
        $calls = [
            static fn(): mixed => $guards->associateProject('main', $project, $wait),
            static fn(): mixed => $guards->createRule('main', self::newRule(), $wait),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('The wait was not refused.');
            } catch (\InvalidArgumentException $e) {
                self::assertSame('wait is not between 0 and 60 seconds.', $e->getMessage());
            }
        }
        $this->assertNothingSent();
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedKeys(): iterable
    {
        yield 'a blank key' => [' ', 'policy_guard_scope_id is blank.'];
        yield 'a slash' => [
            'a/b',
            'policy_guard_scope_id has a slash, which this client does not send.',
        ];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyThatIsNoPartOfAPath(string $key, string $message): void
    {
        foreach (self::callsWithAKey($this->permit->policyGuards(), $key) as $operation => $call) {
            try {
                $call();
                self::fail("{$operation} did not refuse the key.");
            } catch (\InvalidArgumentException $e) {
                self::assertSame("{$operation}: {$message}", $e->getMessage());
            }
        }
        $this->assertNothingSent();
    }

    /** @return array<string, \Closure(): mixed> */
    private static function callsWithAKey(PolicyGuardsService $guards, string $key): array
    {
        $project = new PolicyGuardScopeAssociate('p1');
        $rule = new PolicyGuardRuleItem('document', 'read', roleKey: 'viewer');

        return [
            'get_policy_guard_scope' => static fn() => $guards->getScope($key),
            'delete_policy_guard_scope' => static fn() => $guards->deleteScope($key),
            'associate_policy_guard_scope' => static fn() => $guards->associateProject(
                $key,
                $project,
            ),
            'disassociate_policy_guard_scope' => static fn() => $guards->disassociateProject(
                $key,
                $project,
            ),
            'list_policy_guard_rules' => static fn() => $guards->listRules($key),
            'create_policy_guard_rule' => static fn() => $guards->createRule(
                $key,
                self::newRule(),
            ),
            'delete_policy_guard_rule' => static fn() => $guards->deleteRule($key, $rule),
        ];
    }

    private static function newRule(): PolicyGuardRuleCreate
    {
        return new PolicyGuardRuleCreate('document', 'read', isAllowed: true, roleKey: 'viewer');
    }

    /**
     * @param iterable<PolicyGuardRuleRead|PolicyGuardScopeRead> $items
     * @return list<string>
     */
    private static function ids(iterable $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            $ids[] = $item->id;
        }

        return $ids;
    }

    private static function rule(string $id): string
    {
        return \sprintf(self::RULE, $id);
    }

    private static function scope(string $id): string
    {
        return \sprintf(self::SCOPE, $id);
    }
}
