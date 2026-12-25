<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\NotFoundException;
use Permit\Exception\ServerException;
use Permit\Filter\ConditionSetFilter;
use Permit\Model\ConditionSetCreate;
use Permit\Model\ConditionSetRead;
use Permit\Model\ConditionSetType;
use Permit\Model\ConditionSetUpdate;
use Permit\NotSet;
use Permit\RetryPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ConditionSetsServiceTest extends ServiceTestCase
{
    private const string SETS = '/v2/schema/p/e/condition_sets';
    private const string SET = '{"key":"%s","name":"Adults","type":"userset","id":"1",'
        . '"organization_id":"o","project_id":"p","environment_id":"e",'
        . '"created_at":"2026-01-02T03:04:05","updated_at":"2026-01-02T03:04:05Z"}';

    #[Test]
    public function readsAPageOfTheConditionSets(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::set('adults') . ',' . self::set('staff') . '],"total_count":7,'
                . '"page_count":4}',
        ));

        $page = $this->permit->conditionSets()->list(
            new ConditionSetFilter(search: 'a&b'),
            page: 2,
            perPage: 2,
            includeTotalCount: true,
        );

        self::assertSame(['adults', 'staff'], self::keys($page));
        self::assertSame([2, 7, 4], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent(
            'GET',
            self::SETS . '?search=a%26b&include_total_count=true&page=2&per_page=2',
        );
    }

    #[Test]
    public function asksForNoTotalCountByItself(): void
    {
        $this->server->then(StubServer::reply(200, '[]'));

        self::assertNull($this->permit->conditionSets()->list()->totalCount);
        $this->assertSent('GET', self::SETS . '?page=1');
    }

    /** @return iterable<string, array{ConditionSetFilter, string}> */
    public static function filters(): iterable
    {
        yield 'nothing' => [new ConditionSetFilter(), ''];
        yield 'everything' => [
            new ConditionSetFilter('adults', ConditionSetType::Resourceset),
            'search=adults&type=resourceset&',
        ];
        yield 'a type that this version does not know' => [
            new ConditionSetFilter(type: 'tenantset'),
            'type=tenantset&',
        ];
    }

    #[Test]
    #[DataProvider('filters')]
    public function sendsAFilter(ConditionSetFilter $filter, string $query): void
    {
        $this->server->then(StubServer::reply(200, '[]'));

        $this->permit->conditionSets()->list($filter);

        $this->assertSent('GET', self::SETS . "?{$query}page=1");
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function refusedFilters(): iterable
    {
        foreach (['search', 'type'] as $name) {
            yield "null as {$name}" => [[$name => null]];
            yield "an empty list as {$name}" => [[$name => []]];
        }
    }

    /** @param array<string, mixed> $values */
    #[Test]
    #[DataProvider('refusedFilters')]
    public function refusesAFilterWithoutAText(array $values): void
    {
        try {
            // @phpstan-ignore argument.type (It has to be refused, because it would list more.)
            $this->permit->conditionSets()->list(new ConditionSetFilter(...$values));
            self::fail('The filter was not refused.');
        } catch (\TypeError) {
            $this->assertNothingSent();
        }
    }

    #[Test]
    public function readsAllConditionSetsPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::set('adults') . ',' . self::set('staff') . ']'),
            StubServer::reply(200, '{"data":[' . self::set('seniors') . ']}'),
            StubServer::reply(200, '{"data":[]}'),
        );

        $sets = $this->permit->conditionSets()->all(
            new ConditionSetFilter(type: ConditionSetType::Userset),
        );

        $this->assertNothingSent();
        self::assertSame(['adults', 'staff', 'seniors'], self::keys($sets));
        $this->assertRequest(0, 'GET', self::SETS . '?type=userset&page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::SETS . '?type=userset&page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::SETS . '?type=userset&page=3&per_page=100');
    }

    #[Test]
    public function readsAConditionSet(): void
    {
        $this->server->then(StubServer::reply(200, self::set('a|b')));

        $set = $this->permit->conditionSets()->get('a|b');

        self::assertSame('a|b', $set->key);
        self::assertSame(ConditionSetType::Userset, ConditionSetType::tryFrom($set->type));
        $this->assertSent('GET', self::SETS . '/a%7Cb');
    }

    #[Test]
    public function createsAConditionSet(): void
    {
        $this->server->then(StubServer::reply(200, self::set('adults')));

        $set = $this->permit->conditionSets()->create(new ConditionSetCreate(
            'adults',
            'Adults',
            conditions: ['allOf' => [['user.age' => ['greater-than' => 18]]]],
            type: ConditionSetType::Userset,
        ));

        self::assertSame('adults', $set->key);
        $this->assertSent(
            'POST',
            self::SETS,
            '{"key":"adults","name":"Adults","type":"userset",'
                . '"conditions":{"allOf":[{"user.age":{"greater-than":18}}]}}',
        );
    }

    /** @return iterable<string, array{ConditionSetType|string|NotSet}> */
    public static function typesWithoutAResource(): iterable
    {
        yield 'no type' => [NotSet::Value];
        yield 'a user set' => [ConditionSetType::Userset];
        yield 'a user set as a text' => ['userset'];
    }

    #[Test]
    #[DataProvider('typesWithoutAResource')]
    public function refusesAResourceOfAUserSet(ConditionSetType|string|NotSet $type): void
    {
        $set = new ConditionSetCreate('large', 'Large', resourceId: 'document', type: $type);
        try {
            $this->permit->conditionSets()->create($set);
            self::fail('The condition set was not refused.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame(
                'conditionSet is a user set and has a resourceId, which only a resource set has.'
                    . ' Set the type resourceset, or leave out resourceId.',
                $e->getMessage(),
            );
        }
        $this->assertNothingSent();
    }

    /** @return iterable<string, array{ConditionSetType|string, string}> */
    public static function typesWithAResource(): iterable
    {
        yield 'a resource set' => [ConditionSetType::Resourceset, 'resourceset'];
        yield 'a resource set as a text' => ['resourceset', 'resourceset'];
        yield 'a type that this version does not know' => ['another', 'another'];
    }

    #[Test]
    #[DataProvider('typesWithAResource')]
    public function sendsTheResourceOfAResourceSet(
        ConditionSetType|string $type,
        string $sent,
    ): void {
        $this->server->then(StubServer::reply(200, self::set('large')));

        $this->permit->conditionSets()->create(
            new ConditionSetCreate('large', 'Large', resourceId: 'document', type: $type),
        );

        $this->assertSent(
            'POST',
            self::SETS,
            "{\"key\":\"large\",\"name\":\"Large\",\"type\":\"{$sent}\",\"resource_id\":\"document\"}",
        );
    }

    #[Test]
    public function doesNotCreateAConditionSetTwice(): void
    {
        $this->server->then(StubServer::reply(503, '{}'));
        $permit = $this->client(retry: new RetryPolicy(3, 0.0));

        try {
            $permit->conditionSets()->create(new ConditionSetCreate('adults', 'Adults'));
            self::fail('The error was not thrown.');
        } catch (ServerException $e) {
            self::assertSame('create_condition_set', $e->operation);
        }
        $this->assertSent('POST', self::SETS, '{"key":"adults","name":"Adults"}');
    }

    #[Test]
    public function takesAConditionSetFromItsParent(): void
    {
        $this->server->then(StubServer::reply(200, self::set('a b')));

        $update = new ConditionSetUpdate(name: 'Adults', parentId: null);
        $set = $this->permit->conditionSets()->update('a b', $update);

        self::assertSame('Adults', $set->name);
        $this->assertSent('PATCH', self::SETS . '/a%20b', '{"name":"Adults","parent_id":null}');
    }

    #[Test]
    public function deletesAConditionSet(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->conditionSets()->delete('a b');

        $this->assertSent('DELETE', self::SETS . '/a%20b');
    }

    #[Test]
    public function findsAConditionSetDeletedByAnEarlierAttempt(): void
    {
        $gone = StubServer::reply(404, '{"error_code":"NOT_FOUND","message":"No such set"}');
        $this->server->then(StubServer::drop(), $gone, $gone);
        $sets = $this->client(retry: new RetryPolicy(3, 0.0))->conditionSets();

        $sets->delete('adults');
        self::assertCount(2, $this->server->requests());

        $this->expectException(NotFoundException::class);
        $sets->delete('adults');
    }

    #[Test]
    public function readsTheSetsAboveAndBelowWithOneRequestEach(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::set('parent') . ',' . self::set('root') . ']'),
            StubServer::reply(200, '[' . self::set('child') . ']'),
        );
        $sets = $this->permit->conditionSets();

        self::assertSame(['parent', 'root'], self::keys($sets->ancestors('a b')));
        self::assertSame(['child'], self::keys($sets->descendants('a b')));

        self::assertCount(2, $this->server->requests());
        $this->assertRequest(0, 'GET', self::SETS . '/a%20b/ancestors');
        $this->assertRequest(1, 'GET', self::SETS . '/a%20b/descendants');
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedKeys(): iterable
    {
        yield 'a blank key' => [' ', 'condition_set_id is blank.'];
        yield 'a slash' => [
            'a/b',
            'condition_set_id has a slash, which this client does not send.',
        ];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyThatIsNoPartOfAPath(string $key, string $message): void
    {
        $sets = $this->permit->conditionSets();
        $calls = [
            'get_condition_set' => static fn() => $sets->get($key),
            'update_condition_set' => static fn() => $sets->update($key, new ConditionSetUpdate()),
            'delete_condition_set' => static fn() => $sets->delete($key),
            'get_condition_set_ancestors' => static fn() => $sets->ancestors($key),
            'get_condition_set_descendants' => static fn() => $sets->descendants($key),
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
     * @param iterable<ConditionSetRead> $sets
     * @return list<string>
     */
    private static function keys(iterable $sets): array
    {
        $keys = [];
        foreach ($sets as $set) {
            $keys[] = $set->key;
        }

        return $keys;
    }

    private static function set(string $key): string
    {
        return \sprintf(self::SET, $key);
    }
}
