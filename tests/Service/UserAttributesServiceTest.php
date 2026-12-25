<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Exception\NotFoundException;
use Permit\Model\AttributeType;
use Permit\Model\ResourceAttributeCreate;
use Permit\Model\ResourceAttributeRead;
use Permit\Model\ResourceAttributeUpdate;
use Permit\RetryPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class UserAttributesServiceTest extends ServiceTestCase
{
    private const string ATTRIBUTES = '/v2/schema/p/e/users/attributes';
    private const string ATTRIBUTE = '{"key":"%s","id":"1","type":"number","built_in":false,'
        . '"resource_id":"2","resource_key":"__user","organization_id":"o","project_id":"p",'
        . '"environment_id":"e","created_at":"2026-01-02T03:04:05",'
        . '"updated_at":"2026-01-02T03:04:05Z"}';

    #[Test]
    public function readsAPageOfTheAttributes(): void
    {
        $this->server->then(StubServer::reply(200, '[' . self::attribute('age') . ']'));

        $page = $this->permit->userAttributes()->list(page: 2, perPage: 5);

        self::assertSame(['age'], self::keys($page));
        self::assertSame([2, null, null], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent('GET', self::ATTRIBUTES . '?page=2&per_page=5');
    }

    #[Test]
    public function leavesTheSizeOfAPageToTheApi(): void
    {
        $this->server->then(StubServer::reply(200, '[]'));

        self::assertCount(0, $this->permit->userAttributes()->list());
        $this->assertSent('GET', self::ATTRIBUTES . '?page=1');
    }

    #[Test]
    public function readsAllAttributesPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::attribute('age') . ']'),
            StubServer::reply(200, '[' . self::attribute('level') . ']'),
            StubServer::reply(200, '[]'),
        );

        $attributes = $this->permit->userAttributes()->all();

        $this->assertNothingSent();
        self::assertSame(['age', 'level'], self::keys($attributes));
        $this->assertRequest(0, 'GET', self::ATTRIBUTES . '?page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::ATTRIBUTES . '?page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::ATTRIBUTES . '?page=3&per_page=100');
    }

    #[Test]
    public function readsAnAttribute(): void
    {
        $this->server->then(StubServer::reply(200, self::attribute('a b')));

        $attribute = $this->permit->userAttributes()->get('a b');

        self::assertSame('a b', $attribute->key);
        self::assertSame(AttributeType::Number, AttributeType::tryFrom($attribute->type));
        $this->assertSent('GET', self::ATTRIBUTES . '/a%20b');
    }

    #[Test]
    public function createsAnAttribute(): void
    {
        $this->server->then(StubServer::reply(200, self::attribute('age')));

        $attribute = $this->permit->userAttributes()->create(
            new ResourceAttributeCreate('age', AttributeType::Number, description: 'In years'),
        );

        self::assertSame('age', $attribute->key);
        $this->assertSent(
            'POST',
            self::ATTRIBUTES,
            '{"key":"age","type":"number","description":"In years"}',
        );
    }

    #[Test]
    public function doesNotCreateAnAttributeTwice(): void
    {
        $this->server->then(StubServer::reply(500, '{}'));
        $attributes = $this->client(retry: new RetryPolicy(3, 0.0))->userAttributes();

        try {
            $attributes->create(new ResourceAttributeCreate('age', 'number'));
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame('create_user_attribute', $e->operation);
        }
        $this->assertSent('POST', self::ATTRIBUTES, '{"key":"age","type":"number"}');
    }

    #[Test]
    public function clearsTheDescription(): void
    {
        $this->server->then(StubServer::reply(200, self::attribute('age')));

        $update = new ResourceAttributeUpdate(description: null);
        $attribute = $this->permit->userAttributes()->update('age', $update);

        self::assertSame('age', $attribute->key);
        $this->assertSent('PATCH', self::ATTRIBUTES . '/age', '{"description":null}');
    }

    #[Test]
    public function deletesAnAttribute(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->userAttributes()->delete('age');

        $this->assertSent('DELETE', self::ATTRIBUTES . '/age');
    }

    #[Test]
    public function findsAnAttributeDeletedByAnEarlierAttempt(): void
    {
        $this->server->then(
            StubServer::drop(),
            StubServer::reply(404, '{"error_code":"NOT_FOUND"}'),
            StubServer::reply(404, '{"error_code":"NOT_FOUND"}'),
        );
        $attributes = $this->client(retry: new RetryPolicy(3, 0.0))->userAttributes();

        $attributes->delete('age');
        self::assertCount(2, $this->server->requests());

        $this->expectException(NotFoundException::class);
        $attributes->delete('age');
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedKeys(): iterable
    {
        yield 'a blank key' => [' ', 'attribute_id is blank.'];
        yield 'a slash' => ['a/b', 'attribute_id has a slash, which this client does not send.'];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyThatIsNoPartOfAPath(string $key, string $message): void
    {
        $attributes = $this->permit->userAttributes();
        $calls = [
            'get_user_attribute' => static fn() => $attributes->get($key),
            'update_user_attribute' => static fn() => $attributes->update(
                $key,
                new ResourceAttributeUpdate(),
            ),
            'delete_user_attribute' => static fn() => $attributes->delete($key),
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

    private static function attribute(string $key): string
    {
        return \sprintf(self::ATTRIBUTE, $key);
    }
}
