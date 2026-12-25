<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Model\PdpConfigRead;
use Permit\Model\PdpDataRefreshRequest;
use Permit\RetryPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\Test;

final class PdpsServiceTest extends ServiceTestCase
{
    private const string CONFIGS = '/v2/pdps/p/e/configs';
    private const string CONFIG = '{"id":"%s","organization_id":"o","project_id":"p",'
        . '"environment_id":"e","name":"main","num_shards":3,"client_secret":"'
        . Values::SECRET . '","opal_server_access_token":"' . Values::SECRET . '"}';
    private const string REFRESHED = '{"update_id":"u1","pdp_ids":["c1"]}';

    #[Test]
    public function readsAPageOfTheConfigurationsWithoutTheirKeys(): void
    {
        $this->server->then(StubServer::reply(200, '[' . self::config('c1') . ']'));

        $page = $this->permit->pdps()->list(page: 2, perPage: 5);

        self::assertSame(['c1'], self::ids($page));
        self::assertSame(['main', 3], [$page->items[0]->name, $page->items[0]->numShards]);
        foreach (Values::forms($page) as $form => $text) {
            self::assertStringNotContainsString(Values::SECRET, $text, $form);
        }
        $this->assertSent('GET', self::CONFIGS . '?page=2&per_page=5');
    }

    #[Test]
    public function readsAllConfigurationsPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::config('c1') . ']'),
            StubServer::reply(200, '[' . self::config('c2') . ']'),
            StubServer::reply(200, '[]'),
        );

        self::assertSame(['c1', 'c2'], self::ids($this->permit->pdps()->all()));
        $this->assertRequest(0, 'GET', self::CONFIGS . '?page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::CONFIGS . '?page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::CONFIGS . '?page=3&per_page=100');
    }

    #[Test]
    public function refreshesEveryPdp(): void
    {
        $this->server->then(StubServer::reply(200, self::REFRESHED));

        $refresh = $this->permit->pdps()->refresh(new PdpDataRefreshRequest('import'));

        self::assertSame('u1', $refresh->updateId);
        self::assertSame(['c1'], $refresh->pdpIds);
        $this->assertSent('POST', self::CONFIGS . '/refresh', '{"reason":"import"}');
    }

    #[Test]
    public function refreshesAShardOfOnePdp(): void
    {
        $this->server->then(StubServer::reply(200, self::REFRESHED));

        $refresh = $this->permit->pdps()->refreshPdp('a b', new PdpDataRefreshRequest(shardId: 0));

        self::assertSame('u1', $refresh->updateId);
        $this->assertSent('POST', self::CONFIGS . '/a%20b/refresh', '{"shard_id":0}');
    }

    /** A second refresh only makes the PDPs read the same data again. */
    #[Test]
    public function refreshesAgainAfterALostReply(): void
    {
        $refreshed = StubServer::reply(200, self::REFRESHED);
        $this->server->then(StubServer::drop(), $refreshed, StubServer::drop(), $refreshed);
        $pdps = $this->client(retry: new RetryPolicy(1, 0.0))->pdps();

        $pdps->refresh(new PdpDataRefreshRequest());
        $pdps->refreshPdp('c1', new PdpDataRefreshRequest());

        self::assertCount(4, $this->server->requests());
        $this->assertRequest(1, 'POST', self::CONFIGS . '/refresh', '{}');
        $this->assertRequest(3, 'POST', self::CONFIGS . '/c1/refresh', '{}');
    }

    /**
     * @param iterable<PdpConfigRead> $configs
     * @return list<string>
     */
    private static function ids(iterable $configs): array
    {
        $ids = [];
        foreach ($configs as $config) {
            $ids[] = $config->id;
        }

        return $ids;
    }

    private static function config(string $id): string
    {
        return \sprintf(self::CONFIG, $id);
    }
}
