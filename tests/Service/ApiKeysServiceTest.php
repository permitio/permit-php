<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ForbiddenException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Exception\UnexpectedResponseException;
use Permit\Filter\ApiKeyFilter;
use Permit\Model\ApiKeyCreate;
use Permit\Model\ApiKeyObjectType;
use Permit\Model\ApiKeyRead;
use Permit\Model\MemberAccessLevel;
use Permit\RetryPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** @phpstan-import-type Step from StubServer */
final class ApiKeysServiceTest extends ServiceTestCase
{
    private const string KEYS = '/v2/api-key';

    /** The secret of the key in a reply. It has no form that the SDK could know it by. */
    private const string SECRET = 'opaque-text-of-a-key';
    private const string LISTED = '{"id":"%s","organization_id":"o","object_type":"env",'
        . '"access_level":"admin","owner_type":"member","created_at":"2026-01-02T03:04:05Z"}';
    private const string KEY = '{"secret":"' . self::SECRET . '","id":"k 1",'
        . '"organization_id":"o","object_type":"env","access_level":"admin",'
        . '"owner_type":"member","created_at":"2026-01-02T03:04:05Z"}';

    #[Test]
    public function readsAPageOfTheKeysWithoutTheirSecrets(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::listed('k1') . ',' . self::listed('k2') . '],"total_count":7,'
                . '"page_count":4}',
        ));

        $page = $this->permit->apiKeys()->list(page: 2, perPage: 2);

        self::assertSame(['k1', 'k2'], self::ids($page));
        self::assertSame([2, 7, 4], [$page->page, $page->totalCount, $page->pageCount]);
        self::assertNull($page->items[0]->secret);
        $this->assertSent('GET', self::KEYS . '?page=2&per_page=2');
    }

    /** @return iterable<string, array{ApiKeyFilter, string}> */
    public static function filters(): iterable
    {
        yield 'nothing' => [new ApiKeyFilter(), ''];
        yield 'everything' => [
            new ApiKeyFilter(ApiKeyObjectType::Env, 'a b'),
            'object_type=env&proj_id=a%20b&',
        ];
        yield 'a level that this version does not know' => [
            new ApiKeyFilter(objectType: 'region'),
            'object_type=region&',
        ];
    }

    #[Test]
    #[DataProvider('filters')]
    public function sendsAFilter(ApiKeyFilter $filter, string $query): void
    {
        $this->server->then(StubServer::reply(200, '{"data":[]}'));

        $this->permit->apiKeys()->list($filter);

        $this->assertSent('GET', self::KEYS . "?{$query}page=1");
    }

    /** @return iterable<string, array{array<string, null>}> */
    public static function missingValues(): iterable
    {
        foreach (['objectType', 'projectId'] as $name) {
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
            $this->permit->apiKeys()->list(new ApiKeyFilter(...$values));
            self::fail('Null was not refused.');
        } catch (\TypeError) {
            $this->assertNothingSent();
        }
    }

    #[Test]
    public function readsAllKeysPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '{"data":[' . self::listed('k1') . ']}'),
            StubServer::reply(200, '{"data":[' . self::listed('k2') . ']}'),
            StubServer::reply(200, '{"data":[]}'),
        );

        $keys = $this->permit->apiKeys()->all(new ApiKeyFilter(projectId: 'p1'));

        $this->assertNothingSent();
        self::assertSame(['k1', 'k2'], self::ids($keys));
        $this->assertRequest(0, 'GET', self::KEYS . '?proj_id=p1&page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::KEYS . '?proj_id=p1&page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::KEYS . '?proj_id=p1&page=3&per_page=100');
    }

    #[Test]
    public function readsAKey(): void
    {
        $this->server->then(StubServer::reply(200, self::KEY));

        self::assertHoldsTheSecret($this->permit->apiKeys()->get('k 1'));
        $this->assertSent('GET', self::KEYS . '/k%201');
    }

    #[Test]
    public function readsTheKeyOfAnEnvironment(): void
    {
        $this->server->then(StubServer::reply(200, self::KEY));

        $key = $this->permit->apiKeys()->getEnvironmentKey('my shop', 'my dev');

        self::assertHoldsTheSecret($key);
        $this->assertSent('GET', self::KEYS . '/my%20shop/my%20dev');
    }

    #[Test]
    public function createsAKey(): void
    {
        $this->server->then(StubServer::reply(200, self::KEY));

        $key = $this->permit->apiKeys()->create(new ApiKeyCreate(
            'o',
            accessLevel: MemberAccessLevel::Read,
            objectType: ApiKeyObjectType::Org,
        ));

        self::assertHoldsTheSecret($key);
        $this->assertSent(
            'POST',
            self::KEYS,
            '{"organization_id":"o","access_level":"read","object_type":"org"}',
        );
    }

    #[Test]
    public function deletesAKey(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->apiKeys()->delete('k 1');

        $this->assertSent('DELETE', self::KEYS . '/k%201');
    }

    #[Test]
    public function findsAKeyDeletedByAnEarlierAttempt(): void
    {
        $gone = StubServer::reply(404, '{"error_code":"NOT_FOUND","message":"No such key"}');
        $this->server->then(StubServer::drop(), $gone, $gone);
        $apiKeys = $this->client(retry: new RetryPolicy(3, 0.0))->apiKeys();

        $apiKeys->delete('k1');
        self::assertCount(2, $this->server->requests());

        $this->expectException(NotFoundException::class);
        $apiKeys->delete('k1');
    }

    #[Test]
    public function rotatesTheSecretOfAKey(): void
    {
        $this->server->then(StubServer::reply(200, self::KEY));

        self::assertHoldsTheSecret($this->permit->apiKeys()->rotateSecret('k 1'));
        $this->assertSent('POST', self::KEYS . '/k%201/rotate-secret');
    }

    /** @return iterable<string, array{Step}> */
    public static function failures(): iterable
    {
        yield 'too many requests' => [StubServer::reply(429, '{}', ['Retry-After' => '0'])];
        foreach ([500, 502, 503, 504] as $status) {
            yield "status {$status}" => [StubServer::reply($status, '{}')];
        }
        yield 'a lost connection' => [StubServer::drop()];
    }

    /** @param Step $failure */
    #[Test]
    #[DataProvider('failures')]
    public function rotatesOnlyOnce(array $failure): void
    {
        $this->server->then($failure);
        $permit = $this->client(retry: new RetryPolicy(3, 0.0));

        try {
            $permit->apiKeys()->rotateSecret('k1');
            self::fail('The error was not thrown.');
        } catch (PermitException $e) {
            self::assertSame('rotate_api_key', $e->operation);
        }
        $this->assertSent('POST', self::KEYS . '/k1/rotate-secret');
    }

    #[Test]
    public function showsNoSecretOfAReplyThatItCannotRead(): void
    {
        $this->server->then(StubServer::reply(200, '{"secret":"' . self::SECRET . '","id":1}'));
        $apiKeys = $this->permit->apiKeys();

        $text = Values::trace(static fn() => $apiKeys->rotateSecret('k1'));

        self::assertStringContainsString(UnexpectedResponseException::class, $text);
        self::assertStringNotContainsString(self::SECRET, $text);
        self::assertStringNotContainsString(Values::SECRET, $text);
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedKeys(): iterable
    {
        yield 'a blank ID' => [' ', ' is blank.'];
        yield 'a slash' => ['a/b', ' has a slash, which this client does not send.'];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyThatIsNoPartOfAPath(string $key, string $message): void
    {
        $apiKeys = $this->permit->apiKeys();
        $calls = [
            'get_api_key: api_key_id' => static fn() => $apiKeys->get($key),
            'delete_api_key: api_key_id' => static fn() => $apiKeys->delete($key),
            'rotate_api_key: api_key_id' => static fn() => $apiKeys->rotateSecret($key),
            'get_environment_api_key: proj_id' => static fn() => $apiKeys->getEnvironmentKey(
                $key,
                'dev',
            ),
            'get_environment_api_key: env_id' => static fn() => $apiKeys->getEnvironmentKey(
                'shop',
                $key,
            ),
        ];
        foreach ($calls as $name => $call) {
            try {
                $call();
                self::fail("{$name} was not refused.");
            } catch (\InvalidArgumentException $e) {
                self::assertSame($name . $message, $e->getMessage());
            }
        }
        $this->assertNothingSent();
    }

    /** The other methods take the key, which is part of another path there. */
    #[Test]
    public function readsNoKeyWithTheNameOfAnotherCall(): void
    {
        $this->server->then(StubServer::reply(204));
        $apiKeys = $this->permit->apiKeys();
        try {
            $apiKeys->get('scope');
            self::fail('The key was not refused.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame(
                'get_api_key: "scope" is not the ID of an API key. Give the ID that list() returns.',
                $e->getMessage(),
            );
        }
        $this->assertNothingSent();

        $apiKeys->delete('scope');

        $this->assertSent('DELETE', '/v2/api-key/scope');
    }

    #[Test]
    public function showsNoCredentialThatAnErrorRepeats(): void
    {
        $this->server->then(StubServer::reply(
            403,
            '{"error_code":"FORBIDDEN_ACCESS","message":"Bearer ' . Values::SECRET . ' sent it"}',
        ));

        try {
            $this->permit->apiKeys()->delete('k1');
            self::fail('The error was not thrown.');
        } catch (ForbiddenException $e) {
            self::assertSame('Bearer [REDACTED] sent it', $e->detail);
        }
        $this->assertSent('DELETE', self::KEYS . '/k1');
    }

    private static function assertHoldsTheSecret(ApiKeyRead $key): void
    {
        self::assertSame('k 1', $key->id);
        self::assertSame(self::SECRET, $key->secret?->reveal());
        foreach (Values::forms($key) as $form => $text) {
            self::assertStringNotContainsString(self::SECRET, $text, $form);
        }
    }

    /**
     * @param iterable<ApiKeyRead> $keys
     * @return list<string>
     */
    private static function ids(iterable $keys): array
    {
        $ids = [];
        foreach ($keys as $key) {
            $ids[] = $key->id;
        }

        return $ids;
    }

    private static function listed(string $id): string
    {
        return \sprintf(self::LISTED, $id);
    }
}
