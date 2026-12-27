<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Model\ElementsConfigCreate;
use Permit\Model\ElementsConfigRead;
use Permit\Model\ElementsConfigUpdate;
use Permit\Model\ElementsType;
use Permit\Model\WebhookCreateWithElements;
use Permit\Model\WebhookUpdate;
use Permit\Permit;
use Permit\Secret;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ElementsConfigsServiceTest extends ServiceTestCase
{
    private const string CONFIGS = '/v2/elements/p/e/config';
    private const string CONFIG = '{"key":"%s","id":"1","name":"Members",'
        . '"elements_type":"user_management","is_active":true,"settings":{},'
        . '"roles_to_levels":{"LEVEL_1":[{"id":"2","key":"admin","name":"Admin",'
        . '"resource_id":"3"}]},"organization_id":"o","project_id":"p","environment_id":"e",'
        . '"created_at":"2026-01-01T00:00:00Z","updated_at":"2026-01-01T00:00:00Z"}';

    /** A URL that lets anyone who knows it call the webhook. */
    private const string URL = 'https://hook.example/opaque-path';
    private const string TOKEN = 'opaque-token';

    #[Test]
    public function readsAPageOfTheConfigurations(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::config('members') . '],"total_count":7,"page_count":4}',
        ));

        $page = $this->permit->elementsConfigs()->list(page: 2, perPage: 1);

        self::assertSame(['members'], self::keys($page));
        self::assertSame([2, 7, 4], [$page->page, $page->totalCount, $page->pageCount]);
        self::assertSame('admin', $page->items[0]->rolesToLevels['LEVEL_1'][0]->key);
        $this->assertSent('GET', self::CONFIGS . '?page=2&per_page=1');
    }

    #[Test]
    public function readsAllConfigurationsPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::config('members') . ']'),
            StubServer::reply(200, '[' . self::config('logs') . ']'),
            StubServer::reply(200, '[]'),
        );

        $configs = $this->permit->elementsConfigs()->all();

        self::assertSame(['members', 'logs'], self::keys($configs));
        $this->assertRequest(0, 'GET', self::CONFIGS . '?page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::CONFIGS . '?page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::CONFIGS . '?page=3&per_page=100');
    }

    #[Test]
    public function readsAConfiguration(): void
    {
        $this->server->then(StubServer::reply(200, self::config('a b')));

        self::assertSame('a b', $this->permit->elementsConfigs()->get('a b')->key);
        $this->assertSent('GET', self::CONFIGS . '/a%20b');
    }

    #[Test]
    public function createsAConfiguration(): void
    {
        $this->server->then(StubServer::reply(200, self::config('members')));

        $config = $this->permit->elementsConfigs()->create(self::newConfig());

        self::assertSame('members', $config->key);
        $this->assertSent(
            'POST',
            self::CONFIGS,
            '{"key":"members","name":"Members","elements_type":"user_management",'
                . '"settings":{"theme":"dark"},"roles_to_levels":{"LEVEL_1":["admin"]},'
                . '"webhook":{"url":"https://hook.example/opaque-path",'
                . '"bearer_token":"opaque-token"}}',
        );
    }

    /** The API removes the token that such a webhook has. */
    #[Test]
    public function changesAWebhookToOneWithoutAToken(): void
    {
        $this->server->then(StubServer::reply(200, self::config('a b')));

        $update = new ElementsConfigUpdate(
            ['HIDDEN' => ['admin']],
            webhook: new WebhookUpdate(self::URL),
        );
        $config = $this->permit->elementsConfigs()->update('a b', $update);

        self::assertSame('a b', $config->key);
        $this->assertSent(
            'PATCH',
            self::CONFIGS . '/a%20b',
            '{"roles_to_levels":{"HIDDEN":["admin"]},'
                . '"webhook":{"url":"https://hook.example/opaque-path"}}',
        );
    }

    /** The path of this call has no "config" before the key. */
    #[Test]
    public function deletesAConfiguration(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->elementsConfigs()->delete('a b');

        $this->assertSent('DELETE', '/v2/elements/p/e/a%20b');
    }

    /** @return iterable<string, array{\Closure(Permit): mixed}> */
    public static function calls(): iterable
    {
        yield 'create' => [
            static fn(Permit $permit): mixed => $permit->elementsConfigs()->create(
                self::newConfig(),
            ),
        ];
        yield 'update' => [
            static fn(Permit $permit): mixed => $permit->elementsConfigs()->update(
                'members',
                new ElementsConfigUpdate(
                    [],
                    webhook: new WebhookUpdate(self::URL, new Secret(self::TOKEN)),
                ),
            ),
        ];
    }

    /** @param \Closure(Permit): mixed $call */
    #[Test]
    #[DataProvider('calls')]
    public function hidesTheWebhookThatAnErrorRepeats(\Closure $call): void
    {
        $text = 'cannot send ' . self::TOKEN . ' to ' . self::URL;
        $error = StubServer::reply(400, json_encode(
            ['message' => $text, 'additional_info' => ['input' => $text]],
            JSON_THROW_ON_ERROR,
        ));
        $this->server->then($error, $error);

        try {
            $call($this->permit);
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame('cannot send [REDACTED] to [REDACTED]', $e->detail);
            self::assertSame(
                ['input' => 'cannot send [REDACTED] to [REDACTED]'],
                $e->additionalInfo,
            );
        }
        $permit = $this->permit;
        $trace = Values::trace(static fn(): mixed => $call($permit));
        self::assertStringNotContainsString(self::TOKEN, $trace);
        self::assertStringNotContainsString(self::URL, $trace);
    }

    private static function newConfig(): ElementsConfigCreate
    {
        return new ElementsConfigCreate(
            'members',
            'Members',
            ElementsType::UserManagement,
            ['theme' => 'dark'],
            ['LEVEL_1' => ['admin']],
            webhook: new WebhookCreateWithElements(self::URL, new Secret(self::TOKEN)),
        );
    }

    /**
     * @param iterable<ElementsConfigRead> $configs
     * @return list<string>
     */
    private static function keys(iterable $configs): array
    {
        $keys = [];
        foreach ($configs as $config) {
            $keys[] = $config->key;
        }

        return $keys;
    }

    private static function config(string $key): string
    {
        return \sprintf(self::CONFIG, $key);
    }
}
