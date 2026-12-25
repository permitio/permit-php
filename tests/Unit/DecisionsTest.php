<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\AuthZen\AuthZenEvaluation;
use Permit\AuthZen\AuthZenResource;
use Permit\AuthZen\AuthZenSubject;
use Permit\CheckRequest;
use Permit\CheckResource;
use Permit\CheckUser;
use Permit\ClientOptions;
use Permit\Decision\AuthorizedUser;
use Permit\Decision\LocalRoleAssignment;
use Permit\Decision\TenantDetails;
use Permit\Exception\ApiException;
use Permit\Exception\ConnectionException;
use Permit\Exception\ForbiddenException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Exception\RateLimitedException;
use Permit\Exception\ServerException;
use Permit\Exception\TimeoutException;
use Permit\Exception\UnauthorizedException;
use Permit\Exception\UnexpectedResponseException;
use Permit\Exception\ValidationException;
use Permit\Filter\LocalRoleAssignmentFilter;
use Permit\NotSet;
use Permit\Permit;
use Permit\RetryPolicy;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Checks each row of docs/decisions.md. */
final class DecisionsTest extends ServiceTestCase
{
    private const string URL = 'https://app.example.com/a?b=c';
    private const string PERSONAL = 'canary@example.com';
    private const string RESOURCE = '{"type":"document","key":"budget","tenant":"default",'
        . '"context":{"tenant":"default"}}';
    private const string CHECK = '{"user":{"key":"ann"},"action":"read","resource":'
        . self::RESOURCE . '}';

    /** The calls that decide about a resource, and so need its tenant. */
    private const array NEED_A_TENANT = [
        'check',
        'bulkCheck',
        'filterObjects',
        'getAuthorizedUsers',
    ];

    /**
     * Every call, with its route and the shortest reply that it accepts.
     *
     * @return iterable<string, array{\Closure(Permit): mixed, string, string}>
     */
    public static function calls(): iterable
    {
        $subject = new AuthZenSubject('user', 'ann');
        $resource = new AuthZenResource('document', 'budget');
        $question = new AuthZenEvaluation($subject, 'read', $resource);

        yield 'check' => [
            static fn(Permit $permit): mixed => $permit->check('ann', 'read', 'document:budget'),
            '/allowed',
            '{"allow":true}',
        ];
        yield 'checkUrl' => [
            static fn(Permit $permit): mixed => $permit->checkUrl('ann', 'GET', self::URL, 'acme'),
            '/allowed_url',
            '{"allow":true}',
        ];
        yield 'bulkCheck' => [
            static fn(Permit $permit): mixed => $permit->bulkCheck([self::budget()]),
            '/allowed/bulk',
            '{"allow":[{"allow":true}]}',
        ];
        yield 'filterObjects' => [
            static fn(Permit $permit): mixed => $permit->filterObjects(
                'ann',
                'read',
                ['budget'],
                static fn(string $key): string => "document:{$key}",
            ),
            '/allowed/bulk',
            '{"allow":[{"allow":true}]}',
        ];
        yield 'checkInAllTenants' => [
            static fn(Permit $permit): mixed => $permit->checkInAllTenants(
                'ann',
                'read',
                'document:budget',
            ),
            '/allowed/all-tenants',
            '{"allowed_tenants":[]}',
        ];
        yield 'getUserTenants' => [
            static fn(Permit $permit): mixed => $permit->getUserTenants('ann'),
            '/user-tenants',
            '[]',
        ];
        yield 'getUserPermissions' => [
            static fn(Permit $permit): mixed => $permit->getUserPermissions('ann'),
            '/user-permissions',
            '{}',
        ];
        yield 'getAuthorizedUsers' => [
            static fn(Permit $permit): mixed => $permit->getAuthorizedUsers(
                'read',
                'document:budget',
            ),
            '/authorized_users',
            '{"resource":"document:budget","tenant":"default","users":{}}',
        ];
        yield 'evaluation' => [
            static fn(Permit $permit): mixed => $permit->authZen()->evaluation($question),
            '/access/v1/evaluation',
            '{"decision":true}',
        ];
        yield 'evaluations' => [
            static fn(Permit $permit): mixed => $permit->authZen()->evaluations([$question]),
            '/access/v1/evaluations',
            '{"evaluations":[{"decision":true}]}',
        ];
        yield 'searchSubjects' => [
            static fn(Permit $permit): mixed => $permit->authZen()->searchSubjects(
                'user',
                'read',
                $resource,
            ),
            '/access/v1/search/subject',
            '{"results":[]}',
        ];
        yield 'searchResources' => [
            static fn(Permit $permit): mixed => $permit->authZen()->searchResources(
                $subject,
                'read',
                'document',
            ),
            '/access/v1/search/resource',
            '{"results":[]}',
        ];
        yield 'searchActions' => [
            static fn(Permit $permit): mixed => $permit->authZen()->searchActions(
                $subject,
                $resource,
            ),
            '/access/v1/search/action',
            '{"results":[]}',
        ];
    }

    /** @return iterable<string, array{string, bool}> */
    public static function decisions(): iterable
    {
        $replies = [
            '{"allow":true}' => true,
            '{"allow":false}' => false,
            '{"allow":true,"result":false,"debug":{"a":[]}}' => true,
            '{"allow":false,"result":true,"query":{"allow":true}}' => false,
            '{"result":true,"allow":false}' => false,
            '{"allow":true,"debug":null}' => true,
            '{"score":1.5E3,"allow":true,"n":-2E-1}' => true,
        ];
        foreach ($replies as $reply => $allowed) {
            yield $reply => [$reply, $allowed];
        }
    }

    #[Test]
    #[DataProvider('decisions')]
    public function readsTheDecisionOnlyFromAllow(string $reply, bool $allowed): void
    {
        $this->server->then(StubServer::reply(200, $reply), StubServer::reply(200, $reply));

        self::assertSame($allowed, $this->permit->check('ann', 'read', 'document:budget'));
        self::assertSame($allowed, $this->permit->checkUrl('ann', 'GET', self::URL, 'acme'));
    }

    /** @return iterable<string, array{string}> */
    public static function noDecisions(): iterable
    {
        yield from self::named([
            '{}',
            '{"allow":null}',
            '{"allow":"true"}',
            '{"allow":"false"}',
            '{"allow":""}',
            '{"allow":1}',
            '{"allow":0}',
            '{"allow":{"allow":true}}',
            '{"allow":[true]}',
            '{"allow":[]}',
            '{"result":true}',
            '{"result":{"allow":true}}',
            '{"Allow":true}',
            '{"ALLOW":false}',
            '{"allow ":true}',
            '{"allowed":true}',
            '{"allow":false,"allow":true}',
            '{"allow":true,"allow":true}',
            '{"allow":false,"\u0061llow":true}',
            '{"allow":TRUE}',
            '{"allow":truE}',
            '{"allow":yes}',
            '{"allow":true,"text":"\u12G4"}',
            '{"allow"=true}',
            '{"allow":true,}',
            '{,"allow":true}',
            '{"allow":true "a":1}',
            '{"allow":truefalse}',
            '{"debug":{"a":1,},"allow":true}',
            "{'allow':true}",
            '{allow:true}',
            '[{"allow":true}]',
            'true',
            'false',
            '"true"',
        ]);
    }

    #[Test]
    #[DataProvider('noDecisions')]
    public function refusesAReplyThatIsNoDecision(string $reply): void
    {
        $calls = [
            $reply => static fn(Permit $permit): mixed => $permit->check('ann', 'read', 'document'),
            "{$reply} " => static fn(Permit $permit): mixed => $permit->checkUrl(
                'ann',
                'GET',
                self::URL,
                'acme',
            ),
            "{\"allow\":[{$reply}]}" => static fn(Permit $permit): mixed => $permit->bulkCheck([
                self::budget(),
            ]),
        ];
        foreach ($calls as $body => $call) {
            $this->assertUnexpected($body, $call);
        }
    }

    // Several checks

    #[Test]
    public function returnsTheDecisionsOfABulkCheckInTheirOrder(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"allow":[{"allow":true,"result":false},{"allow":false},{"allow":true}]}',
        ));

        $decisions = $this->permit->bulkCheck([
            new CheckRequest('ann', 'read', 'document:a'),
            new CheckRequest('bob', 'write', 'document:b'),
            new CheckRequest('eve', 'read', 'document'),
        ]);

        self::assertSame([true, false, true], $decisions);
        $check = '{"user":{"key":"%s"},"action":"%s","resource":{"type":"document",%s'
            . '"tenant":"default","context":{"tenant":"default"}}}';
        $this->assertSent('POST', '/allowed/bulk', '[' . implode(',', [
            \sprintf($check, 'ann', 'read', '"key":"a",'),
            \sprintf($check, 'bob', 'write', '"key":"b",'),
            \sprintf($check, 'eve', 'read', ''),
        ]) . ']');
    }

    /** @return iterable<string, array{string}> */
    public static function otherBulkReplies(): iterable
    {
        yield from self::named([
            '{"allow":[]}',
            '{"allow":[{"allow":true}]}',
            '{"allow":[{"allow":true},{"allow":true},{"allow":true}]}',
            '{"allow":[{"allow":true},null]}',
            '{"allow":[{"allow":true},{}]}',
            '{"allow":[true,true]}',
            '{"allow":[{"allow":true},{"allow":true},]}',
            '{"allow":[{"allow":true},,{"allow":true}]}',
            '{"allow":true}',
            '{"allow":null}',
            '{"allow":{"0":{"allow":true},"1":{"allow":true}}}',
            '{"result":[{"allow":true},{"allow":true}]}',
            '[{"allow":true},{"allow":true}]',
            '{}',
        ]);
    }

    #[Test]
    #[DataProvider('otherBulkReplies')]
    public function refusesABulkReplyThatDoesNotMatchTheChecks(string $reply): void
    {
        $this->assertUnexpected(
            $reply,
            static fn(Permit $permit): mixed => $permit->bulkCheck([
                self::budget(),
                self::budget(),
            ]),
        );
        $this->assertUnexpected(
            $reply,
            static fn(Permit $permit): mixed => $permit->filterObjects(
                'ann',
                'read',
                ['a', 'b'],
                static fn(string $key): string => "document:{$key}",
            ),
        );
    }

    #[Test]
    public function saysWhatToCheckAfterAnotherNumberOfDecisions(): void
    {
        $call = static fn(Permit $permit): mixed => $permit->bulkCheck([
            self::budget(),
            self::budget(),
        ]);
        $toCheck = 'If you run the PDP yourself, check its version and its logs';

        self::assertStringEndsWith(
            ": the reply has 0 decisions for 2 checks. {$toCheck}. A container older than 0.9.0"
                . ' gives none until its policy is loaded',
            $this->assertUnexpected('{"allow":[]}', $call)->getMessage(),
        );
        self::assertStringEndsWith(
            ": the reply has 1 decisions for 2 checks. {$toCheck}",
            $this->assertUnexpected('{"allow":[{"allow":true}]}', $call)->getMessage(),
        );
    }

    #[Test]
    public function filtersObjectsAndPairsThemByTheirPosition(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"allow":[{"allow":true},{"allow":false},{"allow":true}]}',
        ));
        $first = new CheckResource('document', 'a');
        $same = new CheckResource('document', 'a');

        $allowed = $this->permit->filterObjects(
            new CheckUser('ann', ['level' => 3]),
            'read',
            [7 => $first, 'x' => new CheckResource('document', 'b'), 2 => $same],
            static fn(CheckResource $resource): CheckResource => $resource,
            ['ip' => '10.0.0.1'],
        );

        self::assertSame([0, 1], array_keys($allowed));
        self::assertSame($first, $allowed[0]);
        self::assertSame($same, $allowed[1]);
        $check = '{"user":{"key":"ann","attributes":{"level":3}},"action":"read",'
            . '"resource":{"type":"document","key":"%s","tenant":"default",'
            . '"context":{"tenant":"default"}},"context":{"ip":"10.0.0.1"}}';
        $this->assertSent('POST', '/allowed/bulk', '[' . implode(',', [
            \sprintf($check, 'a'),
            \sprintf($check, 'b'),
            \sprintf($check, 'a'),
        ]) . ']');
    }

    #[Test]
    public function sendsNothingWithoutChecks(): void
    {
        foreach ([$this->permit, $this->with(new ClientOptions(defaultTenant: null))] as $permit) {
            self::assertSame([], $permit->bulkCheck([]));
            self::assertSame([], self::filterNothing($permit));
        }
        $this->assertNothingSent();
    }

    #[Test]
    public function refusesAClosedClientAlsoWithoutChecks(): void
    {
        $this->permit->close();
        $calls = [
            static fn(Permit $permit): mixed => $permit->bulkCheck([]),
            self::filterNothing(...),
            static fn(Permit $permit): mixed => $permit->check('ann', 'read', 'document'),
            static fn(Permit $permit): mixed => $permit->authZen()->evaluations([]),
        ];
        foreach ($calls as $call) {
            try {
                $call($this->permit);
                self::fail('The client was not refused.');
            } catch (\LogicException $e) {
                self::assertSame('The Permit client is closed.', $e->getMessage());
            }
        }
    }

    #[Test]
    public function checksTheArgumentsOfAFilterWithoutObjects(): void
    {
        $resourceOf = static fn(string $key): string => "document:{$key}";

        $this->assertRefused(
            'action is blank.',
            static fn(Permit $permit): mixed => $permit->filterObjects('ann', ' ', [], $resourceOf),
        );
        $this->assertRefused(
            'user key is blank.',
            static fn(Permit $permit): mixed => $permit->filterObjects('', 'read', [], $resourceOf),
        );
        $this->assertRefused(
            'context is a list. Give each value a name.',
            static fn(Permit $permit): mixed => $permit->filterObjects(
                'ann',
                'read',
                [],
                $resourceOf,
                // @phpstan-ignore argument.type (A list has to be refused. It has no names.)
                ['a'],
            ),
        );
    }

    #[Test]
    public function refusesAListWithSomethingElseThanChecks(): void
    {
        $this->assertRefused(
            'checks[1] is a value of the type string, and not a Permit\CheckRequest.',
            // @phpstan-ignore argument.type (PHP can't type a list, so the SDK checks it.)
            static fn(Permit $permit): mixed => $permit->bulkCheck([self::budget(), 'document']),
        );
        $this->assertRefused(
            'checks is not a list, because its keys are not 0, 1, 2. Use array_values().',
            // @phpstan-ignore argument.type (PHP can't type a list, so the SDK checks it.)
            static fn(Permit $permit): mixed => $permit->bulkCheck([1 => self::budget()]),
        );
    }

    // Tenants

    #[Test]
    public function keepsOnlyTheTenantsThatAllow(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"allowed_tenants":['
                . '{"allow":true,"tenant":{"key":"b","attributes":{"tier":1}},"result":false},'
                . '{"allow":false,"tenant":{"key":"denied","attributes":{}},"result":true},'
                . '{"allow":true,"tenant":{"key":"a","attributes":null}}]}',
        ));

        $tenants = $this->permit->checkInAllTenants('ann', 'read', 'document:budget');

        self::assertSame(['b', 'a'], self::keys($tenants));
        self::assertSame(['tier' => 1], $tenants[0]->attributes);
        self::assertSame([], $tenants[1]->attributes);
    }

    /** @return iterable<string, array{string}> */
    public static function otherTenantDecisions(): iterable
    {
        yield from self::named([
            '{}',
            '[]',
            '{"allowed_tenants":null}',
            '{"allowed_tenants":{}}',
            '{"allow":true}',
            '{"allowed_tenants":[null]}',
            '{"allowed_tenants":[{"tenant":{"key":"a"}}]}',
            '{"allowed_tenants":[{"allow":null,"tenant":{"key":"a"}}]}',
            '{"allowed_tenants":[{"allow":"true","tenant":{"key":"a"}}]}',
            '{"allowed_tenants":[{"allow":true}]}',
            '{"allowed_tenants":[{"allow":true,"tenant":null}]}',
            '{"allowed_tenants":[{"allow":true,"tenant":"a"}]}',
            '{"allowed_tenants":[{"allow":true,"tenant":{}}]}',
            '{"allowed_tenants":[{"allow":false}]}',
            '{"allowed_tenants":[{"allow":false,"tenant":{}}]}',
            '{"allowed_tenants":[{"key":"a"}]}',
        ]);
    }

    #[Test]
    #[DataProvider('otherTenantDecisions')]
    public function refusesOtherRepliesForAllTenants(string $reply): void
    {
        $this->assertUnexpected(
            $reply,
            static fn(Permit $permit): mixed => $permit->checkInAllTenants('ann', 'read', 'a'),
        );
    }

    #[Test]
    public function returnsTheTenantsOfAUserInTheirOrder(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '[{"key":"b","attributes":{"n":null}},{"key":"a","new":1}]',
        ));

        $tenants = $this->permit->getUserTenants('ann');

        self::assertSame(['b', 'a'], self::keys($tenants));
        self::assertSame(['n' => null], $tenants[0]->attributes);
    }

    /** @return iterable<string, array{string}> */
    public static function otherUserTenants(): iterable
    {
        yield from self::named([
            '{}',
            '{"tenants":[]}',
            '[null]',
            '["a"]',
            '[{}]',
            '[{"key":1}]',
            '[{"key":null,"attributes":{}}]',
            '[{"key":"a","key":"b"}]',
            '[{"key":"a","attributes":[]}]',
        ]);
    }

    #[Test]
    #[DataProvider('otherUserTenants')]
    public function refusesOtherRepliesForTheTenantsOfAUser(string $reply): void
    {
        $this->assertUnexpected(
            $reply,
            static fn(Permit $permit): mixed => $permit->getUserTenants('ann'),
        );
    }

    // Permissions

    #[Test]
    public function returnsThePermissionsByObject(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"__tenant:default":{"tenant":{"key":"default","attributes":{}},'
                . '"permissions":["document:read"],"roles":["viewer"]},'
                . '"document:budget":{"tenant":{"key":"default","attributes":{}},'
                . '"resource":{"type":"document","key":"budget","attributes":{"x":1}},'
                . '"permissions":[]}}',
        ));

        $all = $this->permit->getUserPermissions('ann');

        self::assertSame(['__tenant:default', 'document:budget'], array_keys($all));
        $inTenant = $all['__tenant:default'];
        self::assertSame('default', $inTenant->tenant?->key);
        self::assertNull($inTenant->resource);
        self::assertSame(['document:read'], $inTenant->permissions);
        self::assertSame(['viewer'], $inTenant->roles);
        $onObject = $all['document:budget'];
        self::assertSame('document', $onObject->resource?->type);
        self::assertSame('budget', $onObject->resource->key);
        self::assertSame(['x' => 1], $onObject->resource->attributes);
        self::assertSame([[], []], [$onObject->permissions, $onObject->roles]);
    }

    /** @return iterable<string, array{string}> */
    public static function otherPermissions(): iterable
    {
        yield from self::named([
            '[]',
            '{"a":null}',
            '{"a":[]}',
            '{"a":{}}',
            '{"a":{"permissions":null}}',
            '{"a":{"permissions":"document:read"}}',
            '{"a":{"permissions":[1]}}',
            '{"a":{"permissions":[null]}}',
            '{"a":{"permissions":[],"roles":"viewer"}}',
            '{"a":{"permissions":[]},"a":{"permissions":["document:read"]}}',
            '{"a":{"permissions":[],"tenant":{}}}',
            '{"a":{"permissions":[],"resource":{"key":"a"}}}',
            '{"permissions":{"a":{"permissions":[]}}}',
        ]);
    }

    #[Test]
    #[DataProvider('otherPermissions')]
    public function refusesOtherRepliesForPermissions(string $reply): void
    {
        $this->assertUnexpected(
            $reply,
            static fn(Permit $permit): mixed => $permit->getUserPermissions('ann'),
        );
    }

    #[Test]
    public function sendsTheFiltersOfThePermissions(): void
    {
        $this->server->then(StubServer::reply(200, '{}'));

        $this->permit->getUserPermissions(
            'ann',
            ['acme'],
            ['document:budget'],
            ['document', '__tenant'],
            ['ip' => '1'],
        );

        $this->assertSent(
            'POST',
            '/user-permissions',
            '{"user":{"key":"ann"},"tenants":["acme"],"resources":["document:budget"],'
                . '"resource_types":["document","__tenant"],"context":{"ip":"1"}}',
        );
    }

    #[Test]
    public function refusesAPermissionFilterThatNamesNothing(): void
    {
        foreach (['tenants', 'resources', 'resourceTypes'] as $name) {
            $this->assertRefused(
                "{$name} is an empty list, which names nothing to look for. Leave it out to get"
                    . ' all.',
                static fn(Permit $permit): mixed => $permit->getUserPermissions(...[
                    'user' => 'ann',
                    $name => [],
                ]),
            );
            $this->assertRefused(
                "{$name}[1] is blank.",
                static fn(Permit $permit): mixed => $permit->getUserPermissions(...[
                    'user' => 'ann',
                    $name => ['a', ' '],
                ]),
            );
        }
    }

    /** @return iterable<string, array{\Closure(Permit): mixed}> */
    public static function nullFilters(): iterable
    {
        yield 'tenants' => [
            // @phpstan-ignore argument.type (Null has to be refused. It would list everything.)
            static fn(Permit $permit): mixed => $permit->getUserPermissions('ann', tenants: null),
        ];
        yield 'resources' => [
            // @phpstan-ignore argument.type (Null has to be refused. It would list everything.)
            static fn(Permit $permit): mixed => $permit->getUserPermissions('ann', resources: null),
        ];
        yield 'resourceTypes' => [
            static fn(Permit $permit): mixed
                // @phpstan-ignore argument.type (Null has to be refused. It would list everything.)
                => $permit->getUserPermissions('ann', resourceTypes: null),
        ];
    }

    /** @param \Closure(Permit): mixed $call */
    #[Test]
    #[DataProvider('nullFilters')]
    public function refusesNullAsAPermissionFilter(\Closure $call): void
    {
        $this->expectException(\TypeError::class);

        $call($this->permit);
    }

    // Users

    #[Test]
    public function returnsTheUsersWhoHaveAnAssignment(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"resource":"document:budget","tenant":"acme","users":{"12":['
                . '{"user":"12","tenant":"acme","resource":"__tenant:acme","role":"editor"},'
                . '{"user":"12","tenant":"acme","resource":"document:budget",'
                . '"role":"document#viewer","new":1}],"nobody":[]}}',
        ));

        $found = $this->permit->getAuthorizedUsers(
            'read',
            new CheckResource('document', 'budget', 'acme'),
        );

        self::assertSame(['document:budget', 'acme'], [$found->resource, $found->tenant]);
        self::assertSame(['12'], array_map(
            static fn(AuthorizedUser $user): string => $user->key,
            $found->users,
        ));
        $onObject = $found->users[0]->assignments[1];
        self::assertSame('12', $onObject->user);
        self::assertSame('acme', $onObject->tenant);
        self::assertSame('document:budget', $onObject->resource);
        self::assertSame('document#viewer', $onObject->role);
        self::assertSame(
            '{"resource":"document:budget","tenant":"acme","users":{"12":['
                . '{"user":"12","tenant":"acme","resource":"__tenant:acme","role":"editor"},'
                . '{"user":"12","tenant":"acme","resource":"document:budget",'
                . '"role":"document#viewer"}]}}',
            json_encode($found, JSON_UNESCAPED_SLASHES),
        );
        self::assertSame(
            '{"key":"12","assignments":['
                . '{"user":"12","tenant":"acme","resource":"__tenant:acme","role":"editor"},'
                . '{"user":"12","tenant":"acme","resource":"document:budget",'
                . '"role":"document#viewer"}]}',
            json_encode($found->users[0], JSON_UNESCAPED_SLASHES),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function otherAuthorizedUsers(): iterable
    {
        $users = '{"resource":"document:budget","tenant":"t","users":%s}';

        yield from self::named([
            '{}',
            '{"resource":"a:b","tenant":"t"}',
            '{"resource":"a:b","users":{}}',
            '{"tenant":"t","users":{}}',
            \sprintf($users, 'null'),
            \sprintf($users, '[]'),
            \sprintf($users, '{"ann":null}'),
            \sprintf($users, '{"ann":{}}'),
            \sprintf($users, '{"ann":[null]}'),
            \sprintf($users, '{"ann":[{}]}'),
            \sprintf($users, '{"ann":[{"tenant":"t","resource":"a:b","role":"r"}]}'),
            \sprintf($users, '{"ann":[{"user":"ann","resource":"a:b","role":"r"}]}'),
            \sprintf($users, '{"ann":[{"user":"ann","tenant":"t","role":"r"}]}'),
            \sprintf($users, '{"ann":[{"user":"ann","tenant":"t","resource":"a:b"}]}'),
            \sprintf($users, '{"ann":[],"ann":[]}'),
        ]);
    }

    #[Test]
    #[DataProvider('otherAuthorizedUsers')]
    public function refusesOtherRepliesForAuthorizedUsers(string $reply): void
    {
        $this->assertUnexpected(
            $reply,
            static fn(Permit $permit): mixed => $permit->getAuthorizedUsers('read', 'document'),
        );
    }

    #[Test]
    public function asksForTheUsersInTheDefaultTenant(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '{"resource":"document:budget","tenant":"default","users":{}}',
        ));

        $found = $this->permit->getAuthorizedUsers('read', 'document:budget', ['ip' => '1']);

        self::assertSame([], $found->users);
        $this->assertSent(
            'POST',
            '/authorized_users',
            '{"action":"read","resource":' . self::RESOURCE . ',"context":{"ip":"1"}}',
        );
    }

    // Role assignments of the container

    #[Test]
    public function readsAPageOfTheLocalRoleAssignments(): void
    {
        $this->server->then(StubServer::reply(
            200,
            '[{"user":"ann","role":"viewer","tenant":"acme"},{"user":"bob","role":"editor",'
                . '"tenant":"acme","resource":"document","resource_instance":"document:budget"}]',
        ));

        $page = $this->permit->getLocalRoleAssignments(
            new LocalRoleAssignmentFilter('a&b', 'editor', 'acme', 'document', 'document:budget'),
            page: 2,
            perPage: 2,
        );

        self::assertSame([2, null, null], [$page->page, $page->totalCount, $page->pageCount]);
        self::assertTrue($page->items[0]->equals(
            new LocalRoleAssignment('ann', 'viewer', 'acme', null),
        ));
        self::assertTrue($page->items[1]->equals(
            new LocalRoleAssignment('bob', 'editor', 'acme', 'document:budget'),
        ));
        $this->assertSent(
            'GET',
            '/local/role_assignments?user=a%26b&role=editor&tenant=acme&resource=document'
                . '&resource_instance=document%3Abudget&page=2&per_page=2',
        );
    }

    #[Test]
    public function readsAllLocalRoleAssignmentsPageByPage(): void
    {
        $assignment = '[{"user":"%s","role":"viewer","tenant":"acme"}]';
        $this->server->then(
            StubServer::reply(200, \sprintf($assignment, 'ann')),
            StubServer::reply(200, \sprintf($assignment, 'bob')),
            StubServer::reply(200, '[]'),
        );

        $all = $this->permit->getAllLocalRoleAssignments(
            new LocalRoleAssignmentFilter(tenant: 'acme'),
        );

        $this->assertNothingSent();
        self::assertSame(['ann', 'bob'], array_map(
            static fn(LocalRoleAssignment $assignment): string => $assignment->user,
            iterator_to_array($all, false),
        ));
        $path = '/local/role_assignments?tenant=acme&page=%d&per_page=100';
        foreach ([1, 2, 3] as $index => $page) {
            $this->assertRequest($index, 'GET', \sprintf($path, $page));
        }
    }

    /** @return iterable<string, array{string}> */
    public static function filterNames(): iterable
    {
        yield from self::named(['user', 'role', 'tenant', 'resource', 'resourceInstance']);
    }

    #[Test]
    #[DataProvider('filterNames')]
    public function refusesALocalFilterThatNamesNothing(string $name): void
    {
        $filter = new LocalRoleAssignmentFilter(...[$name => ' ']);
        $calls = [
            static fn(Permit $permit): mixed => $permit->getLocalRoleAssignments($filter),
            static fn(Permit $permit): mixed => $permit->getAllLocalRoleAssignments($filter),
        ];
        foreach ($calls as $call) {
            $this->assertRefused("{$name} is blank. Give a value, or leave it out.", $call);
        }
    }

    #[Test]
    #[DataProvider('filterNames')]
    public function refusesNullInALocalFilter(string $name): void
    {
        $this->expectException(\TypeError::class);

        $this->permit->getLocalRoleAssignments(
            // @phpstan-ignore argument.type (Null has to be refused, because it would list more.)
            new LocalRoleAssignmentFilter(...[$name => null]),
        );
    }

    #[Test]
    public function saysThatOnlyTheContainerHasLocalRoleAssignments(): void
    {
        $this->server->then(StubServer::reply(404));

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('Only the PDP container serves this call');

        $this->permit->getLocalRoleAssignments();
    }

    // Every call

    /** @param \Closure(Permit): mixed $call */
    #[Test]
    #[DataProvider('calls')]
    public function usesItsRouteAndAcceptsItsReply(
        \Closure $call,
        string $path,
        string $reply,
    ): void {
        $this->server->then(StubServer::reply(200, $reply));

        $call($this->permit);

        $requests = $this->server->requests();
        self::assertCount(1, $requests);
        self::assertSame("POST {$path}", "{$requests[0]['method']} {$requests[0]['target']}");
        self::assertStringNotContainsString('null', $requests[0]['body']);
        self::assertStringNotContainsString(
            'context',
            str_replace('"context":{"tenant":"default"}', '', $requests[0]['body']),
        );
    }

    /** @param \Closure(Permit): mixed $call */
    #[Test]
    #[DataProvider('calls')]
    public function refusesAReplyThatIsNotTheWholeJson(
        \Closure $call,
        string $path,
        string $reply,
    ): void {
        $bodies = [
            '',
            ' ',
            'null',
            'true',
            '"true"',
            '<html></html>',
            substr($reply, 0, -1),
            "{$reply}x",
            "{$reply}{$reply}",
            "/* */{$reply}",
            ")]}'\n{$reply}",
            "\u{FEFF}{$reply}",
            "[[{$reply}]]",
        ];
        foreach ($bodies as $body) {
            $this->assertUnexpected($body, $call);
        }
    }

    /** @param \Closure(Permit): mixed $call */
    #[Test]
    #[DataProvider('calls')]
    public function throwsForEveryErrorStatusAlsoIfTheBodyAllows(
        \Closure $call,
        string $path,
        string $reply,
    ): void {
        $failures = [
            302 => UnexpectedResponseException::class,
            400 => ApiException::class,
            401 => UnauthorizedException::class,
            403 => ForbiddenException::class,
            404 => NotFoundException::class,
            422 => ValidationException::class,
            505 => ServerException::class,
        ];
        $permit = $this->client(retry: new RetryPolicy(2, 0.0));
        foreach ($failures as $status => $class) {
            $this->server->then(StubServer::reply($status, $reply, ['Location' => '/allowed']));
            self::assertSame($class, self::failure($permit, $call)::class, "status {$status}");
        }
        self::assertCount(\count($failures), $this->server->requests());
    }

    /** @param \Closure(Permit): mixed $call */
    #[Test]
    #[DataProvider('calls')]
    public function sendsAgainAfterAFailureThatMayPass(
        \Closure $call,
        string $path,
        string $reply,
    ): void {
        $this->server->then(
            StubServer::reply(503, $reply),
            StubServer::drop(),
            StubServer::reply(200, $reply),
        );

        $call($this->client(retry: new RetryPolicy(2, 0.0)));

        $requests = $this->server->requests();
        self::assertCount(3, $requests);
        self::assertSame($requests[0]['body'], $requests[2]['body']);
    }

    /** @param \Closure(Permit): mixed $call */
    #[Test]
    #[DataProvider('calls')]
    public function throwsWhenEveryAttemptFails(\Closure $call, string $path, string $reply): void
    {
        $permit = $this->client(retry: new RetryPolicy(1, 0.0));
        $failures = [
            429 => RateLimitedException::class,
            500 => ServerException::class,
            502 => ServerException::class,
            503 => ServerException::class,
            504 => ServerException::class,
        ];
        foreach ($failures as $status => $class) {
            $step = StubServer::reply($status, $reply);
            $this->server->then($step, $step);
            self::assertSame($class, self::failure($permit, $call)::class, "status {$status}");
        }
        foreach ([StubServer::drop(), StubServer::cut()] as $step) {
            // On PHP 8.3, libcurl repeats a decision by itself if an open connection is lost.
            $permit = $this->client(retry: new RetryPolicy(1, 0.0));
            $this->server->then($step, $step);
            self::assertSame(ConnectionException::class, self::failure($permit, $call)::class);
        }
    }

    #[Test]
    public function endsAtTheTimeLimitOfThePdp(): void
    {
        $permit = $this->with(new ClientOptions(apiTimeout: 3.0, pdpTimeout: 0.4));
        $calls = [
            static fn(Permit $permit): mixed => $permit->check('ann', 'read', 'document'),
            static fn(Permit $permit): mixed => $permit->authZen()->metadata(),
        ];
        foreach ($calls as $call) {
            $this->server->then(StubServer::stall());
            $failure = self::failure($permit, $call);
            self::assertInstanceOf(TimeoutException::class, $failure);
            self::assertStringContainsString(' within 400 ms.', $failure->getMessage());
        }
    }

    /** @param \Closure(Permit): mixed $call */
    #[Test]
    #[DataProvider('calls')]
    public function saysThatOnlyTheContainerServesTheCall(
        \Closure $call,
        string $path,
        string $reply,
    ): void {
        $inContainer = \in_array($path, ['/allowed/all-tenants', '/allowed_url'], true);
        foreach ([404, 405, 501] as $status) {
            $this->server->then(StubServer::reply($status));
            $message = self::failure($this->permit, $call)->getMessage();
            self::assertSame(
                $inContainer,
                str_contains($message, 'Only the PDP container serves this call'),
                $message,
            );
            self::assertSame(
                $path === '/allowed/all-tenants',
                str_contains($message, 'getUserPermissions without tenants'),
                $message,
            );
        }
    }

    /** @param \Closure(Permit): mixed $call */
    #[Test]
    #[DataProvider('calls')]
    public function sendsTheContextOfTheClient(\Closure $call, string $path, string $reply): void
    {
        $this->server->then(StubServer::reply(200, $reply));
        $permit = $this->with(new ClientOptions(context: ['region' => 'eu', 'n' => [1e20, 2.0]]));

        $call($permit->withTimeout(5.0)->withScope('p', 'e'));

        self::assertSame(1, substr_count(
            $this->server->requests()[0]['body'],
            '"context":{"region":"eu","n":[1.0e+20,2.0]}',
        ));
    }

    // Contexts, attributes and tenants of the requests

    #[Test]
    public function mergesTheContextsAndThatOfTheCallWins(): void
    {
        $this->server->then(StubServer::reply(200, '{"allow":[{"allow":true},{"allow":true}]}'));
        $permit = $this->with(new ClientOptions(context: [
            'a' => 1,
            'b' => 1,
            'n' => 1,
            'o' => ['x' => 1, 'y' => ['deep' => 1, 'kept' => 1]],
            'p' => new \stdClass(),
            'names' => (object) ['0' => 'a', '1' => 'b'],
            'list' => ['a', 'b'],
            'map' => ['x' => 1],
        ]));
        $own = new CheckRequest('ann', 'read', 'document', [
            'b' => 2,
            'n' => null,
            'o' => ['y' => (object) ['deep' => 2], 'z' => 2],
            'p' => 2,
            'names' => (object) ['1' => 'c'],
            'list' => ['c'],
            'map' => [],
        ]);

        $permit->bulkCheck([$own, new CheckRequest('ann', 'read', 'document')]);

        $check = '{"user":{"key":"ann"},"action":"read","resource":{"type":"document",'
            . '"tenant":"default","context":{"tenant":"default"}},"context":%s}';
        $this->assertSent('POST', '/allowed/bulk', '[' . \sprintf(
            $check,
            '{"a":1,"b":2,"n":null,"o":{"x":1,"y":{"deep":2,"kept":1},"z":2},"p":2,'
                . '"names":{"0":"a","1":"c"},"list":["c"],"map":[]}',
        ) . ',' . \sprintf(
            $check,
            '{"a":1,"b":1,"n":1,"o":{"x":1,"y":{"deep":1,"kept":1}},"p":{},'
                . '"names":{"0":"a","1":"b"},"list":["a","b"],"map":{"x":1}}',
        ) . ']');
    }

    /** The application can still hold a value of the context by reference, or as an object. */
    #[Test]
    public function sendsTheContextThatTheClientWasBuiltWith(): void
    {
        $allow = StubServer::reply(200, '{"allow":true}');
        $decision = StubServer::reply(200, '{"decision":true}');
        $this->server->then($allow, $allow, $decision, $allow, $decision);
        $limits = ['max' => 1];
        $max = &$limits['max'];
        $plan = (object) ['name' => 'free'];
        $context = ['region' => 'eu', 'limits' => $limits, 'plans' => [$plan], 'mfa' => false];
        $mfa = &$context['mfa'];
        $permit = $this->with(new ClientOptions(context: $context));
        $subject = new AuthZenSubject('user', 'ann');
        $resource = new AuthZenResource('document', 'budget');
        $question = new AuthZenEvaluation($subject, 'read', $resource);

        $permit->check('ann', 'read', 'document', ['mfa' => true, 'limits' => ['max' => 9]]);
        $permit->check('bob', 'read', 'document');
        $permit->authZen()->evaluation($question);
        [$max, $plan->name, $mfa] = [5, 'paid', true];
        $permit->check('bob', 'read', 'document');
        $permit->withTimeout(5.0)->authZen()->evaluation($question);

        $sent = '"context":{"region":"eu","limits":{"max":%d},"plans":[{"name":"free"}],"mfa":%s}';
        foreach ($this->server->requests() as $index => ['body' => $body]) {
            $expected = $index === 0 ? \sprintf($sent, 9, 'true') : \sprintf($sent, 1, 'false');
            self::assertStringContainsString($expected, $body, "Request {$index}");
        }
    }

    /** An application can use one object for several checks, and change it in between. */
    #[Test]
    public function sendsWhatEachCheckWasCreatedWith(): void
    {
        $this->server->then(StubServer::reply(200, '{"allow":[{"allow":true},{"allow":false}]}'));
        $owner = new \stdClass();
        $level = null;

        $allowed = $this->permit->filterObjects(
            'ann',
            'read',
            ['ann', 'bob'],
            static function (string $name) use ($owner, &$level): CheckResource {
                [$owner->name, $level] = [$name, "of {$name}"];
                $attributes = ['owners' => [$owner], 'level' => &$level];

                return new CheckResource('document', $name, 'acme', $attributes, $attributes);
            },
        );

        self::assertSame(['ann'], $allowed);
        $sent = array_map(
            static fn(string $name): string => '{"owners":[{"name":"' . $name . '"}],'
                . '"level":"of ' . $name . '"',
            ['ann', 'bob'],
        );
        $body = $this->server->requests()[0]['body'];
        foreach ($sent as $attributes) {
            self::assertSame(2, substr_count($body, $attributes), $body);
        }
    }

    #[Test]
    public function sendsTheContextOfEachCall(): void
    {
        $own = ['ip' => '1', 'n' => 1e300];
        $this->server->then(
            StubServer::reply(200, '{"allow":true}'),
            StubServer::reply(200, '{"allow":true}'),
            StubServer::reply(200, '{"allowed_tenants":[]}'),
            StubServer::reply(200, '[]'),
            StubServer::reply(200, '{}'),
        );

        $this->permit->check('ann', 'read', 'document', $own);
        $this->permit->checkUrl('ann', 'GET', self::URL, 'acme', $own);
        $this->permit->checkInAllTenants('ann', 'read', 'document', $own);
        $this->permit->getUserTenants('ann', $own);
        $this->permit->getUserPermissions('ann', context: $own);

        foreach ($this->server->requests() as $request) {
            self::assertStringContainsString(
                '"context":{"ip":"1","n":1.0e+300}',
                $request['body'],
                $request['target'],
            );
        }
    }

    #[Test]
    public function refusesAContextThatIsAList(): void
    {
        $list = ['a'];
        $calls = [
            // @phpstan-ignore argument.type (A list has to be refused. It has no names.)
            static fn(Permit $permit): mixed => $permit->check('ann', 'read', 'document', $list),
            static fn(Permit $permit): mixed
                // @phpstan-ignore argument.type (A list has to be refused. It has no names.)
                => $permit->checkInAllTenants('ann', 'read', 'document', $list),
            static fn(Permit $permit): mixed
                // @phpstan-ignore argument.type (A list has to be refused. It has no names.)
                => $permit->checkUrl('ann', 'GET', self::URL, 'acme', $list),
            // @phpstan-ignore argument.type (A list has to be refused. It has no names.)
            static fn(Permit $permit): mixed => $permit->getUserTenants('ann', $list),
            static fn(Permit $permit): mixed
                // @phpstan-ignore argument.type (A list has to be refused. It has no names.)
                => $permit->getUserPermissions('ann', context: $list),
            static fn(Permit $permit): mixed
                // @phpstan-ignore argument.type (A list has to be refused. It has no names.)
                => $permit->getAuthorizedUsers('read', 'document', $list),
        ];
        $this->permit = $this->with(new ClientOptions(context: ['region' => 'eu']));
        foreach ($calls as $call) {
            $this->assertRefused('context is a list. Give each value a name.', $call);
        }
    }

    #[Test]
    public function sendsEverythingThatIsSet(): void
    {
        $this->server->then(StubServer::reply(200, '{"allow":true}'));
        $user = new CheckUser(
            'ann',
            ['level' => 3, 'team' => null],
            'ann@example.com',
            'Ann',
            'Lee',
        );
        $resource = new CheckResource(
            'document',
            'budget',
            'acme',
            ['secret' => false],
            ['tenant' => 'other'],
        );

        $this->permit->check($user, 'read', $resource, ['ip' => '1']);

        $this->assertSent(
            'POST',
            '/allowed',
            '{"user":{"key":"ann","first_name":"Ann","last_name":"Lee","email":"ann@example.com",'
                . '"attributes":{"level":3,"team":null}},"action":"read","resource":{'
                . '"type":"document","key":"budget","tenant":"acme","attributes":{"secret":false},'
                . '"context":{"tenant":"other"}},"context":{"ip":"1"}}',
        );
    }

    #[Test]
    public function keepsATenantThatIsNullInTheContextOfTheResource(): void
    {
        $this->server->then(StubServer::reply(200, '{"allow":true}'));

        $this->permit->check(
            'ann',
            'read',
            new CheckResource('document', context: ['tenant' => null, 'ip' => '1']),
        );

        $this->assertSent(
            'POST',
            '/allowed',
            '{"user":{"key":"ann"},"action":"read","resource":{"type":"document",'
                . '"tenant":"default","context":{"tenant":null,"ip":"1"}}}',
        );
    }

    #[Test]
    public function usesTheDefaultTenantOnlyForAResourceWithoutOne(): void
    {
        $reply = StubServer::reply(200, '{"allow":true}');
        $this->server->then($reply, $reply);
        $permit = $this->with(new ClientOptions(defaultTenant: 'acme'));

        $permit->check('ann', 'read', 'document:budget');
        $permit->check('ann', 'read', new CheckResource('document', 'budget', 'other'));

        foreach (['acme', 'other'] as $index => $tenant) {
            $body = str_replace('default', $tenant, self::CHECK);
            $this->assertRequest($index, 'POST', '/allowed', $body);
        }
    }

    /** @param \Closure(Permit): mixed $call */
    #[Test]
    #[DataProvider('calls')]
    public function asksForATenantOnlyWhereItIsNeeded(
        \Closure $call,
        string $path,
        string $reply,
    ): void {
        $permit = $this->with(new ClientOptions(defaultTenant: null));
        if (\in_array($this->dataName(), self::NEED_A_TENANT, true)) {
            $this->assertNeedsTenant($call, $permit);
            $this->assertNeedsTenant($call, $permit->withScope('p', 'e'));

            return;
        }
        $this->server->then(StubServer::reply(200, $reply), StubServer::reply(200, $reply));

        $call($permit);
        $call($this->permit);

        [$without, $with] = $this->server->requests();
        self::assertSame(
            $path === '/allowed/all-tenants'
                ? str_replace(',"tenant":"default"', '', $with['body'])
                : $with['body'],
            $without['body'],
        );
    }

    #[Test]
    public function refusesTheWholeCallIfOneResourceHasNoTenant(): void
    {
        $permit = $this->with(new ClientOptions(defaultTenant: null));
        $complete = new CheckRequest('ann', 'read', new CheckResource('document', tenant: 'a'));

        $this->assertNeedsTenant(static fn(Permit $permit): mixed => $permit->bulkCheck([
            $complete,
            self::budget(),
            $complete,
        ]), $permit);
        $this->assertNeedsTenant(static fn(Permit $permit): mixed => $permit->filterObjects(
            'ann',
            'read',
            ['a', 'b'],
            static fn(string $key): CheckResource|string => $key === 'a'
                ? new CheckResource('document', tenant: 'a')
                : 'document:b',
        ), $permit);
    }

    /** Only a custom policy reads the tenant in a context, so it does not say where to decide. */
    #[Test]
    public function takesNoTenantFromAContext(): void
    {
        $context = ['tenant' => 'acme'];
        $permit = $this->with(new ClientOptions(defaultTenant: null, context: $context));
        $resource = new CheckResource('document', context: $context);

        $this->assertNeedsTenant(
            static fn(Permit $permit): mixed => $permit->check('ann', 'read', $resource, $context),
            $permit,
        );
        $this->assertNeedsTenant(
            static fn(Permit $permit): mixed => $permit->getAuthorizedUsers(
                'read',
                $resource,
                $context,
            ),
            $permit,
        );
    }

    /** The PDP replaces only the field of the tenant, so a copy would name another one. */
    #[Test]
    public function sendsNoCopyOfTheTenantToTheCheckInAllTenants(): void
    {
        $reply = StubServer::reply(200, '{"allowed_tenants":[]}');
        $this->server->then($reply, $reply);
        $contexts = ['{"ip":"1"}' => ['ip' => '1'], '{"tenant":"own"}' => ['tenant' => 'own']];

        foreach ($contexts as $context) {
            $this->permit->checkInAllTenants(
                'ann',
                'read',
                new CheckResource('document', 'budget', 'acme', context: $context),
            );
        }

        foreach (array_keys($contexts) as $index => $context) {
            $this->assertRequest(
                $index,
                'POST',
                '/allowed/all-tenants',
                '{"user":{"key":"ann"},"action":"read","resource":{"type":"document",'
                    . "\"key\":\"budget\",\"tenant\":\"acme\",\"context\":{$context}}}",
            );
        }
    }

    #[Test]
    public function sendsTheUrlToCheck(): void
    {
        $this->server->then(StubServer::reply(200, '{"allow":true}'));

        $this->permit->checkUrl('ann', 'GET', self::URL, 'acme');

        $this->assertSent(
            'POST',
            '/allowed_url',
            '{"user":{"key":"ann"},"http_method":"GET","url":"https://app.example.com/a?b=c",'
                . '"tenant":"acme"}',
        );
    }

    /** @return iterable<string, array{string}> */
    public static function unusualKeys(): iterable
    {
        yield from self::named([
            ' a ',
            'a/b',
            '../x',
            'a%2Fb',
            'a:b',
            "\u{5D0}\u{1F600}",
            "\"\\\n<&'",
            '0',
            '1e3',
        ]);
    }

    #[Test]
    #[DataProvider('unusualKeys')]
    public function sendsUnusualKeysUnchanged(string $key): void
    {
        $this->server->then(StubServer::reply(200, '{"allow":true}'));

        $this->permit->check($key, $key, new CheckResource('document', $key, $key));

        $sent = json_encode($key);
        $this->assertSent(
            'POST',
            '/allowed',
            "{\"user\":{\"key\":{$sent}},\"action\":{$sent},\"resource\":{\"type\":\"document\","
                . "\"key\":{$sent},\"tenant\":{$sent},\"context\":{\"tenant\":{$sent}}}}",
        );
    }

    #[Test]
    public function namesTheTenantInAHeaderForProxies(): void
    {
        $reply = StubServer::reply(200, '{"allow":true}');
        $this->server->then($reply, $reply, StubServer::reply(200, '{"allow":[{"allow":true}]}'));

        $this->permit->check('ann', 'read', 'document');
        $this->permit->checkUrl('ann', 'GET', self::URL, 'acme!~');
        $this->permit->bulkCheck([self::budget()]);

        self::assertSame('default', $this->header(0, 'x-tenant-id'));
        self::assertSame('acme!~', $this->header(1, 'x-tenant-id'));
        self::assertSame('', $this->header(2, 'x-tenant-id'));
    }

    #[Test]
    public function leavesOutTheHeaderForATenantThatItCannotHold(): void
    {
        $tenants = ['a b', "\u{E9}", "a\r\nX-Other: b", "a\n"];
        foreach ($tenants as $index => $tenant) {
            $reply = StubServer::reply(200, '{"allow":true}');
            $this->server->then($reply, $reply);

            $this->permit->check('ann', 'read', new CheckResource('document', tenant: $tenant));
            $this->permit->checkUrl('ann', 'GET', self::URL, $tenant);

            foreach ([2 * $index, 2 * $index + 1] as $request) {
                self::assertSame('', $this->header($request, 'x-tenant-id'));
                self::assertSame('', $this->header($request, 'x-other'));
                self::assertStringContainsString(
                    '"tenant":' . json_encode($tenant, JSON_UNESCAPED_UNICODE),
                    $this->server->requests()[$request]['body'],
                );
            }
        }
    }

    #[Test]
    public function refusesABlankPartOfAUrlCheck(): void
    {
        $this->assertRefused(
            'httpMethod is blank.',
            static fn(Permit $permit): mixed => $permit->checkUrl('ann', '', self::URL, 'acme'),
        );
        $this->assertRefused(
            'url is blank.',
            static fn(Permit $permit): mixed => $permit->checkUrl('ann', 'GET', ' ', 'acme'),
        );
        $this->assertRefused(
            'tenant is blank.',
            static fn(Permit $permit): mixed => $permit->checkUrl('ann', 'GET', self::URL, ''),
        );
        $this->assertRefused(
            'action is blank.',
            static fn(Permit $permit): mixed => $permit->getAuthorizedUsers(' ', 'document'),
        );
    }

    #[Test]
    public function refusesAValueThatJsonHasNoFormFor(): void
    {
        $broken = ['a' => [['b' => "fin\xFF"]]];
        $this->assertRefused(
            'check.user.attributes.a[0].b is not valid UTF-8.',
            static fn(Permit $permit): mixed => $permit->check(
                new CheckUser('ann', $broken),
                'read',
                'document',
            ),
        );
        $this->assertRefused(
            'checks[1].context.a is not a finite number.',
            static fn(Permit $permit): mixed => $permit->bulkCheck([
                self::budget(),
                new CheckRequest('ann', 'read', 'document', ['a' => INF]),
            ]),
        );
        $this->assertRefused(
            'check.context.a has the type Permit\NotSet, which JSON has no form for.',
            static fn(Permit $permit): mixed => $permit->check(
                'ann',
                'read',
                'document',
                ['a' => NotSet::Value],
            ),
        );
    }

    // What the SDK shows

    #[Test]
    public function keepsPersonalDataOutOfATrace(): void
    {
        $permit = $this->permit;
        $data = ['a' => self::PERSONAL];
        $user = new CheckUser('ann', $data, self::PERSONAL, self::PERSONAL, self::PERSONAL);
        $check = new CheckRequest($user, 'read', 'document', $data);
        $this->server->then(...array_fill(0, 7, StubServer::reply(500, '{}')));
        $calls = [
            static fn(): mixed => $permit->check($user, 'read', 'document', $data),
            static fn(): mixed => $permit->bulkCheck([$check]),
            static fn(): mixed => $permit->filterObjects(
                $user,
                'read',
                [self::PERSONAL],
                static fn(): string => 'document',
                $data,
            ),
            static fn(): mixed => $permit->checkInAllTenants($user, 'read', 'document', $data),
            static fn(): mixed => $permit->checkUrl(
                $user,
                'GET',
                'https://example.com/?email=' . self::PERSONAL,
                'acme',
                $data,
            ),
            static fn(): mixed => $permit->getUserTenants($user, $data),
            static fn(): mixed => $permit->getUserPermissions($user, context: $data),
        ];
        foreach ($calls as $call) {
            $trace = Values::trace($call);
            self::assertStringContainsString('ServerException', $trace);
            self::assertStringNotContainsString(self::PERSONAL, $trace);
            self::assertStringNotContainsString(Values::SECRET, $trace);
        }
    }

    #[Test]
    public function hidesTheAttributesOfAReplyInItsText(): void
    {
        $attributes = '"attributes":{"a":"' . self::PERSONAL . '"}';
        $this->server->then(StubServer::reply(
            200,
            "{\"a\":{\"tenant\":{\"key\":\"t\",{$attributes}},\"resource\":{\"type\":\"document\","
                . "\"key\":\"budget\",{$attributes}},\"permissions\":[]}}",
        ));

        $permissions = $this->permit->getUserPermissions('ann')['a'];

        self::assertSame(
            'ObjectPermissions{"tenant":{"key":"t","attributes":"[REDACTED]"},"resource":'
                . '{"type":"document","key":"budget","attributes":"[REDACTED]"},"permissions":[],'
                . '"roles":[]}',
            (string) $permissions,
        );
        self::assertSame(self::PERSONAL, $permissions->tenant?->attributes['a']);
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

    private static function budget(): CheckRequest
    {
        return new CheckRequest('ann', 'read', 'document:budget');
    }

    /** @return list<mixed> */
    private static function filterNothing(Permit $permit): array
    {
        return $permit->filterObjects('ann', 'read', [], static fn(): string => 'document');
    }

    private function with(ClientOptions $options): Permit
    {
        return new Permit(Values::SECRET, $this->server->url, $this->server->url, $options);
    }

    /**
     * @param list<TenantDetails> $tenants
     * @return list<string>
     */
    private static function keys(array $tenants): array
    {
        return array_map(static fn(TenantDetails $tenant): string => $tenant->key, $tenants);
    }

    /** @param \Closure(Permit): mixed $call */
    private function assertUnexpected(string $reply, \Closure $call): UnexpectedResponseException
    {
        $this->server->then(StubServer::reply(200, $reply));
        $failure = self::failure($this->permit, $call);
        self::assertInstanceOf(UnexpectedResponseException::class, $failure, $reply);
        self::assertSame(200, $failure->status);

        return $failure;
    }

    /** @param \Closure(Permit): mixed $call */
    private static function failure(Permit $permit, \Closure $call): PermitException
    {
        try {
            $result = $call($permit);
        } catch (PermitException $e) {
            return $e;
        }
        self::fail('The call returned ' . json_encode($result));
    }

    /** @param \Closure(Permit): mixed $call */
    private function assertRefused(string $message, \Closure $call, ?Permit $permit = null): void
    {
        try {
            $call($permit ?? $this->permit);
        } catch (\InvalidArgumentException $e) {
            self::assertSame($message, $e->getMessage());
            $this->assertNothingSent();

            return;
        }
        self::fail('Nothing was refused.');
    }

    /** @param \Closure(Permit): mixed $call */
    private function assertNeedsTenant(\Closure $call, Permit $permit): void
    {
        $this->assertRefused(
            'The resource has no tenant, and the client has no default tenant. Give the tenant to'
                . ' new CheckResource().',
            $call,
            $permit,
        );
    }
}
