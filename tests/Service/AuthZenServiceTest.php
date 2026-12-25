<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\AuthZen\AuthZenDecision;
use Permit\AuthZen\AuthZenEvaluation;
use Permit\AuthZen\AuthZenResource;
use Permit\AuthZen\AuthZenSubject;
use Permit\ClientOptions;
use Permit\Exception\ForbiddenException;
use Permit\Exception\TimeoutException;
use Permit\Exception\UnexpectedResponseException;
use Permit\Permit;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** What the calls of AuthZEN have in common with the other checks is in DecisionsTest. */
final class AuthZenServiceTest extends ServiceTestCase
{
    private const string PERSONAL = 'canary@example.com';
    private const string QUESTION = '{"subject":{"type":"user","id":"ann"},'
        . '"action":{"name":"read"},"resource":{"type":"document","id":"budget"}}';
    private const string SEARCH = '/access/v1/search/';

    #[Test]
    public function readsTheMetadata(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"policy_decision_point":"http://pdp","access_evaluation_endpoint":"http://pdp/1",'
                . '"access_evaluations_endpoint":"http://pdp/2",'
                . '"search_subject_endpoint":"http://pdp/3",'
                . '"search_action_endpoint":"http://pdp/4",'
                . '"search_resource_endpoint":"http://pdp/5","added":[1]}',
        ));

        $metadata = $this->permit->authZen()->metadata();

        self::assertSame('http://pdp', $metadata->policyDecisionPoint);
        self::assertSame('http://pdp/1', $metadata->accessEvaluationEndpoint);
        self::assertSame('http://pdp/2', $metadata->accessEvaluationsEndpoint);
        self::assertSame('http://pdp/3', $metadata->searchSubjectEndpoint);
        self::assertSame('http://pdp/4', $metadata->searchActionEndpoint);
        self::assertSame('http://pdp/5', $metadata->searchResourceEndpoint);
        $this->assertSent('GET', '/.well-known/authzen-configuration');
    }

    #[Test]
    public function refusesMetadataWithoutAnAddress(): void
    {
        $this->assertUnexpected(
            '{"policy_decision_point":"http://pdp"}',
            static fn(Permit $permit): mixed => $permit->authZen()->metadata(),
        );
    }

    #[Test]
    public function returnsWhatThePdpDecides(): void
    {
        $this->server->then(
            StubServer::reply(200, '{"decision":true,"context":{"reason":"role"},"new":1}'),
            StubServer::reply(200, '{"decision":false,"context":null}'),
        );
        $authZen = $this->permit->authZen();

        $allowed = $authZen->evaluation(self::question());
        $denied = $authZen->evaluation(new AuthZenEvaluation(
            new AuthZenSubject('user', 'ann', ['email' => 'ann@example.com']),
            'a/b',
            new AuthZenResource('document', 'budget', 'acme', ['title' => 'Budget']),
            ['ip' => '1'],
        ));

        self::assertTrue($allowed->allowed);
        self::assertSame(['reason' => 'role'], $allowed->context);
        self::assertFalse($denied->allowed);
        self::assertSame([], $denied->context);
        $this->assertRequest(0, 'POST', '/access/v1/evaluation', self::QUESTION);
        $this->assertRequest(
            1,
            'POST',
            '/access/v1/evaluation',
            '{"subject":{"type":"user","id":"ann","properties":{"email":"ann@example.com"}},'
                . '"action":{"name":"a/b"},"resource":{"type":"document","id":"budget",'
                . '"properties":{"tenant":"acme","title":"Budget"}},"context":{"ip":"1"}}',
        );
    }

    /** @return iterable<string, array{string}> */
    public static function noDecisions(): iterable
    {
        yield from self::named([
            '{}',
            '{"decision":null}',
            '{"decision":"true"}',
            '{"decision":1}',
            '{"decision":[true]}',
            '{"Decision":true}',
            '{"allow":true}',
            '{"context":{"decision":true}}',
            '{"decision":false,"decision":true}',
            '{"decision":true,"context":[]}',
            '[{"decision":true}]',
        ]);
    }

    #[Test]
    #[DataProvider('noDecisions')]
    public function refusesAReplyThatIsNoDecision(string $reply): void
    {
        $this->assertUnexpected(
            $reply,
            static fn(Permit $permit): mixed => $permit->authZen()->evaluation(self::question()),
        );
        $this->assertUnexpected(
            "{\"evaluations\":[{$reply}]}",
            static fn(Permit $permit): mixed => $permit->authZen()->evaluations([
                self::question(),
            ]),
        );
    }

    #[Test]
    public function asksSeveralQuestionsAndKeepsTheirOrder(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"evaluations":[{"decision":false},{"decision":true}]}',
        ));
        $inAcme = new AuthZenResource('document', 'budget', 'acme');

        $decisions = $this->permit->authZen()->evaluations([
            new AuthZenEvaluation(new AuthZenSubject('user', 'ann'), 'read', $inAcme),
            self::question(),
        ]);

        self::assertSame([false, true], array_map(
            static fn(AuthZenDecision $decision): bool => $decision->allowed,
            $decisions,
        ));
        $first = str_replace(
            '"id":"budget"',
            '"id":"budget","properties":{"tenant":"acme"}',
            self::QUESTION,
        );
        $this->assertSent(
            'POST',
            '/access/v1/evaluations',
            "{\"evaluations\":[{$first}," . self::QUESTION . ']}',
        );
    }

    /** @return iterable<string, array{string}> */
    public static function otherEvaluations(): iterable
    {
        yield from self::named([
            '{}',
            '{"decision":true}',
            '{"evaluations":null}',
            '{"evaluations":[]}',
            '{"evaluations":[{"decision":true}]}',
            '{"evaluations":[{"decision":true},null]}',
            '{"evaluations":[{"decision":true},{"decision":true},{"decision":true}]}',
            '{"evaluations":{"0":{"decision":true},"1":{"decision":true}}}',
        ]);
    }

    #[Test]
    #[DataProvider('otherEvaluations')]
    public function refusesEvaluationsThatDoNotMatchTheQuestions(string $reply): void
    {
        $this->assertUnexpected(
            $reply,
            static fn(Permit $permit): mixed => $permit->authZen()->evaluations([
                self::question(),
                self::question(),
            ]),
        );
    }

    #[Test]
    public function saysHowManyDecisionsAreThere(): void
    {
        $this->server->then(StubServer::reply(200, '{"evaluations":[]}'));

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('the reply has 0 decisions for 1 questions');

        $this->permit->authZen()->evaluations([self::question()]);
    }

    #[Test]
    public function sendsNothingWithoutQuestions(): void
    {
        self::assertSame([], $this->permit->authZen()->evaluations([]));
        $this->assertNothingSent();
    }

    #[Test]
    public function refusesAListWithSomethingElseThanQuestions(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('evaluations[0] is a value of the type string');

        // @phpstan-ignore argument.type (PHP can't type a list, so the SDK checks it.)
        $this->permit->authZen()->evaluations(['read']);
    }

    // Searches

    #[Test]
    public function searchesSubjects(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"results":[{"type":"user","id":"b","properties":{"x":1}},{"type":"user","id":"a",'
                . '"properties":null}],"page":{}}',
        ));

        $found = $this->permit->authZen()->searchSubjects(
            'user',
            'read',
            new AuthZenResource('document', 'budget', 'acme'),
            ['ip' => '1'],
        );

        self::assertCount(2, $found);
        self::assertTrue($found[0]->equals(new AuthZenSubject('user', 'b', ['x' => 1])));
        self::assertTrue($found[1]->equals(new AuthZenSubject('user', 'a')));
        $this->assertSent(
            'POST',
            self::SEARCH . 'subject',
            '{"subject":{"type":"user"},"action":{"name":"read"},"resource":{"type":"document",'
                . '"id":"budget","properties":{"tenant":"acme"}},"context":{"ip":"1"}}',
        );
    }

    #[Test]
    public function searchesResources(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"results":[{"type":"document","id":"budget"}],"page":null}',
        ));

        $found = $this->permit->authZen()->searchResources(
            new AuthZenSubject('user', 'ann', ['x' => 1]),
            'read',
            'document',
            ['ip' => '1'],
        );

        self::assertCount(1, $found);
        self::assertTrue($found[0]->equals(new AuthZenResource('document', 'budget')));
        $this->assertSent(
            'POST',
            self::SEARCH . 'resource',
            '{"subject":{"type":"user","id":"ann","properties":{"x":1}},'
                . '"action":{"name":"read"},"resource":{"type":"document"},"context":{"ip":"1"}}',
        );
    }

    #[Test]
    public function searchesActions(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"results":[{"name":"document:read"},{"name":"document:edit"}],'
                . '"page":{"next_token":null}}',
        ));

        $found = $this->permit->authZen()->searchActions(
            new AuthZenSubject('user', 'ann'),
            new AuthZenResource('document', 'budget'),
            ['ip' => '1'],
        );

        self::assertSame(['document:read', 'document:edit'], $found);
        $this->assertSent(
            'POST',
            self::SEARCH . 'action',
            '{"subject":{"type":"user","id":"ann"},"resource":{"type":"document","id":"budget"},'
                . '"context":{"ip":"1"}}',
        );
    }

    /** @return iterable<string, array{string}> */
    public static function tenantAttributes(): iterable
    {
        yield from self::named(['"globex"', '{"name":"globex"}', '["globex"]', '1', 'null']);
    }

    #[Test]
    #[DataProvider('tenantAttributes')]
    public function leavesOutAStoredAttributeThatWouldBeTheTenant(string $attribute): void
    {
        $this->server->then(
            StubServer::reply(
                200,
                '{"results":[{"type":"document","id":"budget","properties":{"Tenant":"a",'
                    . "\"\\u0074enant\":{$attribute},\"owner\":{\"tenant\":\"b\"}}}]}",
            ),
            StubServer::reply(200, '{"decision":true}'),
        );
        $authZen = $this->permit->authZen();
        $ann = new AuthZenSubject('user', 'ann');

        [$found] = $authZen->searchResources($ann, 'read', 'document');
        $authZen->evaluation(new AuthZenEvaluation($ann, 'read', $found));

        self::assertNull($found->tenant);
        self::assertSame(['Tenant' => 'a', 'owner' => ['tenant' => 'b']], $found->properties);
        $this->assertRequest(1, 'POST', '/access/v1/evaluation', str_replace(
            '"id":"budget"',
            '"id":"budget","properties":{"Tenant":"a","owner":{"tenant":"b"}}',
            self::QUESTION,
        ));
    }

    #[Test]
    public function takesStoredAttributesWithAnyNames(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"results":[{"type":"user","id":"ann","properties":{"0":"a","1":"b"}}]}',
        ));

        [$found] = $this->permit->authZen()->searchSubjects(
            'user',
            'read',
            new AuthZenResource('document'),
        );

        self::assertSame(
            '{"type":"user","id":"ann","properties":{"0":"a","1":"b"}}',
            json_encode($found),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function otherResults(): iterable
    {
        yield from self::named([
            '{}',
            '[]',
            '{"results":null}',
            '{"results":{}}',
            '{"results":[null]}',
            '{"results":[{}]}',
            '{"results":["a"]}',
            '{"results":[{"type":"document"}]}',
            '{"results":[{"id":"a"}]}',
            '{"results":[{"type":"","id":"a"}]}',
            '{"results":[{"type":"document","id":" "}]}',
            '{"results":[{"type":"document","id":"a","properties":[]}]}',
            '{"results":[{"name":null}]}',
            '{"results":[],"page":[]}',
            '{"results":[],"page":{"next_token":1}}',
        ]);
    }

    #[Test]
    #[DataProvider('otherResults')]
    public function refusesOtherResults(string $reply): void
    {
        foreach (self::searches() as $search) {
            $this->assertUnexpected($reply, $search);
        }
    }

    #[Test]
    public function readsEveryPageOfASearch(): void
    {
        foreach (self::searches() as $route => $search) {
            $before = \count($this->server->requests());
            $this->server->then(
                StubServer::reply(200, self::page('a', '{"next_token":"t 1/\u00e9"}')),
                StubServer::reply(200, '{"results":[],"page":{"next_token":"t2"}}'),
                StubServer::reply(200, self::page('b', '{"next_token":""}')),
            );

            self::assertCount(2, $search($this->permit), $route);

            $sent = array_slice($this->server->requests(), $before);
            self::assertCount(3, $sent);
            foreach ([null, 't 1/é', 't2'] as $index => $token) {
                $question = substr($sent[0]['body'], 0, -1);
                $page = $token === null ? '' : ",\"page\":{\"next_token\":\"{$token}\"}";
                self::assertSame(self::SEARCH . $route, $sent[$index]['target']);
                self::assertStringContainsString('"tenant":"acme"', $sent[$index]['body']);
                self::assertSame(
                    "{$question}{$page}}",
                    $sent[$index]['body'],
                );
            }
        }
    }

    #[Test]
    public function refusesPagesThatNeverEnd(): void
    {
        foreach (self::searches() as $search) {
            $first = StubServer::reply(200, self::page('a', '{"next_token":"t1"}'));
            $this->server->then(
                $first,
                StubServer::reply(200, self::page('b', '{"next_token":"t2"}')),
                $first,
            );
            try {
                $search($this->permit);
                self::fail('The search ended.');
            } catch (UnexpectedResponseException $e) {
                self::assertStringEndsWith(
                    ': the reply names a next page that it named before',
                    $e->getMessage(),
                );
            }
        }
    }

    #[Test]
    public function returnsNothingIfALaterPageFails(): void
    {
        foreach (self::searches() as $search) {
            $this->server->then(
                StubServer::reply(200, self::page('a', '{"next_token":"t1"}')),
                StubServer::reply(403, '{}'),
            );
            try {
                $search($this->permit);
                self::fail('The error was not thrown.');
            } catch (ForbiddenException $e) {
                self::assertSame(403, $e->status);
            }
        }
    }

    #[Test]
    public function oneTimeLimitCoversEveryPage(): void
    {
        $pages = ['{"next_token":"t1"}' => 0.2, '{"next_token":"t2"}' => 0.2, '{}' => 0.9];
        foreach ($pages as $page => $seconds) {
            $reply = StubServer::reply(200, self::page('a', $page));
            $this->server->then(StubServer::delayed($seconds, $reply));
        }
        $permit = $this->with(new ClientOptions(timeout: 1.0));

        try {
            $permit->authZen()->searchActions(
                new AuthZenSubject('user', 'ann'),
                new AuthZenResource('document'),
            );
            self::fail('The search did not end.');
        } catch (TimeoutException $e) {
            self::assertStringContainsString('within 1000 ms', $e->getMessage());
        }
    }

    // Requests

    #[Test]
    public function neverSendsTheDefaultTenant(): void
    {
        $this->server->then(StubServer::reply(200, '{"decision":true}'));

        $this->with(new ClientOptions(defaultTenant: 'acme'))
            ->authZen()
            ->evaluation(self::question());

        $this->assertSent('POST', '/access/v1/evaluation', self::QUESTION);
    }

    #[Test]
    public function mergesTheContextOfTheClientWithThatOfEachQuestion(): void
    {
        $this->server->then(
            StubServer::reply(200, '{"evaluations":[{"decision":true},{"decision":true}]}'),
            StubServer::reply(200, '{"results":[]}'),
        );
        $options = new ClientOptions(context: ['a' => 1, 'o' => ['x' => 1]]);
        $authZen = $this->with($options)->authZen();
        $question = self::question();

        $authZen->evaluations([
            new AuthZenEvaluation($question->subject, 'read', $question->resource, [
                'o' => ['y' => 2],
            ]),
            $question,
        ]);
        $authZen->searchActions($question->subject, $question->resource, ['a' => 2]);

        $body = substr(self::QUESTION, 0, -1) . ',"context":';
        $this->assertRequest(
            0,
            'POST',
            '/access/v1/evaluations',
            "{\"evaluations\":[{$body}{\"a\":1,\"o\":{\"x\":1,\"y\":2}}},"
                . "{$body}{\"a\":1,\"o\":{\"x\":1}}}]}",
        );
        self::assertStringContainsString(
            '"context":{"a":2,"o":{"x":1}}',
            $this->server->requests()[1]['body'],
        );
    }

    /** @return iterable<string, array{\Closure(Permit): mixed, string}> */
    public static function refusedCalls(): iterable
    {
        $ann = new AuthZenSubject('user', 'ann');
        $budget = new AuthZenResource('document', 'budget');
        $listed = new AuthZenSubject('user', 'ann', ['a']);

        yield 'a subject type' => [
            static fn(Permit $permit): mixed
                => $permit->authZen()->searchSubjects(' ', 'read', $budget),
            'subject type is blank.',
        ];
        yield 'an action for subjects' => [
            static fn(Permit $permit): mixed
                => $permit->authZen()->searchSubjects('user', '', $budget),
            'action is blank.',
        ];
        yield 'an action for resources' => [
            static fn(Permit $permit): mixed
                => $permit->authZen()->searchResources($ann, ' ', 'document'),
            'action is blank.',
        ];
        yield 'a resource type' => [
            static fn(Permit $permit): mixed
                => $permit->authZen()->searchResources($ann, 'read', ' '),
            'resource type is blank.',
        ];
        yield 'a resource type with a key' => [
            static fn(Permit $permit): mixed
                => $permit->authZen()->searchResources($ann, 'read', 'document:budget'),
            'The resource type has a colon. Give the ID as its own argument.',
        ];
        yield 'a context' => [
            static fn(Permit $permit): mixed
                // @phpstan-ignore argument.type (A list has to be refused. It has no names.)
                => $permit->authZen()->searchActions($ann, $budget, ['a']),
            'context is a list. Give each value a name.',
        ];
        yield 'the properties of a subject' => [
            static fn(Permit $permit): mixed
                => $permit->authZen()->evaluation(new AuthZenEvaluation($listed, 'read', $budget)),
            'subject properties is a list. Give each value a name.',
        ];
        yield 'the properties of a resource with a tenant' => [
            static fn(Permit $permit): mixed => $permit->authZen()->searchSubjects(
                'user',
                'read',
                new AuthZenResource('document', tenant: 'acme', properties: ['a']),
            ),
            'resource properties is a list. Give each value a name.',
        ];
    }

    /** @param \Closure(Permit): mixed $call */
    #[Test]
    #[DataProvider('refusedCalls')]
    public function refusesWhatNamesNothing(\Closure $call, string $message): void
    {
        try {
            $call($this->permit);
            self::fail('Nothing was refused.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame($message, $e->getMessage());
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function keepsPersonalDataOutOfATrace(): void
    {
        $permit = $this->permit;
        $data = ['a' => self::PERSONAL];
        $subject = new AuthZenSubject('user', 'ann', $data);
        $resource = new AuthZenResource('document', properties: $data);
        $question = new AuthZenEvaluation($subject, 'read', $resource, $data);
        $this->server->then(...array_fill(0, 5, StubServer::reply(500, '{}')));
        $calls = [
            static fn(): mixed => $permit->authZen()->evaluation($question),
            static fn(): mixed => $permit->authZen()->evaluations([$question]),
            static fn(): mixed => $permit->authZen()->searchSubjects(
                'user',
                'read',
                $resource,
                $data,
            ),
            static fn(): mixed => $permit->authZen()->searchResources(
                $subject,
                'read',
                'document',
                $data,
            ),
            static fn(): mixed => $permit->authZen()->searchActions($subject, $resource, $data),
        ];
        foreach ($calls as $call) {
            $trace = Values::trace($call);
            self::assertStringContainsString('ServerException', $trace);
            self::assertStringNotContainsString(self::PERSONAL, $trace);
            self::assertStringNotContainsString(Values::SECRET, $trace);
        }
    }

    /**
     * Every search, by the last part of its path. Each request has the tenant acme.
     *
     * @return array<string, \Closure(Permit): array<array-key, mixed>>
     */
    private static function searches(): array
    {
        $ann = new AuthZenSubject('user', 'ann', ['tenant' => 'acme']);
        $budget = new AuthZenResource('document', 'budget', 'acme');

        return [
            'subject' => static fn(Permit $permit): array
                => $permit->authZen()->searchSubjects('user', 'read', $budget),
            'resource' => static fn(Permit $permit): array
                => $permit->authZen()->searchResources($ann, 'read', 'document'),
            'action' => static fn(Permit $permit): array
                => $permit->authZen()->searchActions($ann, $budget),
        ];
    }

    /** Returns a page that each search accepts. */
    private static function page(string $id, string $page): string
    {
        return "{\"results\":[{\"type\":\"document\",\"id\":\"{$id}\",\"name\":\"{$id}\"}],"
            . "\"page\":{$page}}";
    }

    private static function question(): AuthZenEvaluation
    {
        return new AuthZenEvaluation(
            new AuthZenSubject('user', 'ann'),
            'read',
            new AuthZenResource('document', 'budget'),
        );
    }

    private function with(ClientOptions $options): Permit
    {
        return new Permit(Values::SECRET, $this->server->url, $this->server->url, $options);
    }

    /** @param \Closure(Permit): mixed $call */
    private function assertUnexpected(string $reply, \Closure $call): void
    {
        $this->server->then(StubServer::reply(200, $reply));
        try {
            $result = $call($this->permit);
        } catch (UnexpectedResponseException $e) {
            self::assertSame(200, $e->status);

            return;
        }
        self::fail("The call accepted {$reply} and returned " . json_encode($result));
    }

    /**
     * @param list<string> $values
     * @return iterable<string, array{string}>
     */
    private static function named(array $values): iterable
    {
        foreach ($values as $value) {
            yield $value => [$value];
        }
    }
}
