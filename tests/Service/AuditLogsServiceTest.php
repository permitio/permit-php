<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Filter\AuditLogFilter;
use Permit\Model\AuditLogQueryType;
use Permit\Model\AuditLogRead;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class AuditLogsServiceTest extends ServiceTestCase
{
    private const string LOGS = '/v2/pdps/p/e/audit_logs';
    private const string LOG = '{"id":"%s","org_id":"o","project_id":"p","env_id":"e",'
        . '"timestamp":"2026-01-01T00:00:00Z","decision":false,"user_key":"ann",'
        . '"raw_data":{"decision_id":"d1"}}';

    #[Test]
    public function readsAPageOfTheAuditLogs(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::log('l1') . ',' . self::log('l2') . '],"total_count":20000,'
                . '"page_count":4000,"pagination_count":10000}',
        ));

        $page = $this->permit->auditLogs()->list(page: 2, perPage: 5);

        self::assertSame(['l1', 'l2'], self::ids($page));
        self::assertSame([2, 20000, 4000], [$page->page, $page->totalCount, $page->pageCount]);
        self::assertFalse($page->items[0]->decision);
        $this->assertSent('GET', self::LOGS . '?page=2&per_page=5');
    }

    /** @return iterable<string, array{AuditLogFilter, string}> */
    public static function filters(): iterable
    {
        yield 'nothing' => [new AuditLogFilter(), ''];
        yield 'everything' => [
            new AuditLogFilter(
                'c1',
                ['a b', 'bob@example.com'],
                false,
                ['document', 'folder'],
                't&1',
                'read',
                new \DateTimeImmutable('2026-01-01T00:00:00Z'),
                new \DateTimeImmutable('2026-01-01T00:01:00Z'),
                AuditLogQueryType::GetUserPermissions,
            ),
            'pdp_id=c1&users=a%20b&users=bob%40example.com&decision=false&resources=document'
                . '&resources=folder&tenant=t%261&action=read&timestamp_from=1767225600'
                . '&timestamp_to=1767225660&query=get_user_permissions&',
        ];
        yield 'what was allowed' => [new AuditLogFilter(decision: true), 'decision=true&'];
        yield 'a query that this version does not know' => [
            new AuditLogFilter(queryType: 'later'),
            'query=later&',
        ];
        yield 'every log of the seconds that a time is in' => [
            new AuditLogFilter(
                from: new \DateTime('2026-01-01T02:00:00.999999+02:00'),
                to: new \DateTime('2026-01-01T00:01:00.000001Z'),
            ),
            'timestamp_from=1767225600&timestamp_to=1767225661&',
        ];
        yield 'one moment' => [
            new AuditLogFilter(
                from: new \DateTimeImmutable('2026-01-01T00:00:00Z'),
                to: new \DateTimeImmutable('2026-01-01T01:00:00+01:00'),
            ),
            'timestamp_from=1767225600&timestamp_to=1767225600&',
        ];
        yield 'times that the API would ignore' => [
            new AuditLogFilter(
                from: new \DateTimeImmutable('1960-01-01T00:00:00Z'),
                to: new \DateTimeImmutable('1970-01-01T00:00:00Z'),
            ),
            'timestamp_from=1&timestamp_to=1&',
        ];
        yield 'only a start' => [
            new AuditLogFilter(from: new \DateTimeImmutable('2026-01-01T00:00:00Z')),
            'timestamp_from=1767225600&timestamp_to=253402300799&',
        ];
        yield 'only an end' => [
            new AuditLogFilter(to: new \DateTimeImmutable('2026-01-01T00:00:00Z')),
            'timestamp_from=1&timestamp_to=1767225600&',
        ];
    }

    #[Test]
    #[DataProvider('filters')]
    public function sendsAFilter(AuditLogFilter $filter, string $query): void
    {
        $this->server->then(StubServer::reply(200, '{"data":[]}'));

        $this->permit->auditLogs()->list($filter);

        $this->assertSent('GET', self::LOGS . "?{$query}page=1");
    }

    /** @return iterable<string, array{array<string, null>}> */
    public static function missingValues(): iterable
    {
        $names = [
            'pdpId', 'users', 'decision', 'resources', 'tenant', 'action', 'from', 'to',
            'queryType',
        ];
        foreach ($names as $name) {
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
            $this->permit->auditLogs()->list(new AuditLogFilter(...$values));
            self::fail('Null was not refused.');
        } catch (\TypeError) {
            $this->assertNothingSent();
        }
    }

    /** @return iterable<string, array{AuditLogFilter, string}> */
    public static function refusedFilters(): iterable
    {
        yield 'no users' => [
            new AuditLogFilter(users: []),
            'users is an empty list, which names nothing to look for. Leave it out to get all.',
        ];
        yield 'an empty user' => [new AuditLogFilter(users: ['ann', '']), 'users[1] is blank.'];
        yield 'a user of spaces' => [new AuditLogFilter(users: [" \u{a0}"]), 'users[0] is blank.'];
        yield 'no resources' => [
            new AuditLogFilter(resources: []),
            'resources is an empty list, which names nothing to look for. Leave it out to get all.',
        ];
        yield 'an empty resource' => [new AuditLogFilter(resources: ['']), 'resources[0] is blank.'];
        yield 'users with names' => [
            // @phpstan-ignore argument.type (PHP can't check that an array is a list.)
            new AuditLogFilter(users: ['a' => 'ann']),
            'users is not a list, because its keys are not 0, 1, 2. Use array_values().',
        ];
        yield 'a resource that is null' => [
            // @phpstan-ignore argument.type (PHP can't check the values of an array.)
            new AuditLogFilter(resources: ['document', null]),
            'resources[1] is a value of the type null, and not a text.',
        ];
        yield 'an end before the start' => [
            new AuditLogFilter(
                from: new \DateTimeImmutable('2026-01-01T00:00:00.2Z'),
                to: new \DateTimeImmutable('2026-01-01T01:00:00.1+01:00'),
            ),
            'to is before from.',
        ];
    }

    #[Test]
    #[DataProvider('refusedFilters')]
    public function refusesAFilterThatNamesNothing(AuditLogFilter $filter, string $message): void
    {
        $logs = $this->permit->auditLogs();
        $calls = [
            static fn(): mixed => $logs->list($filter),
            static fn(): mixed => $logs->all($filter),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('The filter was not refused.');
            } catch (\InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function readsAllAuditLogsUpToTheLimitOfTheApi(): void
    {
        $this->server->then(
            StubServer::reply(200, '{"data":[' . self::log('l1') . ',' . self::log('l2') . ']}'),
            StubServer::reply(400, '{"error_code":"MAX_RESULTS"}'),
        );
        $logs = $this->permit->auditLogs()->all(new AuditLogFilter(action: 'read'));
        $this->assertNothingSent();

        $found = $logs->getIterator();
        $found->rewind();
        self::assertSame('l1', $found->current()->id);
        $found->next();
        self::assertSame('l2', $found->current()->id);
        try {
            $found->next();
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame([400, 'MAX_RESULTS'], [$e->status, $e->errorCode]);
        }
        $this->assertRequest(0, 'GET', self::LOGS . '?action=read&page=1&per_page=100');
        $this->assertRequest(1, 'GET', self::LOGS . '?action=read&page=2&per_page=100');
    }

    #[Test]
    public function readsAnAuditLogWithTheDecisionLog(): void
    {
        $this->server->then(StubServer::reply(200, self::log('a b')));

        $log = $this->permit->auditLogs()->get('a b');

        self::assertSame('a b', $log->id);
        self::assertSame(['decision_id' => 'd1'], $log->rawData);
        $this->assertSent('GET', self::LOGS . '/a%20b');
    }

    /**
     * @param iterable<AuditLogRead> $logs
     * @return list<string>
     */
    private static function ids(iterable $logs): array
    {
        $ids = [];
        foreach ($logs as $log) {
            $ids[] = $log->id;
        }

        return $ids;
    }

    private static function log(string $id): string
    {
        return \sprintf(self::LOG, $id);
    }
}
