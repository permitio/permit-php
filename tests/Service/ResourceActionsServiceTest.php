<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Filter\ResourceActionFilter;
use Permit\Model\ResourceActionCreate;
use Permit\Model\ResourceActionRead;
use Permit\Model\ResourceActionUpdate;
use Permit\RetryPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ResourceActionsServiceTest extends ServiceTestCase
{
    private const string ACTIONS = '/v2/schema/p/e/resources/a%20b/actions';
    private const string ACTION = '{"key":"%s","name":"Read","permission_name":"a b:read",'
        . '"resource_id":"2","id":"1","organization_id":"o","project_id":"p","environment_id":"e",'
        . '"created_at":"2026-01-02T03:04:05","updated_at":"2026-01-02T03:04:05Z"}';

    #[Test]
    public function readsAPageOfTheActions(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '[' . self::action('read') . ',' . self::action('write') . ']',
        ));

        $page = $this->permit->resourceActions()->list('a b', page: 2, perPage: 2);

        self::assertSame(['read', 'write'], self::keys($page));
        self::assertSame(2, $page->page);
        $this->assertSent('GET', self::ACTIONS . '?page=2&per_page=2');
    }

    /** @return iterable<string, array{ResourceActionFilter, string}> */
    public static function filters(): iterable
    {
        yield 'nothing' => [new ResourceActionFilter(), ''];
        yield 'two attributes' => [
            new ResourceActionFilter(['risk' => 'high', 'level' => 3]),
            'attr_risk=high&attr_level=3&',
        ];
    }

    #[Test]
    #[DataProvider('filters')]
    public function sendsAFilter(ResourceActionFilter $filter, string $query): void
    {
        $this->server->then(StubServer::reply(200, '[]'));

        $this->permit->resourceActions()->list('a b', $filter);

        $this->assertSent('GET', self::ACTIONS . "?{$query}page=1");
    }

    #[Test]
    public function refusesNullInAFilter(): void
    {
        try {
            // @phpstan-ignore argument.type (Null has to be refused, because it would list more.)
            $this->permit->resourceActions()->list('a b', new ResourceActionFilter(null));
            self::fail('Null was not refused.');
        } catch (\TypeError) {
            $this->assertNothingSent();
        }
    }

    #[Test]
    public function refusesAFilterWithNoAttribute(): void
    {
        $actions = $this->permit->resourceActions();
        foreach ([$actions->list(...), $actions->all(...)] as $call) {
            try {
                $call('a b', new ResourceActionFilter([]));
                self::fail('The filter was not refused.');
            } catch (\InvalidArgumentException $e) {
                self::assertSame(
                    'attributes is empty, which names nothing to look for. '
                        . 'Leave it out to get all.',
                    $e->getMessage(),
                );
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function readsAllActionsPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::action('read') . ']'),
            StubServer::reply(200, '[' . self::action('write') . ']'),
            StubServer::reply(200, '[]'),
        );

        $actions = $this->permit->resourceActions()->all(
            'a b',
            new ResourceActionFilter(['risk' => 'high']),
        );

        $this->assertNothingSent();
        self::assertSame(['read', 'write'], self::keys($actions));
        $this->assertRequest(0, 'GET', self::ACTIONS . '?attr_risk=high&page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::ACTIONS . '?attr_risk=high&page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::ACTIONS . '?attr_risk=high&page=3&per_page=100');
    }

    #[Test]
    public function readsAnAction(): void
    {
        $this->server->then(StubServer::reply(200, self::action('read:all?')));

        $action = $this->permit->resourceActions()->get('a b', 'read:all?');

        self::assertSame('read:all?', $action->key);
        self::assertSame('a b:read', $action->permissionName);
        $this->assertSent('GET', self::ACTIONS . '/read%3Aall%3F');
    }

    #[Test]
    public function createsAnAction(): void
    {
        $this->server->then(StubServer::reply(200, self::action('read')));

        $action = $this->permit->resourceActions()->create(
            'a b',
            new ResourceActionCreate('read', 'Read', attributes: ['risk' => 'low']),
        );

        self::assertSame('read', $action->key);
        $this->assertSent(
            'POST',
            self::ACTIONS,
            '{"key":"read","name":"Read","attributes":{"risk":"low"}}',
        );
    }

    #[Test]
    public function doesNotCreateAnActionTwice(): void
    {
        $this->server->then(StubServer::reply(500, '{}'));
        $permit = $this->client(retry: new RetryPolicy(3, 0.0));

        try {
            $permit->resourceActions()->create('a b', new ResourceActionCreate('read', 'Read'));
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame('create_resource_action', $e->operation);
        }
        $this->assertSent('POST', self::ACTIONS, '{"key":"read","name":"Read"}');
    }

    #[Test]
    public function clearsTheAttributes(): void
    {
        $this->server->then(StubServer::reply(200, self::action('read')));

        $action = $this->permit->resourceActions()->update(
            'a b',
            'c d',
            new ResourceActionUpdate(attributes: null, name: 'Read'),
        );

        self::assertSame('read', $action->key);
        $this->assertSent(
            'PATCH',
            self::ACTIONS . '/c%20d',
            '{"attributes":null,"name":"Read"}',
        );
    }

    #[Test]
    public function deletesAnAction(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->resourceActions()->delete('a b', 'c d');

        $this->assertSent('DELETE', self::ACTIONS . '/c%20d');
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function refusedKeys(): iterable
    {
        yield 'a blank resource' => [' ', 'read', 'resource_id is blank.'];
        yield 'a blank action' => ['document', '', 'action_id is blank.'];
        yield 'a way up' => [
            'document',
            '..',
            'action_id has a dot segment, which this client does not send.',
        ];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyThatIsNoPartOfAPath(
        string $resource,
        string $action,
        string $message,
    ): void {
        $actions = $this->permit->resourceActions();
        $calls = [
            'get_resource_action' => static fn() => $actions->get($resource, $action),
            'update_resource_action' => static fn() => $actions->update(
                $resource,
                $action,
                new ResourceActionUpdate(),
            ),
            'delete_resource_action' => static fn() => $actions->delete($resource, $action),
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

    /**
     * @param iterable<ResourceActionRead> $actions
     * @return list<string>
     */
    private static function keys(iterable $actions): array
    {
        $keys = [];
        foreach ($actions as $action) {
            $keys[] = $action->key;
        }

        return $keys;
    }

    private static function action(string $key): string
    {
        return \sprintf(self::ACTION, $key);
    }
}
