<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Filter\ResourceFilter;
use Permit\Model\ActionBlockEditable;
use Permit\Model\AttributeBlockEditable;
use Permit\Model\AttributeType;
use Permit\Model\ResourceCreate;
use Permit\Model\ResourceRead;
use Permit\Model\ResourceReplace;
use Permit\Model\ResourceUpdate;
use Permit\RetryPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ResourcesServiceTest extends ServiceTestCase
{
    private const string RESOURCES = '/v2/schema/p/e/resources';
    private const string RESOURCE = '{"key":"%s","name":"Document","id":"1","organization_id":"o",'
        . '"project_id":"p","environment_id":"e","created_at":"2026-01-02T03:04:05",'
        . '"updated_at":"2026-01-02T03:04:05Z","actions":{"read":{"id":"2","name":"Read"}},'
        . '"action_groups":{"editing":["read"]}}';

    #[Test]
    public function readsAPageOfTheResources(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '[' . self::resource('document') . ',' . self::resource('folder') . ']',
        ));

        $page = $this->permit->resources()->list(page: 2, perPage: 2);

        self::assertSame(['document', 'folder'], self::keys($page));
        self::assertSame([2, null, null], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent('GET', self::RESOURCES . '?page=2&per_page=2');
    }

    #[Test]
    public function asksForTheTotalCount(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::resource('document') . '],"total_count":7,"page_count":4}',
        ));

        $page = $this->permit->resources()->list(
            new ResourceFilter(search: 'a&b'),
            includeTotalCount: true,
        );

        self::assertSame(['document'], self::keys($page));
        self::assertSame([1, 7, 4], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent(
            'GET',
            self::RESOURCES . '?search=a%26b&include_total_count=true&page=1',
        );
    }

    /** @return iterable<string, array{ResourceFilter, string}> */
    public static function filters(): iterable
    {
        yield 'nothing' => [new ResourceFilter(), ''];
        yield 'everything' => [
            new ResourceFilter('doc', true, ['owner' => 'billing', 'public' => false]),
            'search=doc&include_built_in=true&attr_owner=billing&attr_public=false&',
        ];
        yield 'an empty search' => [new ResourceFilter(search: ''), 'search=&'];
    }

    #[Test]
    #[DataProvider('filters')]
    public function sendsAFilter(ResourceFilter $filter, string $query): void
    {
        $this->server->then(StubServer::reply(200, '[]'));

        $this->permit->resources()->list($filter);

        $this->assertSent('GET', self::RESOURCES . "?{$query}page=1");
    }

    /** @return iterable<string, array{array<string, null>}> */
    public static function missingValues(): iterable
    {
        foreach (['search', 'includeBuiltIn', 'attributes'] as $name) {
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
            $this->permit->resources()->list(new ResourceFilter(...$values));
            self::fail('Null was not refused.');
        } catch (\TypeError) {
            $this->assertNothingSent();
        }
    }

    #[Test]
    public function refusesAFilterWithNoAttribute(): void
    {
        $resources = $this->permit->resources();
        $filter = new ResourceFilter(attributes: []);
        foreach ([$resources->list(...), $resources->all(...)] as $call) {
            try {
                $call($filter);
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

    /** @return iterable<string, array{int, int|null, string}> */
    public static function refusedPages(): iterable
    {
        yield 'page zero' => [0, null, 'page is below 1.'];
        yield 'no resources' => [1, 0, 'perPage is below 1.'];
    }

    #[Test]
    #[DataProvider('refusedPages')]
    public function refusesAPageThatDoesNotExist(int $page, ?int $perPage, string $message): void
    {
        $resources = $this->permit->resources();
        $calls = [
            static fn(): mixed => $resources->list(page: $page, perPage: $perPage),
            static fn(): mixed => $resources->all(page: $page, perPage: $perPage),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('The page was not refused.');
            } catch (\InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function readsAllResourcesPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::resource('document') . ']'),
            StubServer::reply(200, '{"data":[' . self::resource('folder') . ']}'),
            StubServer::reply(200, '[]'),
        );

        $resources = $this->permit->resources()->all(new ResourceFilter(includeBuiltIn: true));

        $this->assertNothingSent();
        self::assertSame(['document', 'folder'], self::keys($resources));
        $target = self::RESOURCES . '?include_built_in=true';
        $this->assertRequest(0, 'GET', "{$target}&page=1&per_page=100");
        $this->assertRequest(1, 'GET', "{$target}&page=2&per_page=100");
        $this->assertRequest(2, 'GET', "{$target}&page=3&per_page=100");
    }

    #[Test]
    public function readsAResource(): void
    {
        $this->server->then(StubServer::reply(200, self::resource('a b')));

        $resource = $this->permit->resources()->get('a b');

        self::assertSame('a b', $resource->key);
        self::assertSame('Read', $resource->actions['read']->name);
        self::assertSame(['editing' => ['read']], $resource->actionGroups);
        $this->assertSent('GET', self::RESOURCES . '/a%20b');
    }

    #[Test]
    public function createsAResource(): void
    {
        $this->server->then(StubServer::reply(200, self::resource('document')));

        $resource = $this->permit->resources()->create(new ResourceCreate(
            'document',
            'Document',
            ['read' => new ActionBlockEditable()],
            attributes: ['pages' => new AttributeBlockEditable(AttributeType::Number)],
            relations: ['parent' => 'folder'],
        ));

        self::assertSame('document', $resource->key);
        $this->assertSent(
            'POST',
            self::RESOURCES,
            '{"key":"document","name":"Document","actions":{"read":{}},'
                . '"attributes":{"pages":{"type":"number"}},"relations":{"parent":"folder"}}',
        );
    }

    #[Test]
    public function doesNotCreateAResourceTwice(): void
    {
        $this->server->then(StubServer::reply(500, '{}'));
        $permit = $this->client(retry: new RetryPolicy(3, 0.0));

        try {
            $permit->resources()->create(new ResourceCreate('document', 'Document', []));
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame('create_resource', $e->operation);
        }
        $this->assertSent(
            'POST',
            self::RESOURCES,
            '{"key":"document","name":"Document","actions":{}}',
        );
    }

    #[Test]
    public function clearsTheDescription(): void
    {
        $this->server->then(StubServer::reply(200, self::resource('document')));

        $update = new ResourceUpdate(name: 'Doc', description: null);
        $resource = $this->permit->resources()->update('document', $update);

        self::assertSame('document', $resource->key);
        $this->assertSent(
            'PATCH',
            self::RESOURCES . '/document',
            '{"name":"Doc","description":null}',
        );
    }

    #[Test]
    public function replacesAResourceAgainAfterAFailure(): void
    {
        $this->server->then(
            StubServer::reply(500, '{}'),
            StubServer::reply(200, self::resource('a b')),
        );

        $replacement = new ResourceReplace('Document', ['read' => new ActionBlockEditable()]);
        $resource = $this->client(retry: new RetryPolicy(1, 0.0))
            ->resources()
            ->replace('a b', $replacement);

        self::assertSame('a b', $resource->key);
        $body = '{"name":"Document","actions":{"read":{}}}';
        $this->assertRequest(0, 'PUT', self::RESOURCES . '/a%20b', $body);
        $this->assertRequest(1, 'PUT', self::RESOURCES . '/a%20b', $body);
    }

    #[Test]
    public function deletesAResource(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->resources()->delete('a b');

        $this->assertSent('DELETE', self::RESOURCES . '/a%20b');
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedKeys(): iterable
    {
        yield 'a blank key' => [' ', 'resource_id is blank.'];
        yield 'a key of a part' => [
            'document/actions/read',
            'resource_id has a slash, which this client does not send.',
        ];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyThatIsNoPartOfAPath(string $key, string $message): void
    {
        $resources = $this->permit->resources();
        $calls = [
            'get_resource' => static fn() => $resources->get($key),
            'update_resource' => static fn() => $resources->update($key, new ResourceUpdate()),
            'replace_resource' => static fn() => $resources->replace(
                $key,
                new ResourceReplace('Document', []),
            ),
            'delete_resource' => static fn() => $resources->delete($key),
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
     * @param iterable<ResourceRead> $resources
     * @return list<string>
     */
    private static function keys(iterable $resources): array
    {
        $keys = [];
        foreach ($resources as $resource) {
            $keys[] = $resource->key;
        }

        return $keys;
    }

    private static function resource(string $key): string
    {
        return \sprintf(self::RESOURCE, $key);
    }
}
