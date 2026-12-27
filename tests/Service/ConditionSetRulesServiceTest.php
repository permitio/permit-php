<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\NotFoundException;
use Permit\Exception\ServerException;
use Permit\Filter\ConditionSetRuleFilter;
use Permit\Model\ConditionSetRuleCreate;
use Permit\Model\ConditionSetRuleRead;
use Permit\Model\ConditionSetRuleRemove;
use Permit\RetryPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ConditionSetRulesServiceTest extends ServiceTestCase
{
    private const string RULES = '/v2/facts/p/e/set_rules';
    private const string BODY = '{"user_set":"adults","permission":"document:read",'
        . '"resource_set":"drafts"}';
    private const string RULE = '{"key":"%s","user_set":"adults","permission":"document:read",'
        . '"resource_set":"drafts","id":"1","organization_id":"o","project_id":"p",'
        . '"environment_id":"e","created_at":"2026-01-02T03:04:05",'
        . '"updated_at":"2026-01-02T03:04:05Z"}';

    #[Test]
    public function readsAPageOfTheRules(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '[' . self::rule('one') . ',' . self::rule('two') . ']',
        ));

        $page = $this->permit->conditionSetRules()->list(
            new ConditionSetRuleFilter(userSet: 'a&b'),
            page: 2,
            perPage: 2,
        );

        self::assertSame(['one', 'two'], self::keys($page));
        self::assertSame([2, null, null], [$page->page, $page->totalCount, $page->pageCount]);
        $this->assertSent('GET', self::RULES . '?user_set=a%26b&page=2&per_page=2');
    }

    /** @return iterable<string, array{ConditionSetRuleFilter, string}> */
    public static function filters(): iterable
    {
        yield 'nothing' => [new ConditionSetRuleFilter(), ''];
        yield 'everything' => [
            new ConditionSetRuleFilter('adults', 'read', 'drafts'),
            'user_set=adults&permission=read&resource_set=drafts&',
        ];
    }

    #[Test]
    #[DataProvider('filters')]
    public function sendsAFilter(ConditionSetRuleFilter $filter, string $query): void
    {
        $this->server->then(StubServer::reply(200, '[]'));

        $this->permit->conditionSetRules()->list($filter);

        $this->assertSent('GET', self::RULES . "?{$query}page=1");
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function refusedFilters(): iterable
    {
        foreach (['userSet', 'permission', 'resourceSet'] as $name) {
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
            $this->permit->conditionSetRules()->list(new ConditionSetRuleFilter(...$values));
            self::fail('The filter was not refused.');
        } catch (\TypeError) {
            $this->assertNothingSent();
        }
    }

    #[Test]
    public function readsAllRulesPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(200, '[' . self::rule('one') . ',' . self::rule('two') . ']'),
            StubServer::reply(200, '[' . self::rule('three') . ']'),
            StubServer::reply(200, '[]'),
        );

        $rules = $this->permit->conditionSetRules()->all(
            new ConditionSetRuleFilter(userSet: 'adults'),
        );

        $this->assertNothingSent();
        self::assertSame(['one', 'two', 'three'], self::keys($rules));
        $this->assertRequest(0, 'GET', self::RULES . '?user_set=adults&page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::RULES . '?user_set=adults&page=2&per_page=100');
        $this->assertRequest(2, 'GET', self::RULES . '?user_set=adults&page=3&per_page=100');
    }

    #[Test]
    public function returnsEachRuleThatTheApiCreated(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '[' . self::rule('one') . ',' . self::rule('two') . ']',
        ));

        $rules = $this->permit->conditionSetRules()->create(
            new ConditionSetRuleCreate('adults', 'document:read', 'drafts'),
        );

        self::assertSame(['one', 'two'], self::keys($rules));
        $this->assertSent('POST', self::RULES, self::BODY);
    }

    #[Test]
    public function doesNotCreateARuleTwice(): void
    {
        $this->server->then(StubServer::reply(503, '{}'));
        $permit = $this->client(retry: new RetryPolicy(3, 0.0));

        try {
            $permit->conditionSetRules()->create(
                new ConditionSetRuleCreate('adults', 'document:read', 'drafts'),
            );
            self::fail('The error was not thrown.');
        } catch (ServerException $e) {
            self::assertSame('assign_set_permissions', $e->operation);
        }
        $this->assertSent('POST', self::RULES, self::BODY);
    }

    #[Test]
    public function deletesARule(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->conditionSetRules()->delete(
            new ConditionSetRuleRemove('adults', 'document:read', 'drafts'),
        );

        $this->assertSent('DELETE', self::RULES, self::BODY);
    }

    /** With a body, the 404 can also be about a set, so it does not say that the rule is gone. */
    #[Test]
    public function reportsAMissingRuleAlsoAfterAFailure(): void
    {
        $this->server->then(
            StubServer::drop(),
            StubServer::reply(404, '{"error_code":"NOT_FOUND","message":"No such rule"}'),
        );
        $rules = $this->client(retry: new RetryPolicy(3, 0.0))->conditionSetRules();

        try {
            $rules->delete(new ConditionSetRuleRemove('adults', 'document:read', 'drafts'));
            self::fail('The error was not thrown.');
        } catch (NotFoundException $e) {
            self::assertSame('unassign_set_permissions', $e->operation);
        }
        self::assertCount(2, $this->server->requests());
    }

    #[Test]
    public function neverGoesThroughThePdp(): void
    {
        $this->server->then(StubServer::reply(200, '[]'));

        $this->client(factsViaPdp: true)->conditionSetRules()->list();

        $this->assertSent('GET', self::RULES . '?page=1');
    }

    /**
     * @param iterable<ConditionSetRuleRead> $rules
     * @return list<string>
     */
    private static function keys(iterable $rules): array
    {
        $keys = [];
        foreach ($rules as $rule) {
            $keys[] = $rule->key;
        }

        return $keys;
    }

    private static function rule(string $key): string
    {
        return \sprintf(self::RULE, $key);
    }
}
