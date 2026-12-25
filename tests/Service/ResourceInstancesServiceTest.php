<?php

declare(strict_types=1);

namespace Permit\Tests\Service;

use Permit\Exception\ApiException;
use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Filter\ResourceInstanceFilter;
use Permit\Model\ResourceInstanceCreate;
use Permit\Model\ResourceInstanceDetailedRead;
use Permit\Model\ResourceInstanceRead;
use Permit\Model\ResourceInstanceUpdate;
use Permit\RetryPolicy;
use Permit\SyncPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ResourceInstancesServiceTest extends ServiceTestCase
{
    private const string INSTANCES = '/v2/facts/p/e/resource_instances';
    private const string BULK = '/v2/facts/p/e/bulk/resource_instances';
    private const string INSTANCE = '{"key":"%s","id":"1","resource":"document","resource_id":"2",'
        . '"tenant":"acme","tenant_id":"3","organization_id":"o","project_id":"p",'
        . '"environment_id":"e","created_at":"2026-01-02T03:04:05",'
        . '"updated_at":"2026-01-02T03:04:05Z"%s}';
    private const string RELATIONSHIPS = ',"relationships":[{"subject":"folder:f1",'
        . '"relation":"parent","object":"document:doc-1"}]';
    private const string NOT_FOUND = '{"error_code":"NOT_FOUND","message":"No such instance"}';

    #[Test]
    public function readsAPageOfTheInstances(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '[' . self::instance('doc-1') . ',' . self::instance('doc-2') . ']',
        ));

        $filter = new ResourceInstanceFilter(tenant: 'a b');
        $page = $this->permit->resourceInstances()->list($filter, page: 2, perPage: 2);

        self::assertSame(['doc-1', 'doc-2'], self::keys($page));
        self::assertSame([2, null], [$page->page, $page->totalCount]);
        $this->assertSent('GET', self::INSTANCES . '?tenant=a%20b&page=2&per_page=2');
    }

    #[Test]
    public function readsAPageOfTheInstancesWithTheirRelationships(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"data":[' . self::instance('doc-1', self::RELATIONSHIPS) . '],"total_count":7,'
                . '"page_count":7}',
        ));

        $filter = new ResourceInstanceFilter(resource: 'document');
        $page = $this->permit->resourceInstances()->listDetailed($filter, perPage: 1);

        self::assertSame([7, 7], [$page->totalCount, $page->pageCount]);
        $relationship = $page->items[0]->relationships[0];
        self::assertSame('folder:f1', $relationship->subject);
        self::assertSame('parent', $relationship->relation);
        self::assertSame('document:doc-1', $relationship->objectKey);
        $this->assertSent('GET', self::INSTANCES . '/detailed?resource=document&page=1&per_page=1');
    }

    /** @return iterable<string, array{ResourceInstanceFilter, string}> */
    public static function filters(): iterable
    {
        yield 'nothing' => [new ResourceInstanceFilter(), ''];
        yield 'everything' => [
            new ResourceInstanceFilter('acme', 'document', ['doc-1', 'c&d']),
            'tenant=acme&resource=document&search=doc-1&search=c%26d&',
        ];
    }

    #[Test]
    #[DataProvider('filters')]
    public function sendsAFilter(ResourceInstanceFilter $filter, string $query): void
    {
        $empty = StubServer::reply(200, '{"data":[]}');
        $this->server->then($empty, $empty);

        $this->permit->resourceInstances()->list($filter);
        $this->permit->resourceInstances()->listDetailed($filter);

        $this->assertRequest(0, 'GET', self::INSTANCES . "?{$query}page=1");
        $this->assertRequest(1, 'GET', self::INSTANCES . "/detailed?{$query}page=1");
    }

    /** @return iterable<string, array{array<string, null>}> */
    public static function missingValues(): iterable
    {
        foreach (['tenant', 'resource', 'search'] as $name) {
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
            $this->permit->resourceInstances()->list(new ResourceInstanceFilter(...$values));
            self::fail('Null was not refused.');
        } catch (\TypeError) {
            $this->assertNothingSent();
        }
    }

    /** @return iterable<string, array{ResourceInstanceFilter, string}> */
    public static function refusedFilters(): iterable
    {
        yield 'a blank tenant' => [
            new ResourceInstanceFilter(tenant: ''),
            'tenant is blank. Give a value, or leave it out.',
        ];
        yield 'a blank resource' => [
            new ResourceInstanceFilter(resource: ' '),
            'resource is blank. Give a value, or leave it out.',
        ];
        yield 'nothing to search for' => [
            new ResourceInstanceFilter(search: []),
            'search is an empty list, which names nothing to look for. Leave it out to get all.',
        ];
        yield 'a blank search' => [
            new ResourceInstanceFilter(search: ['doc-1', '']),
            'search[1] is blank.',
        ];
        yield 'a tenant that is no text' => [
            new ResourceInstanceFilter(tenant: "\xff"),
            'tenant is not valid UTF-8.',
        ];
    }

    #[Test]
    #[DataProvider('refusedFilters')]
    public function refusesAFilterThatWouldListMore(
        ResourceInstanceFilter $filter,
        string $message,
    ): void {
        $instances = $this->permit->resourceInstances();
        $calls = [
            static fn(): mixed => $instances->list($filter),
            static fn(): mixed => $instances->all($filter),
            static fn(): mixed => $instances->listDetailed($filter),
            static fn(): mixed => $instances->allDetailed($filter),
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
    public function readsAllInstancesPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(
                200,
                '[' . self::instance('doc-1') . ',' . self::instance('doc-2') . ']',
            ),
            StubServer::reply(200, '{"data":[' . self::instance('doc-3') . ']}'),
            StubServer::reply(200, '[]'),
        );

        $filter = new ResourceInstanceFilter(tenant: 'acme');
        $instances = $this->permit->resourceInstances()->all($filter);

        $this->assertNothingSent();
        self::assertSame(['doc-1', 'doc-2', 'doc-3'], self::keys($instances));
        foreach ([1, 2, 3] as $index => $page) {
            $query = "?tenant=acme&page={$page}&per_page=100";
            $this->assertRequest($index, 'GET', self::INSTANCES . $query);
        }
    }

    #[Test]
    public function readsAllInstancesWithTheirRelationshipsPageByPage(): void
    {
        $this->server->then(
            StubServer::reply(
                200,
                '{"data":[' . self::instance('doc-1', self::RELATIONSHIPS) . ']}',
            ),
            StubServer::reply(200, '{"data":[]}'),
        );

        $filter = new ResourceInstanceFilter(search: ['doc-1']);
        $instances = $this->permit->resourceInstances()->allDetailed($filter, perPage: 20);

        $this->assertNothingSent();
        self::assertSame(['doc-1'], self::keys($instances));
        foreach ([1, 2] as $index => $page) {
            $query = "/detailed?search=doc-1&page={$page}&per_page=20";
            $this->assertRequest($index, 'GET', self::INSTANCES . $query);
        }
    }

    #[Test]
    public function readsAnInstance(): void
    {
        $this->server->then(StubServer::reply(
            200,
            self::instance('a b', ',"attributes":{"size":9007199254740993}'),
        ));

        $instance = $this->permit->resourceInstances()->get('document:a b');

        self::assertSame('a b', $instance->key);
        self::assertSame(['size' => 9007199254740993], $instance->attributes);
        $this->assertSent('GET', self::INSTANCES . '/document%3Aa%20b');
    }

    #[Test]
    public function createsAnInstance(): void
    {
        $this->server->then(StubServer::reply(200, self::instance('doc-1')));

        $instance = $this->permit->resourceInstances()->create(
            new ResourceInstanceCreate('doc-1', 'document', 'acme', ['confidential' => true]),
        );

        self::assertSame('doc-1', $instance->key);
        $this->assertSent(
            'POST',
            self::INSTANCES,
            '{"key":"doc-1","resource":"document","tenant":"acme",'
                . '"attributes":{"confidential":true}}',
        );
    }

    #[Test]
    public function doesNotCreateAnInstanceTwice(): void
    {
        $this->server->then(StubServer::reply(500, '{}'));
        $permit = $this->client(retry: new RetryPolicy(3, 0.0));

        try {
            $permit->resourceInstances()->create(self::definition());
            self::fail('The error was not thrown.');
        } catch (ApiException $e) {
            self::assertSame('create_resource_instance', $e->operation);
        }
        self::assertCount(1, $this->server->requests());
    }

    /** @return iterable<string, array{ResourceInstanceUpdate, string}> */
    public static function updates(): iterable
    {
        yield 'new attributes' => [
            new ResourceInstanceUpdate(['size' => 3]),
            '{"attributes":{"size":3}}',
        ];
        yield 'empty attributes' => [new ResourceInstanceUpdate([]), '{"attributes":{}}'];
        yield 'no attributes any more' => [
            new ResourceInstanceUpdate(null),
            '{"attributes":null}',
        ];
        yield 'no change' => [new ResourceInstanceUpdate(), '{}'];
    }

    #[Test]
    #[DataProvider('updates')]
    public function updatesTheAttributes(ResourceInstanceUpdate $update, string $body): void
    {
        $this->server->then(StubServer::reply(200, self::instance('doc-1')));

        $instance = $this->permit->resourceInstances()->update('document:doc-1', $update);

        self::assertSame('doc-1', $instance->key);
        $this->assertSent('PATCH', self::INSTANCES . '/document%3Adoc-1', $body);
        self::assertSame($body, $this->server->requests()[0]['body']);
    }

    #[Test]
    public function findsAnInstanceDeletedByAnEarlierAttempt(): void
    {
        $this->server->then(
            StubServer::drop(),
            StubServer::reply(404, self::NOT_FOUND),
            StubServer::reply(404, self::NOT_FOUND),
        );
        $instances = $this->client(retry: new RetryPolicy(3, 0.0))->resourceInstances();

        $instances->delete('document:doc-1');
        $this->assertRequest(1, 'DELETE', self::INSTANCES . '/document%3Adoc-1');

        $this->expectException(NotFoundException::class);
        $instances->delete('document:doc-1');
    }

    #[Test]
    public function replacesInstances(): void
    {
        $this->server->then(StubServer::reply(200, '{}'));

        $this->permit->resourceInstances()->bulkReplace([
            new ResourceInstanceCreate('doc-1', 'document', 'acme', ['size' => 3]),
            new ResourceInstanceCreate('f1', 'folder', 'acme'),
        ]);

        $this->assertSent(
            'PUT',
            self::BULK,
            '{"operations":[{"key":"doc-1","resource":"document","tenant":"acme",'
                . '"attributes":{"size":3}},{"key":"f1","resource":"folder","tenant":"acme"}]}',
        );
    }

    #[Test]
    public function replacesInstancesAgainAfterALostConnection(): void
    {
        $this->server->then(StubServer::drop(), StubServer::reply(200, '{}'));

        $this->client(retry: new RetryPolicy(1, 0.0))
            ->resourceInstances()
            ->bulkReplace([self::definition()]);

        $body = '{"operations":[{"key":"doc-1","resource":"document","tenant":"acme"}]}';
        $this->assertRequest(0, 'PUT', self::BULK, $body);
        $this->assertRequest(1, 'PUT', self::BULK, $body);
    }

    #[Test]
    public function deletesInstances(): void
    {
        $this->server->then(StubServer::reply(200, '{}'));

        $this->permit->resourceInstances()->bulkDelete(['document:doc-1', 'folder:f1']);

        $this->assertSent('DELETE', self::BULK, '{"idents":["document:doc-1","folder:f1"]}');
    }

    /** The path does not say what is missing, so it can be the resource of an instance. */
    #[Test]
    public function throwsIfABulkDeleteFindsNoResource(): void
    {
        $this->server->then(StubServer::drop(), StubServer::reply(404, self::NOT_FOUND));
        $instances = $this->client(retry: new RetryPolicy(1, 0.0))->resourceInstances();

        $this->expectException(NotFoundException::class);
        $instances->bulkDelete(['document:doc-1']);
    }

    #[Test]
    public function refusesAListOfSomethingElse(): void
    {
        $instances = $this->permit->resourceInstances();
        $calls = [
            'instances[0] is a value of the type string, and not a '
                . ResourceInstanceCreate::class . '.'
                // @phpstan-ignore argument.type (PHP does not check the type of an item.)
                => static fn() => $instances->bulkReplace(['document:doc-1']),
            'instances[1] is a value of the type int, and not a text.'
                // @phpstan-ignore argument.type (PHP does not check the type of an item.)
                => static fn() => $instances->bulkDelete(['document:doc-1', 2]),
            'instances is not a list, because its keys are not 0, 1, 2. Use array_values().'
                // @phpstan-ignore argument.type (PHP does not check the keys of a list.)
                => static fn() => $instances->bulkDelete([1 => 'document:doc-1']),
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

    /** @return iterable<string, array{string, string}> */
    public static function refusedKeys(): iterable
    {
        yield 'a blank key' => [' ', 'instance_id is blank.'];
        yield 'a slash' => [
            'document:a/b',
            'instance_id has a slash, which this client does not send.',
        ];
    }

    #[Test]
    #[DataProvider('refusedKeys')]
    public function refusesAKeyThatIsNoPartOfAPath(string $key, string $message): void
    {
        $instances = $this->permit->resourceInstances();
        $calls = [
            'get_resource_instance' => static fn() => $instances->get($key),
            'update_resource_instance'
                => static fn() => $instances->update($key, new ResourceInstanceUpdate()),
            'delete_resource_instance' => static fn() => $instances->delete($key),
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

    /** @return iterable<string, array{bool}> */
    public static function servers(): iterable
    {
        yield 'through the API' => [false];
        yield 'through the PDP' => [true];
    }

    #[Test]
    #[DataProvider('servers')]
    public function readsNoInstanceWithTheNameOfAnotherCall(bool $factsViaPdp): void
    {
        $this->server->then(StubServer::reply(200, self::instance('detailed')));
        $instances = $this->client(factsViaPdp: $factsViaPdp)->resourceInstances();
        try {
            $instances->get('detailed');
            self::fail('The instance was not refused.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame(
                'get_resource_instance: "detailed" does not name an instance. Give it with its'
                    . ' resource, such as document:detailed, or give its ID.',
                $e->getMessage(),
            );
        }
        $this->assertNothingSent();

        self::assertSame('detailed', $instances->get('document:detailed')->key);
    }

    #[Test]
    public function waitsForTheSync(): void
    {
        $instance = StubServer::reply(200, self::instance('doc-1'));
        $this->server->then($instance, $instance, StubServer::reply(204));
        $all = $this->client(factsViaPdp: true)->resourceInstances();
        $waiting = $all->waitForSync(2.5, SyncPolicy::Fail);

        $waiting->create(self::definition());
        $waiting->update('document:doc-1', new ResourceInstanceUpdate());
        $all->delete('document:doc-1');

        $path = '/facts/resource_instances';
        $body = '{"key":"doc-1","resource":"document","tenant":"acme"}';
        $this->assertRequest(0, 'POST', $path, $body);
        $this->assertRequest(1, 'PATCH', "{$path}/document%3Adoc-1", '{}');
        $this->assertRequest(2, 'DELETE', "{$path}/document%3Adoc-1");
        foreach (['2.5', '2.5', ''] as $index => $seconds) {
            self::assertSame($seconds, $this->header($index, 'X-Wait-Timeout'));
        }
        self::assertSame('fail', $this->header(0, 'X-Timeout-Policy'));
        self::assertSame('fail', $this->header(1, 'X-Timeout-Policy'));
    }

    #[Test]
    public function waitsForNoOtherCall(): void
    {
        $instances = $this->client(factsViaPdp: true)->resourceInstances()->waitForSync(1.0);
        $calls = [
            'list_resource_instances' => static fn() => $instances->list(),
            'list_resource_instances_detailed' => static fn() => $instances->listDetailed(),
            'get_resource_instance' => static fn() => $instances->get('document:doc-1'),
            'delete_resource_instance' => static fn() => $instances->delete('document:doc-1'),
            'bulk_replace_resource_instances'
                => static fn() => $instances->bulkReplace([self::definition()]),
            'bulk_delete_resource_instances'
                => static fn() => $instances->bulkDelete(['document:doc-1']),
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
            409,
            '{"error_code":"DUPLICATE_ENTITY","message":"Bearer ' . Values::SECRET . ' sent it"}',
        ));

        try {
            $this->permit->resourceInstances()->create(self::definition());
            self::fail('The error was not thrown.');
        } catch (ConflictException $e) {
            self::assertSame('Bearer [REDACTED] sent it', $e->detail);
        }
    }

    /**
     * @param iterable<ResourceInstanceRead|ResourceInstanceDetailedRead> $instances
     * @return list<string>
     */
    private static function keys(iterable $instances): array
    {
        $keys = [];
        foreach ($instances as $instance) {
            $keys[] = $instance->key;
        }

        return $keys;
    }

    private static function definition(): ResourceInstanceCreate
    {
        return new ResourceInstanceCreate('doc-1', 'document', 'acme');
    }

    /** @param string $more Other fields, each after a comma */
    private static function instance(string $key, string $more = ''): string
    {
        return \sprintf(self::INSTANCE, $key, $more);
    }
}
