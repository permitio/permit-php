<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\NotFoundException;
use Permit\Exception\ValidationException;
use Permit\Filter\RelationshipTupleFilter;
use Permit\Model\RelationshipTupleCreate;
use Permit\Model\RelationshipTupleDelete;
use Permit\Model\RelationshipTupleDetailedRead;
use Permit\Model\RelationshipTupleRead;
use Permit\RetryPolicy;
use Permit\SyncPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class RelationshipTuplesServiceTest extends ServiceTestCase
{
    private const string TUPLES = '/v2/facts/p/e/relationship_tuples';
    private const string BULK = self::TUPLES . '/bulk';
    private const string TUPLE = '{"subject":"folder:f1","relation":"parent","object":"%s",'
        . '"id":"1","subject_id":"2","relation_id":"3","object_id":"4","tenant":"acme",'
        . '"tenant_id":"5","organization_id":"o","project_id":"p","environment_id":"e",'
        . '"created_at":"2026-01-02T03:04:05","updated_at":"2026-01-02T03:04:05Z"%s}';
    private const string DETAILS = ',"subject_details":{"key":"f1","resource":"folder",'
        . '"tenant":"acme","attributes":{"size":3}},'
        . '"relation_details":{"key":"parent","name":"Parent"},'
        . '"object_details":{"key":"doc-1","resource":"document","tenant":"acme"},'
        . '"tenant_details":{"key":"acme","name":"Acme"}';
    private const string SENT = '{"subject":"folder:f1","relation":"parent",'
        . '"object":"document:doc-1"}';
    private const string NOT_FOUND = '{"error_code":"NOT_FOUND","message":"No such object"}';

    #[Test]
    public function readsAPageOfTheTuples(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '[' . self::tuple('document:doc-1') . ',' . self::tuple('document:doc-2') . ']',
        ));

        $filter = new RelationshipTupleFilter(subject: 'folder:f1');
        $page = $this->permit->relationshipTuples()->list($filter, page: 2, perPage: 2);

        self::assertSame(['document:doc-1', 'document:doc-2'], self::objects($page));
        self::assertSame([2, null], [$page->page, $page->totalCount]);
        $this->assertSent('GET', self::TUPLES . '?subject=folder%3Af1&page=2&per_page=2');
    }

    #[Test]
    public function readsAPageOfTheTuplesWithTheirDetails(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::tuple('document:doc-1', self::DETAILS) . '],"total_count":7,'
                . '"page_count":7}',
        ));

        $filter = new RelationshipTupleFilter(tenant: 'acme');
        $page = $this->permit->relationshipTuples()->listDetailed($filter, perPage: 1);

        self::assertSame([7, 7], [$page->totalCount, $page->pageCount]);
        $tuple = $page->items[0];
        self::assertSame(['size' => 3], $tuple->subjectDetails?->attributes);
        self::assertSame('Parent', $tuple->relationDetails?->name);
        self::assertSame('doc-1', $tuple->objectDetails?->key);
        self::assertSame('Acme', $tuple->tenantDetails?->name);
        $this->assertSent('GET', self::TUPLES . '/detailed?tenant=acme&page=1&per_page=1');
    }

    /** @return iterable<string, array{RelationshipTupleFilter, string}> */
    public static function filters(): iterable
    {
        yield 'nothing' => [new RelationshipTupleFilter(), ''];
        yield 'everything' => [
            new RelationshipTupleFilter(
                tenant: 'a b',
                subject: 'folder:f1',
                relation: 'parent',
                objectKey: 'document:doc-1',
                subjectType: 'folder',
                objectType: 'document',
            ),
            'tenant=a%20b&subject=folder%3Af1&relation=parent&object=document%3Adoc-1'
                . '&subject_type=folder&object_type=document&',
        ];
    }

    #[Test]
    #[DataProvider('filters')]
    public function sendsAFilter(RelationshipTupleFilter $filter, string $query): void
    {
        $empty = StubServer::reply(200, '{"data":[]}');
        $this->server->then($empty, $empty);

        $this->permit->relationshipTuples()->list($filter);
        $this->permit->relationshipTuples()->listDetailed($filter);

        $this->assertRequest(0, 'GET', self::TUPLES . "?{$query}page=1");
        $this->assertRequest(1, 'GET', self::TUPLES . "/detailed?{$query}page=1");
    }

    /** @return iterable<string, array{string}> */
    public static function parameters(): iterable
    {
        $names = ['tenant', 'subject', 'relation', 'objectKey', 'subjectType', 'objectType'];
        foreach ($names as $name) {
            yield $name => [$name];
        }
    }

    #[Test]
    #[DataProvider('parameters')]
    public function refusesNullInAFilter(string $name): void
    {
        try {
            // @phpstan-ignore argument.type (Null has to be refused, because it would list more.)
            $this->permit->relationshipTuples()->list(new RelationshipTupleFilter(...[
                $name => null,
            ]));
            self::fail('Null was not refused.');
        } catch (\TypeError) {
            $this->assertNothingSent();
        }
    }

    #[Test]
    #[DataProvider('parameters')]
    public function refusesABlankFilter(string $name): void
    {
        $filter = new RelationshipTupleFilter(...[$name => ' ']);
        $tuples = $this->permit->relationshipTuples();
        $calls = [
            static fn(): mixed => $tuples->list($filter),
            static fn(): mixed => $tuples->all($filter),
            static fn(): mixed => $tuples->listDetailed($filter),
            static fn(): mixed => $tuples->allDetailed($filter),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('The filter was not refused.');
            } catch (\InvalidArgumentException $e) {
                self::assertSame(
                    "{$name} is blank. Give a value, or leave it out.",
                    $e->getMessage(),
                );
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function readsAllTuplesPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(
                200,
                '[' . self::tuple('document:doc-1') . ',' . self::tuple('document:doc-2') . ']',
            ),
            StubServer::reply(200, '{"data":[' . self::tuple('document:doc-3') . ']}'),
            StubServer::reply(200, '[]'),
        );

        $filter = new RelationshipTupleFilter(relation: 'parent');
        $tuples = $this->permit->relationshipTuples()->all($filter);

        $this->assertNothingSent();
        self::assertSame(
            ['document:doc-1', 'document:doc-2', 'document:doc-3'],
            self::objects($tuples),
        );
        foreach ([1, 2, 3] as $index => $page) {
            $query = "?relation=parent&page={$page}&per_page=100";
            $this->assertRequest($index, 'GET', self::TUPLES . $query);
        }
    }

    #[Test]
    public function readsAllTuplesWithTheirDetailsPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(
                200,
                '{"data":[' . self::tuple('document:doc-1', self::DETAILS) . ']}',
            ),
            StubServer::reply(200, '{"data":[]}'),
        );

        $filter = new RelationshipTupleFilter(objectType: 'document');
        $tuples = $this->permit->relationshipTuples()->allDetailed($filter, perPage: 20);

        $this->assertNothingSent();
        self::assertSame(['document:doc-1'], self::objects($tuples));
        foreach ([1, 2] as $index => $page) {
            $query = "/detailed?object_type=document&page={$page}&per_page=20";
            $this->assertRequest($index, 'GET', self::TUPLES . $query);
        }
    }

    #[Test]
    public function createsATuple(): void
    {
        $this->server->then(StubServer::reply(200, self::tuple('document:doc-1')));

        $tuple = $this->permit->relationshipTuples()->create(
            new RelationshipTupleCreate('folder:f1', 'parent', 'document:doc-1', tenant: 'acme'),
        );

        self::assertSame(['document:doc-1', '4'], [$tuple->objectKey, $tuple->objectId]);
        $this->assertSent(
            'POST',
            self::TUPLES,
            '{"subject":"folder:f1","relation":"parent","object":"document:doc-1",'
                . '"tenant":"acme"}',
        );
    }

    /** The API returns a tuple that exists already, so a second request does no harm. */
    #[Test]
    public function createsATupleAgainAfterALostConnection(): void
    {
        $this->server->then(
            StubServer::drop(),
            StubServer::reply(200, self::tuple('document:doc-1')),
        );
        $permit = $this->client(retry: new RetryPolicy(1, 0.0));

        $permit->relationshipTuples()->create(self::toCreate());

        $this->assertRequest(0, 'POST', self::TUPLES, self::SENT);
        $this->assertRequest(1, 'POST', self::TUPLES, self::SENT);
    }

    #[Test]
    public function deletesATuple(): void
    {
        $this->server->then(StubServer::reply(204));

        $this->permit->relationshipTuples()->delete(self::toDelete());

        $this->assertSent('DELETE', self::TUPLES, self::SENT);
    }

    #[Test]
    public function createsTuples(): void
    {
        $this->server->then(StubServer::reply(200, '{}'));

        $this->permit->relationshipTuples()->bulkCreate([
            self::toCreate(),
            new RelationshipTupleCreate('folder:f1', 'parent', 'document:doc-2', 'acme'),
        ]);

        $second = '{"subject":"folder:f1","relation":"parent","object":"document:doc-2",'
            . '"tenant":"acme"}';
        $this->assertSent('POST', self::BULK, '{"operations":[' . self::SENT . ",{$second}]}");
    }

    #[Test]
    public function createsTuplesAgainAfterALostConnection(): void
    {
        $this->server->then(StubServer::drop(), StubServer::reply(200, '{}'));
        $permit = $this->client(retry: new RetryPolicy(1, 0.0));

        $permit->relationshipTuples()->bulkCreate([self::toCreate()]);

        $this->assertRequest(0, 'POST', self::BULK, '{"operations":[' . self::SENT . ']}');
        $this->assertRequest(1, 'POST', self::BULK, '{"operations":[' . self::SENT . ']}');
    }

    #[Test]
    public function deletesTuples(): void
    {
        $this->server->then(StubServer::reply(200, '{}'));

        $this->permit->relationshipTuples()->bulkDelete([self::toDelete()]);

        $this->assertSent('DELETE', self::BULK, '{"idents":[' . self::SENT . ']}');
    }

    /** The path does not say what is missing, so it can be the subject or the object. */
    #[Test]
    public function throwsIfADeleteFindsNoInstanceOrRelation(): void
    {
        $lost = StubServer::drop();
        $missing = StubServer::reply(404, self::NOT_FOUND);
        $this->server->then($lost, $missing, $lost, $missing);
        $tuples = $this->client(retry: new RetryPolicy(1, 0.0))->relationshipTuples();
        $calls = [
            'delete_relationship_tuple' => static fn() => $tuples->delete(self::toDelete()),
            'bulk_delete_relationship_tuples'
                => static fn() => $tuples->bulkDelete([self::toDelete()]),
        ];
        foreach ($calls as $operation => $call) {
            try {
                $call();
                self::fail("{$operation} did not throw.");
            } catch (NotFoundException $e) {
                self::assertSame($operation, $e->operation);
            }
        }
    }

    #[Test]
    public function refusesAListOfSomethingElse(): void
    {
        $tuples = $this->permit->relationshipTuples();
        $calls = [
            'tuples[1] is a value of the type ' . RelationshipTupleDelete::class . ', and not a '
                . RelationshipTupleCreate::class . '.'
                // @phpstan-ignore argument.type (PHP does not check the type of an item.)
                => static fn() => $tuples->bulkCreate([self::toCreate(), self::toDelete()]),
            'tuples[0] is a value of the type string, and not a '
                . RelationshipTupleDelete::class . '.'
                // @phpstan-ignore argument.type (PHP does not check the type of an item.)
                => static fn() => $tuples->bulkDelete(['folder:f1']),
            'tuples is not a list, because its keys are not 0, 1, 2. Use array_values().'
                // @phpstan-ignore argument.type (PHP does not check the keys of a list.)
                => static fn() => $tuples->bulkDelete([1 => self::toDelete()]),
        ];
        foreach ($calls as $message => $call) {
            try {
                $call();
                self::fail("Nothing was refused: {$message}");
            } catch (\InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function waitsForTheSync(): void
    {
        $this->server->then(
            StubServer::reply(200, self::tuple('document:doc-1')),
            StubServer::reply(204),
        );
        $tuples = $this->client(factsViaPdp: true)->relationshipTuples();

        $tuples->waitForSync(2.5, SyncPolicy::Fail)->create(self::toCreate());
        $tuples->delete(self::toDelete());

        $this->assertRequest(0, 'POST', '/facts/relationship_tuples', self::SENT);
        self::assertSame('2.5', $this->header(0, 'X-Wait-Timeout'));
        self::assertSame('fail', $this->header(0, 'X-Timeout-Policy'));
        $this->assertRequest(1, 'DELETE', '/facts/relationship_tuples', self::SENT);
        self::assertSame('', $this->header(1, 'X-Wait-Timeout'));
    }

    #[Test]
    public function waitsForNoOtherCall(): void
    {
        $tuples = $this->client(factsViaPdp: true)->relationshipTuples()->waitForSync(1.0);
        $calls = [
            'list_relationship_tuples' => static fn() => $tuples->list(),
            'list_relationship_tuples_detailed' => static fn() => $tuples->listDetailed(),
            'delete_relationship_tuple' => static fn() => $tuples->delete(self::toDelete()),
            'bulk_create_relationship_tuples'
                => static fn() => $tuples->bulkCreate([self::toCreate()]),
            'bulk_delete_relationship_tuples'
                => static fn() => $tuples->bulkDelete([self::toDelete()]),
        ];
        foreach ($calls as $operation => $call) {
            try {
                $call();
                self::fail("{$operation} was not refused.");
            } catch (\LogicException $e) {
                self::assertStringContainsString("not wait for {$operation}.", $e->getMessage());
            }
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function showsNoCredentialThatAnErrorRepeats(): void
    {
        $this->server->then(StubServer::reply(
            422,
            '{"error_code":"UNPROCESSABLE","message":"Bearer ' . Values::SECRET . ' sent it"}',
        ));

        try {
            $this->permit->relationshipTuples()->create(self::toCreate());
            self::fail('The error was not thrown.');
        } catch (ValidationException $e) {
            self::assertSame('Bearer [REDACTED] sent it', $e->detail);
        }
    }

    /**
     * @param iterable<RelationshipTupleRead|RelationshipTupleDetailedRead> $tuples
     * @return list<string>
     */
    private static function objects(iterable $tuples): array
    {
        $objects = [];
        foreach ($tuples as $tuple) {
            $objects[] = $tuple->objectKey;
        }

        return $objects;
    }

    private static function toCreate(): RelationshipTupleCreate
    {
        return new RelationshipTupleCreate('folder:f1', 'parent', 'document:doc-1');
    }

    private static function toDelete(): RelationshipTupleDelete
    {
        return new RelationshipTupleDelete('folder:f1', 'parent', 'document:doc-1');
    }

    /** @param string $more Other fields, each after a comma */
    private static function tuple(string $object, string $more = ''): string
    {
        return \sprintf(self::TUPLE, $object, $more);
    }
}
