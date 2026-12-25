<?php

declare(strict_types=1);

namespace Permit\Tests\Docs;

use Permit\CheckRequest;
use Permit\CheckResource;
use Permit\CheckUser;
use Permit\ClientOptions;
use Permit\Exception\ApiException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Exception\ServerException;
use Permit\Exception\UnexpectedResponseException;
use Permit\Filter\RoleAssignmentFilter;
use Permit\Filter\UserFilter;
use Permit\LogEvent;
use Permit\Model\ApiKeyCreate;
use Permit\Model\AttributeType;
use Permit\Model\RoleUpdate;
use Permit\Model\UserCreate;
use Permit\Model\UserRoleCreate;
use Permit\Model\UserRoleRemove;
use Permit\Model\UserUpdate;
use Permit\NotSet;
use Permit\Permit;
use Permit\RetryPolicy;
use Permit\SyncWait;
use Permit\Tests\Conformance\Operation;
use Permit\Tests\Support\ServiceTestCase;
use Permit\Tests\Support\StubServer;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\Test;

/**
 * The 1.0 code of MIGRATION.md, and what the guide and its skill say about the SDK. The tests run
 * this code, and PHPStan checks it here.
 *
 * @phpstan-import-type Step from StubServer
 * @phpstan-type Block array{label: string, language: string, code: string}
 * @phpstan-type Route array{service: string, method: string, http_method: string, path: string}
 */
final class MigrationGuideTest extends ServiceTestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const string SKILL = 'permit-php-migrate';

    /** The changes that PHP does not report. */
    private const array SILENT = [
        'PHP-1-01', 'PHP-1-02', 'PHP-1-03', 'PHP-1-04', 'PHP-1-05', 'PHP-1-06', 'PHP-1-07',
        'PHP-1-08', 'PHP-1-09', 'PHP-1-10', 'PHP-1-11', 'PHP-1-12', 'PHP-1-13', 'PHP-1-14',
        'PHP-1-15', 'PHP-1-16',
    ];

    /** Applications name these IDs in their tickets and reports, so an ID never changes. */
    private const array OTHERS = [
        'PHP-1-20', 'PHP-1-21', 'PHP-1-22', 'PHP-1-27', 'PHP-1-28', 'PHP-1-23', 'PHP-1-24',
        'PHP-1-25', 'PHP-1-26', 'PHP-1-29', 'PHP-1-30',
    ];

    /** Names of the old client that the prose shows to say what they do now. */
    private const array OLD = ['first_name'];

    /** What every object of the Permit API has. */
    private const array COMMON = [
        'id' => '35e2a6ea1d3942bd8af03cfed98eb156',
        'organization_id' => 'o',
        'project_id' => 'p',
        'environment_id' => 'e',
        'created_at' => '2026-01-02T03:04:05+00:00',
        'updated_at' => '2026-01-02T03:04:05+00:00',
    ];

    #[Test]
    public function eachChangeHasItsIdAndTheSilentOnesComeFirst(): void
    {
        self::assertSame([...self::SILENT, ...self::OTHERS], array_keys(self::entries()));
    }

    #[Test]
    public function eachChangeShowsTheOldAndTheNewCode(): void
    {
        foreach (self::entries() as $id => $text) {
            $labels = array_column(self::blocks($text), 'label');
            self::assertContains('Before', $labels, $id);
            self::assertContains('1.0', $labels, $id);
        }
        self::assertNotContains('', array_column(self::blocks(self::guide()), 'label'));
    }

    #[Test]
    public function theGuideShowsOnlyCodeOfThisClass(): void
    {
        $source = self::read('tests/Docs/MigrationGuideTest.php');
        $code = self::compact($source);
        $samples = self::samples();
        self::assertGreaterThan(20, \count($samples));
        foreach ($samples as $sample) {
            [$imports, $rest] = self::splitImports($sample);
            self::assertStringContainsString(self::compact($rest), $code, $rest);
            foreach ($imports as $class) {
                self::assertStringContainsString("\nuse {$class};\n", $source);
            }
        }
    }

    /** A reader copies a sample with its imports, so none can be missing. */
    #[Test]
    public function everySampleImportsItsClasses(): void
    {
        foreach (self::samples() as $sample) {
            [$imports, $rest] = self::splitImports($sample);
            preg_match_all(
                '/(?:new |catch \(|\()([A-Z]\w+)|(?<![\\\\\w])([A-Z]\w+)::/',
                $rest,
                $used,
            );
            $names = array_filter(
                [...$used[1], ...$used[2]],
                static fn(string $name): bool => preg_match('/[a-z]/', $name) === 1,
            );
            $imported = array_map(
                static fn(string $class): string => substr((string) strrchr($class, '\\'), 1),
                $imports,
            );
            self::assertEqualsCanonicalizing($imported, array_values(array_unique($names)), $rest);
        }
    }

    #[Test]
    public function everyNameOfTheNewVersionExists(): void
    {
        $names = self::names();
        $unknown = [];
        foreach (self::spans() as $span) {
            preg_match_all('/(\w+)\(\)->(\w+)/', $span, $calls, PREG_SET_ORDER);
            foreach ($calls as [, $service, $method]) {
                if (!method_exists(Operation::classOf($service), $method)) {
                    $unknown[] = $span;
                }
            }
            preg_match_all('/\$permit->(\w+)/', $span, $calls);
            foreach ($calls[1] as $method) {
                if (!method_exists(Permit::class, $method)) {
                    $unknown[] = $span;
                }
            }
            preg_match_all('/new (\w+)\((\w+):/', $span, $calls, PREG_SET_ORDER);
            foreach ($calls as [, $class, $argument]) {
                if (!\in_array("{$class}({$argument}:", $names, true)) {
                    $unknown[] = $span;
                }
            }
            preg_match_all('/\b(\w*[a-z]\w*)::(\w+)/', $span, $members, PREG_SET_ORDER);
            foreach ($members as [$member]) {
                if (!\in_array($member, $names, true)) {
                    $unknown[] = $span;
                }
            }
            // A class, a method, a property, or the name of an argument.
            preg_match_all(
                '/(?:\A|new )\\\\?([A-Z]\w*[a-z]\w*)(?=\z|\()|(\w+)\(|->(\w+)|(\w+): /',
                $span,
                $words,
            );
            foreach (array_merge(...\array_slice($words, 1)) as $word) {
                if ($word !== '' && !\in_array($word, [...$names, ...self::OLD], true) && !self::isOfPhp($word)) {
                    $unknown[] = $span;
                }
            }
        }

        self::assertSame([], array_values(array_unique($unknown)));
    }

    /** A single word in a column of the new version is an argument, a property or a method. */
    #[Test]
    public function everyWordInAColumnOfTheNewVersionExists(): void
    {
        $words = [];
        foreach (self::entries() as $text) {
            foreach (self::rows($text, 'Before') as [, $new]) {
                preg_match_all('/`([a-z]\w*)`/', $new, $found);
                $words = [...$words, ...$found[1]];
            }
        }

        $unknown = array_filter(
            array_diff($words, self::names()),
            static fn(string $word): bool => !self::isOfPhp($word),
        );
        self::assertGreaterThan(20, \count($words));
        self::assertSame([], array_values($unknown));
    }

    #[Test]
    public function everyClassOfTheOldClientHasAService(): void
    {
        $rows = self::rows(self::entries()['PHP-1-24'], 'Before', '1.0', 'Other names');
        self::assertCount(19, $rows);
        foreach ($rows as [, $service, $others]) {
            $class = Operation::classOf(trim($service, '`()'));
            preg_match_all('/ (?:is|or) `(\w+)`/', $others, $methods);
            foreach ($methods[1] as $method) {
                self::assertTrue(method_exists($class, $method), "{$class}::{$method}");
            }
        }
    }

    #[Test]
    public function everyRouteLeadsToItsMethod(): void
    {
        $rows = self::rows(self::entries()['PHP-1-30'], 'Route', '1.0');
        foreach (self::operations() as $operation) {
            ['service' => $service, 'method' => $method, 'path' => $path] = $operation;
            $isDecision = $service === 'permit' && $method !== 'getScope';
            $request = $isDecision ? "{$operation['http_method']} {$path}" : $path;
            $longest = 0;
            $found = '';
            foreach ($rows as [$routes, $new]) {
                preg_match_all('/`([^`]+)`/', $routes, $templates);
                foreach ($templates[1] as $template) {
                    if (self::covers($template, $request) && \strlen($template) > $longest) {
                        [$longest, $found] = [\strlen($template), $new];
                    }
                }
            }
            $expected = match (true) {
                $service === 'permit' => '$permit->' . $method,
                $service === 'authZen' => '`$permit->authZen()`',
                default => "`{$service}()`",
            };
            self::assertStringContainsString($expected, $found, "{$service}.{$method}");
        }
    }

    #[Test]
    public function everyLinkLeadsSomewhere(): void
    {
        $guide = self::guide();
        preg_match_all('/^#+ (.+)$/m', $guide, $headings);
        $anchors = array_map(self::anchor(...), $headings[1]);
        preg_match_all('/\]\(([^)]+)\)/', $guide, $links);
        self::assertGreaterThan(20, \count($links[1]));
        foreach ($links[1] as $link) {
            if (str_starts_with($link, '#')) {
                self::assertContains(substr($link, 1), $anchors);
                continue;
            }
            [$file, $anchor] = [...explode('#', $link, 2), ''];
            preg_match_all('/^#+ (.+)$/m', self::read($file), $headings);
            $anchorsThere = array_map(self::anchor(...), $headings[1]);
            self::assertContains($anchor, ['', ...$anchorsThere], $link);
        }
        preg_match_all('/\]\[(\w+)\]/', $guide, $used);
        preg_match_all('/^\[(\w+)\]: https:/m', $guide, $defined);
        self::assertEqualsCanonicalizing($defined[1], array_unique($used[1]));
    }

    #[Test]
    public function theSkillNamesEverySilentChange(): void
    {
        $skill = self::read('.agents/skills/' . self::SKILL . '/SKILL.md');
        $found = [];
        foreach (self::rows($skill, 'Search for', 'Entry') as [, $entry]) {
            preg_match_all('/PHP-1-\d\d/', $entry, $ids);
            $found = [...$found, ...$ids[0]];
        }
        preg_match_all('/PHP-1-\d\d/', $skill, $named);

        self::assertStringStartsWith("---\nname: " . self::SKILL . "\ndescription: ", $skill);
        self::assertStringContainsString('/blob/main/MIGRATION.md', $skill);
        self::assertSame([], array_diff(self::SILENT, $found));
        self::assertEqualsCanonicalizing(
            [...self::SILENT, ...self::OTHERS],
            array_values(array_unique($named[0])),
        );
    }

    #[Test]
    public function aFailedCheckThrowsAPermitException(): void
    {
        $permit = $this->permit;
        $this->server->then(StubServer::reply(500, '{}'));

        try {
            $allowed = $permit->check('alice', 'read', 'document');
        } catch (PermitException $e) {
            $reason = $e->getMessage();
            $allowed = false;
        }

        self::assertFalse($allowed);
        self::assertStringStartsWith('check: status 500', $reason ?? '');
        $this->server->then(StubServer::reply(500, '{}'));
        $this->expectException(\RuntimeException::class);
        $permit->check('alice', 'read', 'document');
    }

    #[Test]
    public function theTableOfStatusesIsRight(): void
    {
        $table = self::entries()['PHP-1-01'];
        preg_match_all('/`(\w+Exception)` \((\d{3})/', $table, $classes, PREG_SET_ORDER);
        self::assertCount(7, $classes);
        foreach ($classes as [, $class, $status]) {
            $this->server->then(StubServer::reply((int) $status, '{}'));
            try {
                $this->permit->users()->get('alice');
                self::fail("Status {$status} did not throw.");
            } catch (ApiException $e) {
                self::assertSame("Permit\\Exception\\{$class}", $e::class);
                self::assertSame((int) $status, $e->getCode());
                self::assertSame((int) $status, $e->status);
            }
        }
    }

    #[Test]
    public function aTextWithAColonNamesOneObject(): void
    {
        $permit = $this->permit;
        $this->server->then(self::allow(), self::allow());

        $document = new CheckResource('document', 'doc-1', tenant: 'acme');
        $allowed = $permit->check('alice', 'read', $document);

        self::assertTrue($allowed);
        $this->assertSent('POST', '/allowed', self::question('acme', key: 'doc-1'));
        $permit->check('alice', 'read', 'document:doc-1');
        $this->assertRequest(1, 'POST', '/allowed', self::question('default', key: 'doc-1'));
        self::assertTrue(
            CheckResource::of('document:doc-1')->equals(new CheckResource('document', 'doc-1')),
        );
        self::assertRefused(static fn() => new CheckResource('document:doc-1'));
        self::assertRefused(static fn() => $permit->check('alice', 'read', 'document:'));
    }

    #[Test]
    public function theClientAsksThePdpThatTheApplicationNames(): void
    {
        $apiKey = Values::SECRET;

        $permit = new Permit($apiKey, 'https://cloudpdp.api.permit.io');

        self::assertStringContainsString('https://cloudpdp.api.permit.io', print_r($permit, true));
        $empty = ['PERMIT_PDP_URL' => '', 'PERMIT_API_URL' => ''];
        self::withEnvironment($empty, static function (): void {
            $shown = print_r(new Permit(Values::SECRET), true);
            self::assertStringContainsString('http://localhost:7766', $shown);
            self::assertStringContainsString('https://api.permit.io', $shown);
        });
    }

    #[Test]
    public function theClientReadsThreeVariables(): void
    {
        $url = $this->server->url;
        $this->server->then(self::allow());
        $variables = [
            'PERMIT_API_KEY' => Values::SECRET,
            'PERMIT_PDP_URL' => $url,
            'PERMIT_API_URL' => "{$url}/api",
        ];
        self::withEnvironment($variables, static function () use ($url): void {
            $permit = new Permit();

            self::assertTrue($permit->check('alice', 'read', 'document'));
            self::assertStringContainsString("{$url}/api", print_r($permit, true));
        });

        self::assertSame('Bearer ' . Values::SECRET, $this->header(0, 'Authorization'));
        self::assertRefused(static fn() => new Permit(''));
    }

    #[Test]
    public function aCallHasOneTimeLimitAndIsRepeatedOnlyIfThatIsSafe(): void
    {
        [$apiKey, $pdpUrl] = [Values::SECRET, $this->server->url];

        $permit = new Permit($apiKey, $pdpUrl, options: new ClientOptions(
            apiTimeout: 10.0,
            pdpTimeout: 3.0,
            retry: new RetryPolicy(retries: 1, maxWait: 0.5),
        ));

        self::assertStringContainsString('[apiTimeout] => 10', print_r($permit, true));
        self::assertStringContainsString('[pdpTimeout] => 3', print_r($permit, true));
        self::assertSame(30.0, (new ClientOptions())->timeout);
        self::assertSame(3, (new ClientOptions())->retry->retries);

        $permit = $this->client(retry: new RetryPolicy(3, 0.0));
        $failed = StubServer::reply(503, '{}');
        $this->server->then($failed, $failed, $failed, self::allow());
        self::assertTrue($permit->check('alice', 'read', 'document'));
        $this->server->then($failed);
        $this->expectException(ServerException::class);
        $permit->users()->create(new UserCreate('alice'));
    }

    #[Test]
    public function aResourceWithoutATenantIsInTheDefaultTenant(): void
    {
        [$apiKey, $pdpUrl] = [Values::SECRET, $this->server->url];
        $this->server->then(self::allow(), self::allow(), self::json(['resource' => 'document:*',
            'tenant' => 'default', 'users' => new \stdClass()]));

        $permit = new Permit($apiKey, $pdpUrl, options: new ClientOptions(defaultTenant: null));
        $document = new CheckResource('document', 'doc-1', tenant: 'acme');
        $allowed = $permit->check('alice', 'read', $document);

        self::assertTrue($allowed);
        self::assertRefused(static fn() => $permit->check('alice', 'read', 'document'));
        $this->assertSent('POST', '/allowed', self::question('acme', key: 'doc-1'));
        $this->permit->check('alice', 'read', 'document');
        $this->assertRequest(1, 'POST', '/allowed', self::question('default'));
        $this->permit->getAuthorizedUsers('read', 'document');
        $this->assertRequest(2, 'POST', '/authorized_users', (string) json_encode([
            'action' => 'read',
            'resource' => self::resource('default'),
        ]));
    }

    #[Test]
    public function aListIsOnePageAndAllReadsEveryPage(): void
    {
        $permit = $this->permit;
        $role = ['key' => 'viewer', 'name' => 'Viewer', ...self::COMMON];
        $empty = self::json([]);
        $this->server->then(self::json([$role]), self::json([$role]), $empty, $empty);
        $names = [];

        $roles = $permit->roles()->list(perPage: 100);
        $hasRoles = count($roles) > 0;
        foreach ($permit->roles()->all() as $role) {
            $names[] = $role->name;
        }

        self::assertTrue($hasRoles);
        self::assertSame(['Viewer'], $names);
        self::assertStringEndsWith('page=1&per_page=100', $this->server->requests()[0]['target']);
        $page = $permit->roles()->list();
        self::assertStringNotContainsString('per_page', $this->server->requests()[3]['target']);
        self::assertSame([], $page->items);
    }

    #[Test]
    public function nullInAnUpdateClearsTheField(): void
    {
        $permit = $this->permit;
        $user = self::json(['key' => 'alice', ...self::COMMON]);
        $this->server->then($user, $user);
        [$email, $firstName] = self::values(null, 'Ann');

        $changes = new UserUpdate(
            email: $email ?? NotSet::Value,
            firstName: $firstName ?? NotSet::Value,
        );
        $permit->users()->update('alice', $changes);

        $this->assertSent('PATCH', '/v2/facts/p/e/users/alice', '{"first_name":"Ann"}');
        $permit->users()->update('alice', new UserUpdate(email: null));
        $this->assertRequest(1, 'PATCH', '/v2/facts/p/e/users/alice', '{"email":null}');
        self::assertSame('{"key":"alice"}', json_encode(new UserCreate('alice', email: null)));
    }

    #[Test]
    public function attributesAreArraysAtEveryDepth(): void
    {
        $values = '{"address":{"city":"Delft"},"empty":{},"none":[],"big":12345678901234567890}';
        $this->server->then(StubServer::reply(200, '{"key":"acme","name":"Acme","last_action_at":'
            . "\"2026-01-02T03:04:05Z\",\"attributes\":{$values},"
            . substr((string) json_encode(self::COMMON), 1)));
        $tenant = $this->permit->tenants()->get('acme');

        $address = $tenant->attributes['address'] ?? null;
        $city = is_array($address) ? $address['city'] ?? null : null;

        self::assertSame('Delft', $city);
        self::assertSame('12345678901234567890', $tenant->attributes['big'] ?? null);
        self::assertInstanceOf(\stdClass::class, $tenant->attributes['empty'] ?? null);
        self::assertSame([], $tenant->attributes['none'] ?? null);
        $this->server->then(self::json(['key' => 'alice', ...self::COMMON]));
        $attributes = ['none' => [], 'empty' => new \stdClass()];
        $this->permit->users()->create(new UserCreate('alice', $attributes));
        $body = '{"attributes":{"none":[],"empty":{}},"key":"alice"}';
        self::assertSame($body, $this->server->requests()[1]['body'] ?? null);
    }

    #[Test]
    public function anEnumValueOfAReplyIsAText(): void
    {
        $reply = ['key' => 'level', 'type' => 'number', 'built_in' => false, 'resource_id' => 'r',
            'resource_key' => '__user', ...self::COMMON];
        $this->server->then(self::json($reply), self::json(['type' => 'new', ...$reply]));
        $attribute = $this->permit->userAttributes()->get('level');

        $isNumber = $attribute->type === AttributeType::Number->value;

        self::assertTrue($isNumber);
        self::assertSame(AttributeType::Number, AttributeType::tryFrom($attribute->type));
        $this->server->then(self::json([...$reply, 'type' => 'new']));
        self::assertSame('number', $this->permit->userAttributes()->get('level')->type);
        self::assertSame('new', $this->permit->userAttributes()->get('level')->type);
    }

    #[Test]
    public function aRedirectThrows(): void
    {
        $location = ['Location' => "{$this->server->url}/other"];
        $this->server->then(StubServer::reply(307, '', $location));

        $this->expectException(UnexpectedResponseException::class);
        $this->permit->check('alice', 'read', 'document');
    }

    #[Test]
    public function aRepeatedDeleteSucceedsWhenTheObjectIsGone(): void
    {
        $permit = $this->permit;
        $missing = StubServer::reply(404, '{"error_code":"NOT_FOUND","message":"no such user"}');
        $this->server->then($missing);

        try {
            $permit->users()->delete('alice');
        } catch (NotFoundException) {
            // The user is gone already.
        }

        $this->assertSent('DELETE', '/v2/facts/p/e/users/alice');
        $permit = $this->client(retry: new RetryPolicy(3, 0.0));
        $this->server->then(StubServer::drop(), $missing, StubServer::drop(), $missing);
        $permit->users()->delete('alice');
        $this->expectException(NotFoundException::class);
        $permit->users()->unassignRole('alice', new UserRoleRemove('viewer', 'acme'));
    }

    #[Test]
    public function textFormsHidePersonalDataAndCredentials(): void
    {
        $permit = $this->permit;
        $newKey = new ApiKeyCreate('o');
        $user = ['key' => 'alice', 'email' => 'alice@example.com', ...self::COMMON];
        $key = ['owner_type' => 'member', 'secret' => Values::SECRET, ...self::COMMON];
        $this->server->then(self::json($user), self::json($key), self::json($user));

        $json = json_encode($permit->users()->get('alice'), JSON_THROW_ON_ERROR);
        $secret = $permit->apiKeys()->create($newKey)->secret?->reveal();

        self::assertStringContainsString('"email":"alice@example.com"', $json);
        self::assertStringContainsString('"first_name":null', $json);
        self::assertStringContainsString('"created_at":"2026-01-02T03:04:05.000000+00:00"', $json);
        self::assertSame(Values::SECRET, $secret);
        $alice = $permit->users()->get('alice');
        foreach ([(string) $alice, print_r($alice, true)] as $text) {
            self::assertStringContainsString('[REDACTED]', $text);
            self::assertStringNotContainsString('alice@example.com', $text);
        }
        self::assertStringStartsWith('UserRead{', "{$alice}");
    }

    #[Test]
    public function argumentsThatAMethodDoesNotHaveAreDropped(): void
    {
        $permit = $this->permit;
        $done = StubServer::reply(204);
        $this->server->then($done, $done, $done);

        $permit->users()->delete('alice');
        $permit->tenants()->removeUser('acme', 'alice');

        $this->assertRequest(0, 'DELETE', '/v2/facts/p/e/users/alice');
        $this->assertRequest(1, 'DELETE', '/v2/facts/p/e/tenants/acme/users/alice');
        $permit->users()->delete(...self::texts('my-project', 'my-environment', 'alice'));
        $this->assertRequest(2, 'DELETE', '/v2/facts/p/e/users/my-project');
    }

    #[Test]
    public function blankKeysAndEmptyFiltersThrow(): void
    {
        $permit = $this->permit;
        [$id] = self::values(null);

        $allowed = $id !== null && $permit->check(
            'alice',
            'read',
            new CheckResource('document', $id, tenant: 'acme'),
        );

        self::assertFalse($allowed);
        $refused = [
            static fn() => $permit->check(' ', 'read', 'document'),
            static fn() => $permit->check('alice', '', 'document'),
            static fn() => new CheckResource('document', ''),
            static fn() => new CheckResource('document', tenant: ''),
            static fn() => $permit->getUserPermissions('alice', tenants: []),
            static fn() => $permit->roleAssignments()->list(new RoleAssignmentFilter(users: [])),
            static fn() => $permit->users()->get('a/b'),
            static fn() => $permit->users()->get("a\n"),
            static fn() => $permit->users()->get('..'),
            static fn() => new Permit(''),
            static fn() => new Permit(Values::SECRET, 'http://alice:x@localhost'),
            static fn() => new Permit(Values::SECRET, 'http://localhost/?a=b'),
            static fn() => new Permit(Values::SECRET, 'http://localhost/#a'),
        ];
        array_map(self::assertRefused(...), $refused);
        $this->assertNothingSent();
    }

    #[Test]
    public function aDateDoesNotChange(): void
    {
        $this->server->then(self::json(['key' => 'viewer', 'name' => 'Viewer', ...self::COMMON]));
        $role = $this->permit->roles()->get('viewer');

        $expires = $role->createdAt->modify('+90 days');

        self::assertSame('2026-04-02', $expires->format('Y-m-d'));
        self::assertSame('2026-01-02', $role->createdAt->format('Y-m-d'));
    }

    #[Test]
    public function oneClientHasEveryGroupOfCalls(): void
    {
        [$apiKey, $pdpUrl] = [Values::SECRET, $this->server->url];
        $this->server->then(self::allow());

        $permit = new Permit($apiKey, $pdpUrl);
        $users = $permit->users();

        self::assertEquals($permit->users(), $users);
        self::assertTrue($permit->check('alice', 'read', 'document'));
    }

    #[Test]
    public function theClientKnowsItsProjectAndEnvironment(): void
    {
        $permit = $this->permit;
        $reply = self::json(['key' => 'alice', ...self::COMMON]);
        $this->server->then($reply, $reply);

        $user = $permit->users()->get('alice');
        $inStaging = $permit->withScope('my-project', 'staging')->users()->get('alice');

        self::assertTrue($user->equals($inStaging));
        self::assertSame('o', $user->organizationId);
        $this->assertRequest(0, 'GET', '/v2/facts/p/e/users/alice');
        $this->assertRequest(1, 'GET', '/v2/facts/my-project/staging/users/alice');
        self::assertSame('p', $permit->getScope()->project);
        self::assertSame('e', $permit->getScope()->environment);
    }

    #[Test]
    public function severalChecksAreOneRequest(): void
    {
        $permit = $this->permit;
        $this->server->then(self::json(['allow' => [['allow' => true], ['allow' => false]]]));

        [$canRead, $canDelete] = $permit->bulkCheck([
            new CheckRequest('alice', 'read', 'document:doc-1'),
            new CheckRequest('alice', 'delete', 'document:doc-1'),
        ]);

        self::assertSame([true, false], [$canRead, $canDelete]);
        self::assertCount(1, $this->server->requests());
    }

    #[Test]
    public function theLoggerGetsAnEventForEachRequest(): void
    {
        [$apiKey, $pdpUrl] = [Values::SECRET, $this->server->url];
        $this->server->then(self::allow());
        $logger = new class {
            /** @var list<string> */
            public array $lines = [];

            /** @param array<string, mixed> $context */
            public function log(string $level, string $message, array $context): void
            {
                $this->lines[] = "{$level} {$message} " . json_encode($context);
            }
        };

        $permit = new Permit($apiKey, $pdpUrl, options: new ClientOptions(
            logger: static function (LogEvent $event) use ($logger): void {
                $logger->log($event->level, $event->message, $event->context);
            },
        ));

        $permit->check('alice', 'read', 'document');
        self::assertCount(1, $logger->lines);
        self::assertStringStartsWith('debug POST /allowed 200', $logger->lines[0]);
    }

    #[Test]
    public function aCheckHasAttributesAndAContext(): void
    {
        $permit = $this->permit;
        $this->server->then(self::allow());

        $allowed = $permit->check(
            new CheckUser('alice', attributes: ['level' => 3]),
            'read',
            new CheckResource('document', 'doc-1', tenant: 'acme'),
            context: ['ip' => '192.0.2.7'],
        );

        self::assertTrue($allowed);
        $this->assertSent('POST', '/allowed', (string) json_encode([
            'user' => ['key' => 'alice', 'attributes' => ['level' => 3]],
            'action' => 'read',
            'resource' => self::resource('acme', 'doc-1'),
            'context' => ['ip' => '192.0.2.7'],
        ]));
        $parameters = (new \ReflectionMethod($permit, 'check'))->getParameters();
        self::assertSame('array', (string) ($parameters[3] ?? null)?->getType());
    }

    #[Test]
    public function rolesTakeATenantAndPermissionsAreAList(): void
    {
        $permit = $this->permit;
        $assignment = ['user' => 'alice', 'role' => 'viewer', 'tenant' => 'acme', 'user_id' => 'u',
            'role_id' => 'r', 'tenant_id' => 't', ...self::COMMON];
        $role = ['key' => 'viewer', 'name' => 'Viewer', ...self::COMMON];
        $this->server->then(self::json($assignment), self::json($role));

        $permit->users()->assignRole('alice', new UserRoleCreate('viewer', tenant: 'acme'));
        $permit->roles()->assignPermissions('viewer', ['document:read']);

        $body = '{"role":"viewer","tenant":"acme"}';
        $this->assertRequest(0, 'POST', '/v2/facts/p/e/users/alice/roles', $body);
        $body = '{"permissions":["document:read"]}';
        $this->assertRequest(1, 'POST', '/v2/schema/p/e/roles/viewer/permissions', $body);
    }

    #[Test]
    public function factsCanGoThroughThePdp(): void
    {
        [$apiKey, $pdpUrl] = [Values::SECRET, $this->server->url];
        $this->server->then(self::json(['key' => 'alice', ...self::COMMON]));

        $permit = new Permit($apiKey, $pdpUrl, options: new ClientOptions(
            factsViaPdp: true,
            waitForSync: new SyncWait(5.0),
        ));
        $permit->users()->create(new UserCreate('alice'));

        $this->assertSent('POST', '/facts/users', '{"key":"alice"}');
        self::assertSame('5', $this->header(0, 'X-Wait-Timeout'));
    }

    #[Test]
    public function aModelHasNamedArgumentsAndProperties(): void
    {
        $permit = $this->permit;
        $reply = ['key' => 'alice', 'first_name' => 'Alice', ...self::COMMON];
        $this->server->then(self::json($reply));

        $new = new UserCreate('alice', firstName: 'Alice', email: 'alice@example.com');
        $user = $permit->users()->create($new);
        $name = $user->firstName ?? $user->key;

        self::assertSame('Alice', $name);
        $body = '{"key":"alice","first_name":"Alice","email":"alice@example.com"}';
        $this->assertSent('POST', '/v2/facts/p/e/users', $body);
        self::assertArrayNotHasKey('first_name', get_object_vars($user));
        self::assertTrue((new \ReflectionClass($user))->isReadOnly());
    }

    #[Test]
    public function aPageHasItemsAndCounts(): void
    {
        $permit = $this->permit;
        $user = ['key' => 'alice', ...self::COMMON];
        $this->server->then(self::json(['data' => [$user], 'total_count' => 7, 'page_count' => 1]));
        $keys = [];

        $page = $permit->users()->list(new UserFilter(search: 'ali'), page: 1, perPage: 50);
        $total = $page->totalCount;
        foreach ($page as $user) {
            $keys[] = $user->key;
        }

        self::assertSame(7, $total);
        self::assertSame(['alice'], $keys);
        $this->assertSent('GET', '/v2/facts/p/e/users?search=ali&page=1&per_page=50');
    }

    #[Test]
    public function aRoleNamesTheRolesThatItExtends(): void
    {
        $permit = $this->permit;
        $this->server->then(self::json(['key' => 'editor', 'name' => 'Editor', ...self::COMMON]));

        $permit->roles()->update('editor', new RoleUpdate(extendedRoles: ['viewer']));

        $this->assertSent('PATCH', '/v2/schema/p/e/roles/editor', '{"extends":["viewer"]}');
    }

    #[Test]
    public function aCheckReplacesARequestToThePdp(): void
    {
        $permit = $this->permit;
        $this->server->then(self::allow());

        $allowed = $permit->check('alice', 'read', new CheckResource('document', tenant: 'acme'));

        self::assertTrue($allowed);
        $this->assertSent('POST', '/allowed', self::question('acme'));
    }

    private static function assertRefused(\Closure $call): void
    {
        try {
            $call();
        } catch (\InvalidArgumentException) {
            return;
        }
        self::fail('The value was not refused.');
    }

    /** @return Step */
    private static function allow(): array
    {
        return self::json(['allow' => true]);
    }

    /** @return Step */
    private static function json(mixed $value): array
    {
        return StubServer::reply(200, json_encode($value, JSON_THROW_ON_ERROR));
    }

    /** Returns the body of a check that asks whether alice may read. */
    private static function question(string $tenant, ?string $key = null): string
    {
        return json_encode([
            'user' => ['key' => 'alice'],
            'action' => 'read',
            'resource' => self::resource($tenant, $key),
        ], JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private static function resource(string $tenant, ?string $key = null): array
    {
        return ['type' => 'document', 'tenant' => $tenant, 'context' => ['tenant' => $tenant]]
            + ($key === null ? [] : ['key' => $key]);
    }

    /** @return list<string|null> The same values, with a type that says that each can be null */
    private static function values(?string ...$values): array
    {
        return array_values($values);
    }

    /** @return list<string> The same texts, as a list whose length the analyser doesn't know */
    private static function texts(string ...$texts): array
    {
        return array_values($texts);
    }

    /** @param array<string, string> $variables */
    private static function withEnvironment(array $variables, \Closure $run): void
    {
        $before = [];
        try {
            foreach ($variables as $name => $value) {
                $before[$name] = getenv($name);
                putenv("{$name}={$value}");
            }
            $run();
        } finally {
            foreach ($before as $name => $value) {
                putenv($value === false ? $name : "{$name}={$value}");
            }
        }
    }

    private static function read(string $path): string
    {
        return (string) file_get_contents(self::ROOT . "/{$path}");
    }

    private static function guide(): string
    {
        return self::read('MIGRATION.md');
    }

    /** @return array<string, string> The text of each entry, by its ID */
    private static function entries(): array
    {
        $heading = '/^### (PHP-\d+-\d\d) · /m';
        $parts = preg_split($heading, self::guide(), flags: PREG_SPLIT_DELIM_CAPTURE);
        $entries = [];
        foreach (array_chunk(\array_slice($parts === false ? [] : $parts, 1), 2) as $part) {
            [$id, $text] = [$part[0], $part[1] ?? ''];
            self::assertArrayNotHasKey($id, $entries);
            $entries[$id] = explode("\n## ", $text)[0];
        }

        return $entries;
    }

    /** @return list<Block> */
    private static function blocks(string $text): array
    {
        $block = '/(?:^(Before|1\.0):\n\n)?^```(\w*)\n(.*?)^```$/ms';
        preg_match_all($block, $text, $found, PREG_SET_ORDER);

        return array_map(
            static fn(array $block): array
                => ['label' => $block[1], 'language' => $block[2], 'code' => $block[3]],
            $found,
        );
    }

    /** @return list<string> The PHP code for 1.0 */
    private static function samples(): array
    {
        $samples = [];
        foreach (self::blocks(self::guide()) as $block) {
            if ($block['label'] === '1.0' && $block['language'] === 'php') {
                $samples[] = $block['code'];
            }
        }

        return $samples;
    }

    /** @return array{list<string>, string} The imported classes, and the code after them */
    private static function splitImports(string $sample): array
    {
        preg_match_all('/^use ([\w\\\\]+);$/m', $sample, $imports);

        return [$imports[1], (string) preg_replace('/^use .+;$/m', '', $sample)];
    }

    /** Leaves out comment lines and all space. */
    private static function compact(string $code): string
    {
        return (string) preg_replace(['~^\s*//.*$~m', '/\s+/'], '', $code);
    }

    /**
     * Returns the cells of each row of the tables with this header.
     *
     * @return list<array{string, string, string}>
     */
    private static function rows(string $text, string ...$header): array
    {
        $rows = [];
        $isWanted = $isInside = false;
        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            if (!str_starts_with($line, '| ')) {
                $isInside = false;
                continue;
            }
            $cells = array_map(trim(...), explode('|', trim($line, '| ') . '||'));
            if (!$isInside) {
                $isInside = true;
                $isWanted = \array_slice($cells, 0, \count($header)) === $header
                    || ($header === ['Before'] && str_starts_with($cells[0], 'Before,'));
            } elseif ($isWanted && !str_starts_with($cells[0], '---')) {
                $rows[] = [$cells[0], $cells[1] ?? '', $cells[2] ?? ''];
            }
        }

        return $rows;
    }

    /** @return list<string> The code in the prose and the tables that is about the new version */
    private static function spans(): array
    {
        $text = (string) preg_replace('/^```.*?^```$/ms', '', self::guide());
        $spans = [];
        $isOld = false;
        foreach (explode("\n", $text) as $line) {
            if (!str_starts_with($line, '|')) {
                $isOld = false;
            } elseif (preg_match('/\A\| (?:Before|Your application uses)/', $line) === 1) {
                $isOld = true;
            }
            preg_match_all('/`([^`]+)`/', $isOld ? explode(' | ', $line)[1] ?? '' : $line, $found);
            foreach ($found[1] as $span) {
                if (preg_match('/OpenAPI|GuzzleHttp|A[Pp][Ii](::|\z)|\APermit\\\\/', $span) !== 1) {
                    $spans[] = $span;
                }
            }
        }
        self::assertGreaterThan(200, \count($spans));

        return $spans;
    }

    /** @return list<string> Every name that an application can use, some with their class */
    private static function names(): array
    {
        $names = [];
        foreach (PublicApi::classes() as $class) {
            $short = $class->getShortName();
            $names[] = $short;
            foreach ($class->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
                $names[] = $property->name;
            }
            foreach (array_keys($class->getConstants()) as $constant) {
                $names[] = "{$short}::{$constant}";
            }
            foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                array_push($names, $method->name, "{$short}::{$method->name}");
                foreach ($method->getParameters() as $parameter) {
                    $names[] = $parameter->name;
                    if ($method->isConstructor()) {
                        $names[] = "{$short}({$parameter->name}:";
                    }
                }
            }
        }

        return array_values(array_unique($names));
    }

    private static function isOfPhp(string $name): bool
    {
        return class_exists($name) || interface_exists($name) || \function_exists($name)
            || \in_array($name, ['empty', 'isset'], true);
    }

    /** @return list<Route> */
    private static function operations(): array
    {
        /** @var array{operations: list<Route>} $kit */
        $kit = json_decode(self::read('api-specs/ir.json'), true, 512, JSON_THROW_ON_ERROR);

        return $kit['operations'];
    }

    /** Returns whether a request starts with a route of the guide. */
    private static function covers(string $route, string $request): bool
    {
        if ($route === '/access/v1/*') {
            return str_starts_with($request, '/access/v1/')
                || $request === '/.well-known/authzen-configuration';
        }
        $pattern = (string) preg_replace('/\\\\\{\w+\\\\\}/', '[^/]+', preg_quote($route, '~'));

        return preg_match("~\A{$pattern}(?:/|\z)~", $request) === 1;
    }

    /** Returns the name that GitHub gives a heading. */
    private static function anchor(string $heading): string
    {
        $letters = (string) preg_replace('/[^\p{L}\p{N} _-]/u', '', mb_strtolower($heading));

        return str_replace(' ', '-', $letters);
    }
}
