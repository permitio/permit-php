<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Filter\ResourceActionGroupFilter;
use Permit\Model\ResourceActionGroupCreate;
use Permit\Model\ResourceActionGroupRead;
use Permit\Model\ResourceActionGroupUpdate;
use Permit\RetryPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ResourceActionGroupsServiceTest extends ServiceTestCase
{
    private const string GROUPS = '/v2/schema/p/e/resources/a%20b/action_groups';
    private const string GROUP = '{"key":"%s","name":"Editing","actions":["read","write"],'
        . '"resource_id":"2","id":"1","organization_id":"o","project_id":"p","environment_id":"e",'
        . '"created_at":"2026-01-02T03:04:05","updated_at":"2026-01-02T03:04:05Z"}';

    #[Test]
    public function readsAPageOfTheActionGroups(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '[' . self::group('editing') . ',' . self::group('sharing') . ']',
        ));

        $page = $this->permit->resourceActionGroups()->list('a b', page: 2, perPage: 2);

        self::assertSame(['editing', 'sharing'], self::keys($page));
        self::assertSame(2, $page->page);
        $this->assertSent('GET', self::GROUPS . '?page=2&per_page=2');
    }

    /** @return iterable<string, array{ResourceActionGroupFilter, string}> */
    public static function filters(): iterable
    {
        yield 'nothing' => [new ResourceActionGroupFilter(), ''];
        yield 'two attributes' => [
            new ResourceActionGroupFilter(['risk' => 'high', 'level' => 3]),
            'attr_risk=high&attr_level=3&',
        ];
    }

    #[Test]
    #[DataProvider('filters')]
    public function sendsAFilter(ResourceActionGroupFilter $filter, string $query): void
    {
        $this->server->then(StubServer::reply(200, '[]'));

        $this->permit->resourceActionGroups()->list('a b', $filter);

        $this->assertSent('GET', self::GROUPS . "?{$query}page=1");
    }

    #[Test]
    public function refusesNullInAFilter(): void
    {
        try {
            // @phpstan-ignore argument.type (Null has to be refused, because it would list more.)
            $this->permit->resourceActionGroups()->list('a b', new ResourceActionGroupFilter(null));
            self::fail('Null was not refused.');
        } catch (\TypeError) {
            $this->assertNothingSent();
        }
    }

    #[Test]
    public function refusesAFilterWithNoAttribute(): void
    {
        $groups = $this->permit->resourceActionGroups();
        foreach ([$groups->list(...), $groups->all(...)] as $call) {
            try {
                $call('a b', new ResourceActionGroupFilter([]));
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
    public function readsAllActionGroupsPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::group('editing') . ']'),
            StubServer::reply(200, '[' . self::group('sharing') . ']'),
            StubServer::reply(200, '[]'),
        );

        $groups = $this->permit->resourceActionGroups()->all(
            'a b',
            new ResourceActionGroupFilter(['risk' => 'high']),
        );

        $this->assertNothingSent();
        self::assertSame(['editing', 'sharing'], self::keys($groups));
        $this->assertRequest(0, 'GET', self::GROUPS . '?attr_risk=high&page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::GROUPS . '?attr_risk=high&page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::GROUPS . '?attr_risk=high&page=3&per_page=100');
    }

    #[Test]
    public function readsAnActionGroup(): void
    {
        $this->server->then(StubServer::reply(200, self::group('c d')));

        $group = $this->permit->resourceActionGroups()->get('a b', 'c d');

        self::assertSame('c d', $group->key);
        self::assertSame(['read', 'write'], $group->actions);
        $this->assertSent('GET', self::GROUPS . '/c%20d');
    }

    #[Test]
    public function createsAnActionGroup(): void
    {
        $this->server->then(StubServer::reply(200, self::group('editing')));

        $group = $this->permit->resourceActionGroups()->create(
            'a b',
            new ResourceActionGroupCreate('editing', 'Editing', actions: ['read', 'write']),
        );

        self::assertSame('editing', $group->key);
        $this->assertSent(
            'POST',
            self::GROUPS,
            '{"key":"editing","name":"Editing","actions":["read","write"]}',
        );
    }

    #[Test]
    public function doesNotCreateAnActionGroupTwice(): void
    {
        $this->server->then(StubServer::reply(500, '{}'));
        $permit = $this->client(retry: new RetryPolicy(3, 0.0));

        try {
            $permit->resourceActionGroups()->create(
                'a b',
                new ResourceActionGroupCreate('editing', 'Editing'),
            );
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame('create_resource_action_group', $e->operation);
        }
        $this->assertSent('POST', self::GROUPS, '{"key":"editing","name":"Editing"}');
    }

    #[Test]
    public function takesAllActionsOutOfAGroup(): void
    {
        $this->server->then(StubServer::reply(200, self::group('editing')));

        $group = $this->permit->resourceActionGroups()->update(
            'a b',
            'c d',
            new ResourceActionGroupUpdate(actions: [], description: null),
        );

        self::assertSame('editing', $group->key);
        $this->assertSent(
            'PATCH',
            self::GROUPS . '/c%20d',
            '{"actions":[],"description":null}',
        );
    }

    #[Test]
    public function deletesAnActionGroup(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->resourceActionGroups()->delete('a b', 'c d');

        $this->assertSent('DELETE', self::GROUPS . '/c%20d');
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function refusedKeys(): iterable
    {
        yield 'a blank resource' => [' ', 'editing', 'resource_id is blank.'];
        yield 'a blank action group' => ['document', '', 'action_group_id is blank.'];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyThatIsNoPartOfAPath(
        string $resource,
        string $actionGroup,
        string $message,
    ): void {
        $groups = $this->permit->resourceActionGroups();
        $calls = [
            'get_resource_action_group' => static fn() => $groups->get($resource, $actionGroup),
            'update_resource_action_group' => static fn() => $groups->update(
                $resource,
                $actionGroup,
                new ResourceActionGroupUpdate(),
            ),
            'delete_resource_action_group' => static fn() => $groups->delete(
                $resource,
                $actionGroup,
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

    /**
     * @param iterable<ResourceActionGroupRead> $groups
     * @return list<string>
     */
    private static function keys(iterable $groups): array
    {
        $keys = [];
        foreach ($groups as $group) {
            $keys[] = $group->key;
        }

        return $keys;
    }

    private static function group(string $key): string
    {
        return \sprintf(self::GROUP, $key);
    }
}
