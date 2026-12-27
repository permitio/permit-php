<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Model\EnvironmentCreate;
use Permit\Model\ProjectCreate;
use Permit\Model\ProjectRead;
use Permit\Model\ProjectUpdate;
use Permit\RetryPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ProjectsServiceTest extends ServiceTestCase
{
    private const string PROJECTS = '/v2/projects';
    private const string PROJECT = '{"key":"%s","id":"1","organization_id":"o","name":"Shop",'
        . '"settings":{"region":"eu"},"created_at":"2026-01-02T03:04:05Z",'
        . '"updated_at":"2026-01-02T03:04:05Z"}';

    #[Test]
    public function readsAPageOfTheProjects(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::project('shop') . ',' . self::project('bank') . ']'),
        );

        $page = $this->permit->projects()->list(page: 2, perPage: 2);

        self::assertSame(['shop', 'bank'], self::keys($page));
        self::assertSame([2, null, null], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent('GET', self::PROJECTS . '?page=2&per_page=2');
    }

    #[Test]
    public function readsAllProjectsPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::project('shop') . ']'),
            StubServer::reply(200, '[' . self::project('bank') . ']'),
            StubServer::reply(200, '[]'),
        );

        $projects = $this->permit->projects()->all();

        $this->assertNothingSent();
        self::assertSame(['shop', 'bank'], self::keys($projects));
        $this->assertRequest(0, 'GET', self::PROJECTS . '?page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::PROJECTS . '?page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::PROJECTS . '?page=3&per_page=100');
    }

    #[Test]
    public function readsAProject(): void
    {
        $this->server->then(StubServer::reply(200, self::project('my shop')));

        $project = $this->permit->projects()->get('my shop');

        self::assertSame('my shop', $project->key);
        self::assertSame(['region' => 'eu'], $project->settings);
        $this->assertSent('GET', self::PROJECTS . '/my%20shop');
    }

    #[Test]
    public function createsAProject(): void
    {
        $this->server->then(StubServer::reply(200, self::project('shop')));

        $project = $this->permit->projects()->create(new ProjectCreate(
            'shop',
            'Shop',
            initialEnvironments: [new EnvironmentCreate('dev', 'Development')],
            settings: ['region' => 'eu'],
        ));

        self::assertSame('shop', $project->key);
        $this->assertSent(
            'POST',
            self::PROJECTS,
            '{"key":"shop","name":"Shop","settings":{"region":"eu"},'
                . '"initial_environments":[{"key":"dev","name":"Development"}]}',
        );
    }

    #[Test]
    public function createsAProjectWithoutEnvironments(): void
    {
        $this->server->then(StubServer::reply(200, self::project('shop')));

        $this->permit->projects()->create(new ProjectCreate(
            'shop',
            'Shop',
            initialEnvironments: [],
        ));

        $this->assertSent(
            'POST',
            self::PROJECTS,
            '{"key":"shop","name":"Shop","initial_environments":[]}',
        );
    }

    #[Test]
    public function doesNotCreateAProjectTwice(): void
    {
        $this->server->then(StubServer::reply(500, '{}'));
        $permit = $this->client(retry: new RetryPolicy(3, 0.0));

        try {
            $permit->projects()->create(new ProjectCreate('shop', 'Shop'));
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame('create_project', $e->operation);
        }
        $this->assertSent('POST', self::PROJECTS, '{"key":"shop","name":"Shop"}');
    }

    #[Test]
    public function clearsTheDescription(): void
    {
        $this->server->then(StubServer::reply(200, self::project('my shop')));

        $changes = new ProjectUpdate(description: null, name: 'Shop');
        $project = $this->permit->projects()->update('my shop', $changes);

        self::assertSame('Shop', $project->name);
        $this->assertSent(
            'PATCH',
            self::PROJECTS . '/my%20shop',
            '{"description":null,"name":"Shop"}',
        );
    }

    #[Test]
    public function deletesAProject(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->projects()->delete('my shop');

        $this->assertSent('DELETE', self::PROJECTS . '/my%20shop');
    }

    #[Test]
    public function findsAProjectDeletedByAnEarlierAttempt(): void
    {
        $gone = StubServer::reply(404, '{"error_code":"NOT_FOUND","message":"No such project"}');
        $this->server->then(StubServer::drop(), $gone, $gone);
        $projects = $this->client(retry: new RetryPolicy(3, 0.0))->projects();

        $projects->delete('shop');
        self::assertCount(2, $this->server->requests());

        $this->expectException(NotFoundException::class);
        $projects->delete('shop');
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedKeys(): iterable
    {
        yield 'a blank key' => [' ', 'proj_id is blank.'];
        yield 'a slash' => ['a/b', 'proj_id has a slash, which this client does not send.'];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyThatIsNoPartOfAPath(string $key, string $message): void
    {
        $projects = $this->permit->projects();
        $calls = [
            'get_project' => static fn() => $projects->get($key),
            'update_project' => static fn() => $projects->update($key, new ProjectUpdate()),
            'delete_project' => static fn() => $projects->delete($key),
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
    public function showsNoCredentialThatAnErrorRepeats(): void
    {
        $this->server->then(StubServer::reply(
            409,
            '{"error_code":"DUPLICATE_ENTITY","message":"Bearer ' . Values::SECRET . ' sent it"}',
        ));

        try {
            $this->permit->projects()->create(new ProjectCreate('shop', 'Shop'));
            self::fail('The error was not thrown.');
        } catch (ConflictException $e) {
            self::assertSame('Bearer [REDACTED] sent it', $e->detail);
        }
        $this->assertSent('POST', self::PROJECTS, '{"key":"shop","name":"Shop"}');
    }

    /**
     * @param iterable<ProjectRead> $projects
     * @return list<string>
     */
    private static function keys(iterable $projects): array
    {
        $keys = [];
        foreach ($projects as $project) {
            $keys[] = $project->key;
        }

        return $keys;
    }

    private static function project(string $key): string
    {
        return \sprintf(self::PROJECT, $key);
    }
}
