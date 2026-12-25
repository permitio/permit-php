<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Model\AttributeType;
use Permit\Model\ResourceAttributeCreate;
use Permit\Model\ResourceAttributeRead;
use Permit\Model\ResourceAttributeUpdate;
use Permit\RetryPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ResourceAttributesServiceTest extends ServiceTestCase
{
    private const string ATTRIBUTES = '/v2/schema/p/e/resources/a%20b/attributes';
    private const string ATTRIBUTE = '{"key":"%s","type":"%s","built_in":false,"resource_id":"2",'
        . '"resource_key":"a b","id":"1","organization_id":"o","project_id":"p",'
        . '"environment_id":"e","created_at":"2026-01-02T03:04:05",'
        . '"updated_at":"2026-01-02T03:04:05Z"}';

    #[Test]
    public function readsAPageOfTheAttributes(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '[' . self::attribute('owner') . ',' . self::attribute('pages') . ']',
        ));

        $page = $this->permit->resourceAttributes()->list('a b', page: 2, perPage: 2);

        self::assertSame(['owner', 'pages'], self::keys($page));
        self::assertSame(2, $page->page);
        $this->assertSent('GET', self::ATTRIBUTES . '?page=2&per_page=2');
    }

    #[Test]
    public function leavesTheSizeOfAPageToTheApi(): void
    {
        $this->server->then(StubServer::reply(200, '[]'));

        self::assertCount(0, $this->permit->resourceAttributes()->list('a b'));
        $this->assertSent('GET', self::ATTRIBUTES . '?page=1');
    }

    #[Test]
    public function readsAllAttributesPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::attribute('owner') . ']'),
            StubServer::reply(200, '[' . self::attribute('pages') . ']'),
            StubServer::reply(200, '[]'),
        );

        $attributes = $this->permit->resourceAttributes()->all('a b');

        $this->assertNothingSent();
        self::assertSame(['owner', 'pages'], self::keys($attributes));
        $this->assertRequest(0, 'GET', self::ATTRIBUTES . '?page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::ATTRIBUTES . '?page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::ATTRIBUTES . '?page=3&per_page=100');
    }

    /** @return iterable<string, array{string, AttributeType|null}> */
    public static function types(): iterable
    {
        yield 'a type of this version' => ['object_array', AttributeType::ObjectArray];
        yield 'a type of a later API' => ['later', null];
    }

    #[Test]
    #[DataProvider('types')]
    public function readsAnAttributeOfAnyType(string $type, ?AttributeType $known): void
    {
        $this->server->then(StubServer::reply(200, self::attribute('c d', $type)));

        $attribute = $this->permit->resourceAttributes()->get('a b', 'c d');

        self::assertSame(['c d', $type], [$attribute->key, $attribute->type]);
        self::assertSame($known, AttributeType::tryFrom($attribute->type));
        $this->assertSent('GET', self::ATTRIBUTES . '/c%20d');
    }

    #[Test]
    public function createsAnAttribute(): void
    {
        $this->server->then(StubServer::reply(200, self::attribute('owner')));

        $attribute = $this->permit->resourceAttributes()->create(
            'a b',
            new ResourceAttributeCreate('owner', AttributeType::ObjectArray),
        );

        self::assertSame('owner', $attribute->key);
        $this->assertSent('POST', self::ATTRIBUTES, '{"key":"owner","type":"object_array"}');
    }

    #[Test]
    public function doesNotCreateAnAttributeTwice(): void
    {
        $this->server->then(StubServer::reply(500, '{}'));
        $permit = $this->client(retry: new RetryPolicy(3, 0.0));

        try {
            $permit->resourceAttributes()->create(
                'a b',
                new ResourceAttributeCreate('owner', 'string'),
            );
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame('create_resource_attribute', $e->operation);
        }
        $this->assertSent('POST', self::ATTRIBUTES, '{"key":"owner","type":"string"}');
    }

    #[Test]
    public function clearsTheDescription(): void
    {
        $this->server->then(StubServer::reply(200, self::attribute('owner')));

        $attribute = $this->permit->resourceAttributes()->update(
            'a b',
            'c d',
            new ResourceAttributeUpdate(description: null, type: AttributeType::Json),
        );

        self::assertSame('owner', $attribute->key);
        $this->assertSent(
            'PATCH',
            self::ATTRIBUTES . '/c%20d',
            '{"description":null,"type":"json"}',
        );
    }

    #[Test]
    public function deletesAnAttribute(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->resourceAttributes()->delete('a b', 'c d');

        $this->assertSent('DELETE', self::ATTRIBUTES . '/c%20d');
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function refusedKeys(): iterable
    {
        yield 'a blank resource' => [' ', 'owner', 'resource_id is blank.'];
        yield 'a blank attribute' => ['document', '', 'attribute_id is blank.'];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyThatIsNoPartOfAPath(
        string $resource,
        string $attribute,
        string $message,
    ): void {
        $attributes = $this->permit->resourceAttributes();
        $calls = [
            'get_resource_attribute' => static fn() => $attributes->get($resource, $attribute),
            'update_resource_attribute' => static fn() => $attributes->update(
                $resource,
                $attribute,
                new ResourceAttributeUpdate(),
            ),
            'delete_resource_attribute' => static fn() => $attributes->delete(
                $resource,
                $attribute,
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
     * @param iterable<ResourceAttributeRead> $attributes
     * @return list<string>
     */
    private static function keys(iterable $attributes): array
    {
        $keys = [];
        foreach ($attributes as $attribute) {
            $keys[] = $attribute->key;
        }

        return $keys;
    }

    private static function attribute(string $key, string $type = 'number'): string
    {
        return \sprintf(self::ATTRIBUTE, $key, $type);
    }
}
