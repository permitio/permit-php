<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\ClientOptions;
use Permit\Exception\ServerException;
use Permit\Exception\TimeoutException;
use Permit\Exception\UnauthorizedException;
use Permit\Exception\UnexpectedResponseException;
use Permit\Permit;
use Permit\RetryPolicy;
use Permit\Scope;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ScopeSourceTest extends TestCase
{
    private const string LOOKUP = '/v2/api-key/scope';
    private const string SCOPE = '{"organization_id":"o","project_id":"p","environment_id":"e",'
        . '"a_later_field":1}';

    private StubServer $server;

    protected function setUp(): void
    {
        $this->server = new StubServer();
    }

    #[Test]
    public function looksUpTheScopeOfTheKeyOnce(): void
    {
        $this->server->then(
            StubServer::reply(200, self::SCOPE),
            StubServer::reply(204),
            StubServer::reply(204),
        );
        $permit = $this->permit();

        $permit->users()->delete('a');
        $permit->users()->delete('b');

        self::assertEquals(new Scope('p', 'e'), $permit->getScope());
        self::assertSame(
            [self::LOOKUP, '/v2/facts/p/e/users/a', '/v2/facts/p/e/users/b'],
            $this->targets(),
        );
    }

    #[Test]
    public function sharesALookupWithTheClientsOfTheSameScope(): void
    {
        $this->server->then(StubServer::reply(200, self::SCOPE));
        $permit = $this->permit();
        $other = $permit->withTimeout(5.0);

        self::assertEquals(new Scope('p', 'e'), $other->getScope());
        self::assertEquals(new Scope('p', 'e'), $permit->getScope());
        self::assertEquals(new Scope('p', 'e'), $other->withTimeout(1.0)->getScope());

        self::assertSame([self::LOOKUP], $this->targets());
    }

    #[Test]
    public function needsNoLookupForAGivenScope(): void
    {
        $permit = $this->permit(new ClientOptions(scope: new Scope('p')));

        self::assertEquals(new Scope('p'), $permit->getScope());
        self::assertEquals(new Scope('q', 'f'), $permit->withScope('q', 'f')->getScope());
        self::assertEquals(new Scope('q'), $this->permit()->withScope('q')->getScope());

        self::assertSame([], $this->targets());
    }

    #[Test]
    public function doesNotKeepAFailure(): void
    {
        $this->server->then(
            StubServer::reply(401, '{}'),
            StubServer::reply(200, '[]'),
            StubServer::reply(200, self::SCOPE),
        );
        $permit = $this->permit();

        foreach ([UnauthorizedException::class, UnexpectedResponseException::class] as $class) {
            try {
                $permit->users()->delete('a');
                self::fail('The error was not thrown.');
            } catch (UnauthorizedException|UnexpectedResponseException $e) {
                self::assertSame($class, $e::class);
                self::assertSame('get_api_key_scope', $e->operation);
            }
        }

        self::assertEquals(new Scope('p', 'e'), $permit->getScope());
        self::assertSame([self::LOOKUP, self::LOOKUP, self::LOOKUP], $this->targets());
    }

    /** @return iterable<string, array{string, Scope}> */
    public static function scopes(): iterable
    {
        yield 'of an organization' => [
            '{"organization_id":"o","project_id":null,"environment_id":null}',
            new Scope(null),
        ];
        yield 'of an organization, without the other names' => [
            '{"organization_id":"o"}',
            new Scope(null),
        ];
        yield 'of a project' => ['{"organization_id":"o","project_id":"p"}', new Scope('p')];
    }

    #[Test]
    #[DataProvider('scopes')]
    public function readsAScopeWithLessThanAnEnvironment(string $body, Scope $scope): void
    {
        $this->server->then(StubServer::reply(200, $body));

        self::assertEquals($scope, $this->permit()->getScope());
    }

    /** @return iterable<string, array{string, string}> */
    public static function repliesOfNoUse(): iterable
    {
        yield 'no organization' => ['{}', 'reply.organization_id is missing'];
        yield 'a number' => ['5', 'reply is not an object'];
        yield 'another type' => [
            '{"organization_id":"o","project_id":5}',
            'reply.project_id is not a text',
        ];
        yield 'a key that is no part of a URL' => [
            '{"organization_id":"o","project_id":"../private"}',
            'reply has a key that cannot be a part of a URL',
        ];
        yield 'an environment without its project' => [
            '{"organization_id":"o","project_id":null,"environment_id":"e"}',
            'reply has an environment and no project',
        ];
        yield 'an empty key' => [
            '{"organization_id":"o","project_id":"p","environment_id":""}',
            'reply has a key that cannot be a part of a URL',
        ];
    }

    #[Test]
    #[DataProvider('repliesOfNoUse')]
    public function refusesAReplyOfNoUse(string $body, string $why): void
    {
        $this->server->then(StubServer::reply(200, $body));

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage(
            'get_api_key_scope: unexpected reply with status 200 from the Permit API at'
                . " {$this->server->url}: {$why}",
        );

        $this->permit()->getScope();
    }

    #[Test]
    public function doesNotKeepAScopeOfNoUse(): void
    {
        $this->server->then(
            StubServer::reply(200, '{"organization_id":"o","environment_id":"e"}'),
            StubServer::reply(200, self::SCOPE),
        );
        $permit = $this->permit();

        try {
            $permit->getScope();
            self::fail('The error was not thrown.');
        } catch (UnexpectedResponseException) {
            self::assertEquals(new Scope('p', 'e'), $permit->getScope());
        }
    }

    /** @return iterable<string, array{Scope, string}> */
    public static function scopesWithoutAPart(): iterable
    {
        yield 'no environment' => [new Scope('p'), 'environment'];
        yield 'no project' => [new Scope(null), 'project'];
    }

    #[Test]
    #[DataProvider('scopesWithoutAPart')]
    public function refusesACallThatNeedsMore(Scope $scope, string $part): void
    {
        $body = ['organization_id' => 'o', 'project_id' => $scope->project];
        $this->server->then(StubServer::reply(200, (string) json_encode($body)));

        $this->expectExceptionObject(new \InvalidArgumentException(
            "delete_user needs the {$part}, and neither the API key nor the scope of this client"
                . ' has one. Use withScope to choose it.',
        ));

        $this->permit()->users()->delete('a');
    }

    #[Test]
    public function repeatsALookupAsAnyRead(): void
    {
        $this->server->then(
            StubServer::reply(500),
            StubServer::reply(200, self::SCOPE),
            StubServer::reply(500),
            StubServer::reply(500),
        );
        $options = new ClientOptions(retry: new RetryPolicy(1, 0.0));

        self::assertEquals(new Scope('p', 'e'), $this->permit($options)->getScope());

        $this->expectException(ServerException::class);
        $this->permit($options)->getScope();
    }

    #[Test]
    public function countsForTheTimeLimitOfTheCall(): void
    {
        $this->server->then(
            StubServer::delayed(0.3, StubServer::reply(200, self::SCOPE)),
            StubServer::delayed(0.8, StubServer::reply(204)),
        );

        $this->expectException(TimeoutException::class);
        $this->expectExceptionMessage('delete_user: no complete reply from the Permit API');

        $this->permit(new ClientOptions(timeout: 1.0))->users()->delete('a');
    }

    #[Test]
    public function endsAtTheTimeLimitOfTheApi(): void
    {
        $this->server->then(StubServer::stall());

        $this->expectException(TimeoutException::class);
        $this->expectExceptionMessage(
            "get_api_key_scope: no complete reply from the Permit API at {$this->server->url}"
                . ' within 100 ms.',
        );

        $this->permit(new ClientOptions(apiTimeout: 0.1))->getScope();
    }

    #[Test]
    public function checksAKeyBeforeTheLookup(): void
    {
        try {
            $this->permit()->users()->delete('a/b');
            self::fail('The key was not refused.');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $this->targets());
        }
    }

    private function permit(?ClientOptions $options = null): Permit
    {
        $options ??= new ClientOptions(retry: RetryPolicy::none());

        return new Permit('key-0123456789', $this->server->url, $this->server->url, $options);
    }

    /** @return list<string> */
    private function targets(): array
    {
        return array_column($this->server->requests(), 'target');
    }
}
