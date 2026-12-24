<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Model\RelationCreate;
use Permit\Model\RelationRead;
use Permit\RetryPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ResourceRelationsServiceTest extends ServiceTestCase
{
    private const string RELATIONS = '/v2/schema/p/e/resources/a%20b/relations';
    private const string RELATION = '{"key":"%s","name":"Parent","subject_resource":"folder",'
        . '"subject_resource_id":"2","object_resource":"a b","object_resource_id":"3","id":"1",'
        . '"organization_id":"o","project_id":"p","environment_id":"e",'
        . '"created_at":"2026-01-02T03:04:05","updated_at":"2026-01-02T03:04:05Z"}';

    #[Test]
    public function readsAPageOfTheRelations(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::relation('owner') . ',' . self::relation('parent') . '],'
                . '"total_count":7,"page_count":4}',
        ));

        $page = $this->permit->resourceRelations()->list('a b', page: 2, perPage: 2);

        self::assertSame(['owner', 'parent'], self::keys($page));
        self::assertSame([2, 7, 4], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent('GET', self::RELATIONS . '?page=2&per_page=2');
    }

    #[Test]
    public function leavesTheSizeOfAPageToTheApi(): void
    {
        $this->server->then(StubServer::reply(200, '{"data":[]}'));

        self::assertCount(0, $this->permit->resourceRelations()->list('a b'));
        $this->assertSent('GET', self::RELATIONS . '?page=1');
    }

    #[Test]
    public function readsAllRelationsPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '{"data":[' . self::relation('owner') . ']}'),
            StubServer::reply(200, '{"data":[' . self::relation('parent') . ']}'),
            StubServer::reply(200, '{"data":[]}'),
        );

        $relations = $this->permit->resourceRelations()->all('a b');

        $this->assertNothingSent();
        self::assertSame(['owner', 'parent'], self::keys($relations));
        $this->assertRequest(0, 'GET', self::RELATIONS . '?page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::RELATIONS . '?page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::RELATIONS . '?page=3&per_page=100');
    }

    #[Test]
    public function readsARelation(): void
    {
        $this->server->then(StubServer::reply(200, self::relation('c d')));

        $relation = $this->permit->resourceRelations()->get('a b', 'c d');

        self::assertSame('c d', $relation->key);
        self::assertSame('folder', $relation->subjectResource);
        self::assertSame('a b', $relation->objectResource);
        $this->assertSent('GET', self::RELATIONS . '/c%20d');
    }

    #[Test]
    public function createsARelation(): void
    {
        $this->server->then(StubServer::reply(200, self::relation('parent')));

        $relation = $this->permit->resourceRelations()->create(
            'a b',
            new RelationCreate('parent', 'Parent', 'folder'),
        );

        self::assertSame('parent', $relation->key);
        $this->assertSent(
            'POST',
            self::RELATIONS,
            '{"key":"parent","name":"Parent","subject_resource":"folder"}',
        );
    }

    #[Test]
    public function doesNotCreateARelationTwice(): void
    {
        $this->server->then(StubServer::reply(500, '{}'));
        $permit = $this->client(retry: new RetryPolicy(3, 0.0));

        try {
            $permit->resourceRelations()->create(
                'a b',
                new RelationCreate('parent', 'Parent', 'folder'),
            );
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame('create_resource_relation', $e->operation);
        }
        self::assertCount(1, $this->server->requests());
    }

    #[Test]
    public function deletesARelation(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->resourceRelations()->delete('a b', 'c d');

        $this->assertSent('DELETE', self::RELATIONS . '/c%20d');
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function refusedKeys(): iterable
    {
        yield 'a blank resource' => [' ', 'parent', 'resource_id is blank.'];
        yield 'a blank relation' => ['document', '', 'relation_id is blank.'];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyThatIsNoPartOfAPath(
        string $resource,
        string $relation,
        string $message,
    ): void {
        $relations = $this->permit->resourceRelations();
        $calls = [
            'get_resource_relation' => static fn() => $relations->get($resource, $relation),
            'delete_resource_relation' => static fn() => $relations->delete($resource, $relation),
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
     * @param iterable<RelationRead> $relations
     * @return list<string>
     */
    private static function keys(iterable $relations): array
    {
        $keys = [];
        foreach ($relations as $relation) {
            $keys[] = $relation->key;
        }

        return $keys;
    }

    private static function relation(string $key): string
    {
        return \sprintf(self::RELATION, $key);
    }
}
