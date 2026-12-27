<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ForbiddenException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Model\EnvironmentCopy;
use Permit\Model\EnvironmentCopyConflictStrategy;
use Permit\Model\EnvironmentCopyTarget;
use Permit\Model\EnvironmentCreate;
use Permit\Model\EnvironmentRead;
use Permit\Model\EnvironmentUpdate;
use Permit\Model\TaskStatus;
use Permit\RetryPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class EnvironmentsServiceTest extends ServiceTestCase
{
    private const string ENVIRONMENTS = '/v2/projects/my%20shop/envs';
    private const string DEV = self::ENVIRONMENTS . '/my%20dev';
    private const string RESULT = self::DEV . '/copy/async/t%201/result';
    private const string FIELDS = '"key":"%s","id":"1","organization_id":"o","project_id":"p1",'
        . '"name":"Staging","created_at":"2026-01-02T03:04:05Z",'
        . '"updated_at":"2026-01-02T03:04:05Z"';
    private const string COPY = '{"conflict_strategy":"overwrite",'
        . '"target_env":{"existing":"staging"}}';

    #[Test]
    public function readsAPageOfTheEnvironments(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '[' . self::environment('dev') . ',' . self::environment('staging') . ']',
        ));

        $page = $this->permit->environments()->list('my shop', page: 2, perPage: 2);

        self::assertSame(['dev', 'staging'], self::keys($page));
        self::assertSame([2, null, null], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent('GET', self::ENVIRONMENTS . '?page=2&per_page=2');
    }

    #[Test]
    public function readsAllEnvironmentsPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::environment('dev') . ']'),
            StubServer::reply(200, '[' . self::environment('staging') . ']'),
            StubServer::reply(200, '[]'),
        );

        $environments = $this->permit->environments()->all('my shop');

        $this->assertNothingSent();
        self::assertSame(['dev', 'staging'], self::keys($environments));
        $this->assertRequest(0, 'GET', self::ENVIRONMENTS . '?page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::ENVIRONMENTS . '?page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::ENVIRONMENTS . '?page=3&per_page=100');
    }

    #[Test]
    public function readsAnEnvironment(): void
    {
        $this->server->then(StubServer::reply(200, self::environment('my dev')));

        $environment = $this->permit->environments()->get('my shop', 'my dev');

        self::assertSame('my dev', $environment->key);
        $this->assertSent('GET', self::DEV);
    }

    #[Test]
    public function createsAnEnvironment(): void
    {
        $this->server->then(StubServer::reply(200, self::environment('staging')));

        $environment = $this->permit->environments()->create(
            'my shop',
            new EnvironmentCreate('staging', 'Staging', settings: ['region' => 'eu']),
        );

        self::assertSame('staging', $environment->key);
        $this->assertSent(
            'POST',
            self::ENVIRONMENTS,
            '{"key":"staging","name":"Staging","settings":{"region":"eu"}}',
        );
    }

    #[Test]
    public function clearsTheDescription(): void
    {
        $this->server->then(StubServer::reply(200, self::environment('my dev')));

        $changes = new EnvironmentUpdate(description: null, name: 'Staging');
        $environment = $this->permit->environments()->update('my shop', 'my dev', $changes);

        self::assertSame('Staging', $environment->name);
        $this->assertSent('PATCH', self::DEV, '{"description":null,"name":"Staging"}');
    }

    #[Test]
    public function deletesAnEnvironment(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->environments()->delete('my shop', 'my dev');

        $this->assertSent('DELETE', self::DEV);
    }

    #[Test]
    public function findsAnEnvironmentDeletedByAnEarlierAttempt(): void
    {
        $gone = StubServer::reply(404, '{"error_code":"NOT_FOUND","message":"No such env"}');
        $this->server->then(StubServer::drop(), $gone, $gone);
        $environments = $this->client(retry: new RetryPolicy(3, 0.0))->environments();

        $environments->delete('my shop', 'my dev');
        self::assertCount(2, $this->server->requests());

        $this->expectException(NotFoundException::class);
        $environments->delete('my shop', 'my dev');
    }

    #[Test]
    public function readsTheStatisticsWithoutTheKeyOfThePdp(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{' . self::fields('my dev') . ',"pdp_configs":[{"id":"c1","organization_id":"o",'
                . '"project_id":"p1","environment_id":"1","client_secret":"' . Values::SECRET
                . '"}],"stats":{"mau":7,"policies":1,"resources":2,"roles":3,"tenants":4,'
                . '"users":5,"has_decision_logs":true}}',
        ));

        $environment = $this->permit->environments()->stats('my shop', 'my dev');

        self::assertSame(7, $environment->stats->mau);
        self::assertSame('c1', $environment->pdpConfigs[0]->id ?? null);
        foreach (Values::forms($environment) as $form => $text) {
            self::assertStringNotContainsString(Values::SECRET, $text, $form);
        }
        $this->assertSent('GET', self::DEV . '/stats');
    }

    #[Test]
    public function copiesAnEnvironment(): void
    {
        $this->server->then(StubServer::reply(201, self::environment('staging')));

        $copied = $this->permit->environments()->copy('my shop', 'my dev', self::copy());

        self::assertSame('staging', $copied->key);
        $this->assertSent('POST', self::DEV . '/copy', self::COPY);
    }

    #[Test]
    public function copiesIntoANewEnvironment(): void
    {
        $this->server->then(StubServer::reply(201, self::environment('staging')));

        $this->permit->environments()->copy('my shop', 'my dev', new EnvironmentCopy(
            new EnvironmentCopyTarget(newEnvironment: new EnvironmentCreate('staging', 'Staging')),
        ));

        $this->assertSent(
            'POST',
            self::DEV . '/copy',
            '{"target_env":{"new":{"key":"staging","name":"Staging"}}}',
        );
    }

    #[Test]
    public function doesNotCopyTwice(): void
    {
        $this->server->then(StubServer::reply(500, '{}'), StubServer::drop());
        $environments = $this->client(retry: new RetryPolicy(3, 0.0))->environments();
        $calls = [
            'copy_environment' => static fn() => $environments->copy(
                'my shop',
                'my dev',
                self::copy(),
            ),
            'copy_environment_async' => static fn() => $environments->startCopy(
                'my shop',
                'my dev',
                self::copy(),
            ),
        ];

        foreach ($calls as $operation => $call) {
            try {
                $call();
                self::fail("{$operation} did not throw the error.");
            } catch (PermitException $e) {
                self::assertSame($operation, $e->operation);
            }
        }
        self::assertCount(2, $this->server->requests());
    }

    #[Test]
    public function readsACopyUntilItEnds(): void
    {
        $this->server->then(
            StubServer::reply(202, self::task('processing')),
            StubServer::reply(200, self::task('processing')),
            StubServer::reply(200, self::task('success', result: self::environment('staging'))),
        );
        $environments = $this->permit->environments();

        $task = $environments->startCopy('my shop', 'my dev', self::copy());
        while ($task->status === TaskStatus::Processing->value) {
            self::assertNull($task->result);
            $task = $environments->getCopyResult('my shop', 'my dev', $task->taskId, wait: 20);
        }

        self::assertSame(TaskStatus::Success->value, $task->status);
        self::assertSame('staging', $task->result?->key);
        $this->assertRequest(0, 'POST', self::DEV . '/copy/async', self::COPY);
        $this->assertRequest(1, 'GET', self::RESULT . '?wait=20');
        $this->assertRequest(2, 'GET', self::RESULT . '?wait=20');
    }

    #[Test]
    public function readsWhyACopyFailed(): void
    {
        $this->server->then(StubServer::reply(200, self::task(
            'failure',
            error: '{"id":"x","title":"Conflict","error_code":"DUPLICATE_ENTITY",'
                . '"message":"The role exists"}',
        )));

        $task = $this->permit->environments()->getCopyResult('my shop', 'my dev', 't 1');

        self::assertSame(TaskStatus::Failure->value, $task->status);
        self::assertNull($task->result);
        self::assertSame('The role exists', $task->error?->message);
        $this->assertSent('GET', self::RESULT);
    }

    /** @return iterable<string, array{float, string}> */
    public static function waits(): iterable
    {
        yield 'none' => [0.0, '0'];
        yield 'a part of a second' => [0.25, '0.25'];
        yield 'a minute' => [60.0, '60'];
    }

    #[Test]
    #[DataProvider('waits')]
    public function sendsTheWaitInSeconds(float $wait, string $sent): void
    {
        $this->server->then(
            StubServer::reply(202, self::task('processing')),
            StubServer::reply(200, self::task('processing')),
        );
        $environments = $this->permit->environments();

        $environments->startCopy('my shop', 'my dev', self::copy(), $wait);
        $environments->getCopyResult('my shop', 'my dev', 't 1', $wait);

        $this->assertRequest(0, 'POST', self::DEV . "/copy/async?wait={$sent}", self::COPY);
        $this->assertRequest(1, 'GET', self::RESULT . "?wait={$sent}");
    }

    #[Test]
    public function addsTheWaitToTheTimeLimit(): void
    {
        $this->server->then(
            StubServer::delayed(0.6, StubServer::reply(202, self::task('processing'))),
            StubServer::delayed(0.6, StubServer::reply(200, self::task('success'))),
        );
        $environments = $this->permit->withTimeout(0.3)->environments();

        $task = $environments->startCopy('my shop', 'my dev', self::copy(), wait: 20);
        self::assertSame(TaskStatus::Processing->value, $task->status);

        $task = $environments->getCopyResult('my shop', 'my dev', 't 1', wait: 20);
        self::assertSame(TaskStatus::Success->value, $task->status);
    }

    /** @return iterable<string, array{float}> */
    public static function refusedWaits(): iterable
    {
        yield 'below zero' => [-0.001];
        yield 'above a minute' => [60.001];
        yield 'without an end' => [INF];
        yield 'no number' => [NAN];
    }

    #[Test]
    #[DataProvider('refusedWaits')]
    public function refusesAWaitThatTheApiDoesNotOffer(float $wait): void
    {
        $environments = $this->permit->environments();
        $calls = [
            static fn() => $environments->startCopy('my shop', 'my dev', self::copy(), $wait),
            static fn() => $environments->getCopyResult('my shop', 'my dev', 't 1', $wait),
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

    /** @return iterable<string, array{string, string, string}> */
    public static function refusedKeys(): iterable
    {
        yield 'a blank project' => [' ', 'dev', 'proj_id is blank.'];
        yield 'a blank environment' => ['shop', '', 'env_id is blank.'];
        yield 'a slash' => ['shop', 'a/b', 'env_id has a slash, which this client does not send.'];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyThatIsNoPartOfAPath(
        string $project,
        string $environment,
        string $message,
    ): void {
        $environments = $this->permit->environments();
        $calls = [
            'get_environment' => static fn() => $environments->get($project, $environment),
            'update_environment' => static fn() => $environments->update(
                $project,
                $environment,
                new EnvironmentUpdate(),
            ),
            'delete_environment' => static fn() => $environments->delete($project, $environment),
            'stats_environments' => static fn() => $environments->stats($project, $environment),
            'copy_environment' => static fn() => $environments->copy(
                $project,
                $environment,
                self::copy(),
            ),
            'copy_environment_async' => static fn() => $environments->startCopy(
                $project,
                $environment,
                self::copy(),
            ),
            'get_copy_environment_async_result' => static fn() => $environments->getCopyResult(
                $project,
                $environment,
                't 1',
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
    public function refusesABlankProjectOfAList(): void
    {
        $environments = $this->permit->environments();
        $calls = [
            'list_environments' => static fn(): mixed => $environments->list(' '),
            'list_environments, all pages' => static fn(): mixed => $environments->all(' '),
            'create_environment' => static fn(): mixed => $environments->create(
                ' ',
                new EnvironmentCreate('staging', 'Staging'),
            ),
        ];
        foreach ($calls as $name => $call) {
            try {
                $call();
                self::fail("{$name}: the project was not refused.");
            } catch (\InvalidArgumentException $e) {
                self::assertStringEndsWith(': proj_id is blank.', $e->getMessage());
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function showsNoCredentialThatAnErrorRepeats(): void
    {
        $this->server->then(StubServer::reply(
            403,
            '{"error_code":"FORBIDDEN_ACCESS","message":"Bearer ' . Values::SECRET . ' sent it"}',
        ));

        try {
            $this->permit->environments()->stats('my shop', 'my dev');
            self::fail('The error was not thrown.');
        } catch (ForbiddenException $e) {
            self::assertSame('Bearer [REDACTED] sent it', $e->detail);
        }
        $this->assertSent('GET', self::DEV . '/stats');
    }

    private static function copy(): EnvironmentCopy
    {
        return new EnvironmentCopy(
            new EnvironmentCopyTarget(existing: 'staging'),
            conflictStrategy: EnvironmentCopyConflictStrategy::Overwrite,
        );
    }

    /**
     * @param iterable<EnvironmentRead> $environments
     * @return list<string>
     */
    private static function keys(iterable $environments): array
    {
        $keys = [];
        foreach ($environments as $environment) {
            $keys[] = $environment->key;
        }

        return $keys;
    }

    private static function environment(string $key): string
    {
        return '{' . self::fields($key) . '}';
    }

    private static function fields(string $key): string
    {
        return \sprintf(self::FIELDS, $key);
    }

    private static function task(
        string $status,
        string $result = 'null',
        string $error = 'null',
    ): string {
        return "{\"task_id\":\"t 1\",\"status\":\"{$status}\",\"result\":{$result},"
            . "\"error\":{$error}}";
    }
}
