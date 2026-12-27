<?php

declare(strict_types=1);

namespace Permit\Tests\Docs;

use Permit\Tests\Support\StubServer;

/**
 * Every PHP sample of the README, of the pages in docs/ and of the comments in src/, with what it
 * has to do.
 */
final class SampleCases
{
    private const string USERS = '/v2/facts/p/e/users';

    /** Says which exception ended the program, and that nothing went on after it. */
    private const string HANDLER = 'set_exception_handler(static function (\Throwable $e): void {'
        . ' echo $e::class; exit(0); });';

    /** A client whose PDP cannot be reached. */
    private const string UNREACHABLE = self::HANDLER . ' $permit = new \Permit\Permit('
        . 'pdpUrl: "http://127.0.0.1:1", options: new \Permit\ClientOptions('
        . 'retry: \Permit\RetryPolicy::none()));';

    /** @return array<string, list<SampleCase>> By page and heading, or by class and method */
    public static function all(): array
    {
        return [
            ...self::checks(),
            ...self::failures(),
            ...self::users(),
            ...self::settings(),
            ...self::frameworks(),
            ...self::contributing(),
            ...self::decisionsInComments(),
            ...self::callsInComments(),
        ];
    }

    /** @return array<string, list<SampleCase>> */
    private static function checks(): array
    {
        $alice = '{"user":{"key":"alice"},"action":"read","resource":'
            . '{"type":"document","tenant":"default","context":{"tenant":"default"}}}';
        $acme = '"tenant":"acme","context":{"tenant":"acme"}';
        $tenants = [['key' => 'acme', 'attributes' => []]];

        return [
            'README.md: Check your first permission' => [
                new SampleCase([self::decision(true, $alice)], "Allowed\n", before: ''),
                new SampleCase([self::decision(false, $alice)], "Denied\n", before: ''),
            ],
            'README.md: Permission checks' => [
                new SampleCase([self::decision(
                    true,
                    '{"user":{"key":"alice","attributes":{"department":"finance"}},"action":"read",'
                        . '"resource":{"type":"document","key":"report-7",' . $acme . '},'
                        . '"context":{"ip":"192.0.2.7"}}',
                )], "Alice may read the report\n"),
                new SampleCase([self::decision(false)]),
            ],
            'README.md: Many objects' => [new SampleCase([Exchange::of(
                'POST /allowed/bulk',
                ['allow' => [['allow' => true], ['allow' => false]]],
                '[{"user":{"key":"alice"},"action":"read",'
                    . '"resource":{"type":"document","key":"report-7",' . $acme . '}},'
                    . '{"user":{"key":"alice"},"action":"read",'
                    . '"resource":{"type":"document","key":"report-8",' . $acme . '}}]',
            )], "Budget\n")],
            'README.md: Many objects (2)' => [new SampleCase(
                [Exchange::of(
                    'POST /allowed/bulk',
                    ['allow' => [['allow' => true], ['allow' => false]]],
                )],
                '[true,false]',
                after: 'echo json_encode([$mayRead, $mayDelete]);',
            )],
            'README.md: Other questions' => [new SampleCase([
                Exchange::of(
                    'POST /user-permissions',
                    ['__tenant:acme' => ['permissions' => ['document:read']]],
                    '{"user":{"key":"alice"},"tenants":["acme"]}',
                ),
                Exchange::of('POST /user-tenants', $tenants),
                Exchange::of('POST /allowed/all-tenants', ['allowed_tenants' => [
                    ['allow' => true, 'tenant' => $tenants[0]],
                ]]),
            ], "__tenant:acme: document:read\nacme\nacme\n")],
            'README.md: Other questions (2)' => [new SampleCase([Exchange::of(
                'POST /authorized_users',
                ['resource' => 'document:report-7', 'tenant' => 'acme', 'users' => ['alice' => [[
                    'user' => 'alice',
                    'tenant' => 'acme',
                    'resource' => '__tenant:acme',
                    'role' => 'viewer',
                ]]]],
            )], "alice\n")],
            'README.md: Other questions (3)' => [
                new SampleCase(
                    [Exchange::of('POST /allowed_url', ['allow' => false])],
                    '403',
                    after: 'echo http_response_code();',
                ),
                new SampleCase(
                    [Exchange::of('POST /allowed_url', ['allow' => true])],
                    'false',
                    after: 'var_export(http_response_code());',
                ),
            ],
        ];
    }

    /** @return array<string, list<SampleCase>> */
    private static function failures(): array
    {
        $log = SampleCase::CLIENT . ' ini_set("error_log", __DIR__ . "/error.log");';
        $show = 'echo json_encode($allowed); $log = __DIR__ . "/error.log";'
            . 'echo is_file($log) ? substr(strstr(file_get_contents($log), "]"), 1) : "";';
        $update = 'PATCH ' . self::USERS . '/alice';
        $unreadable = StubServer::reply(422, '{"error_code":"INVALID_INPUT","message":"No.",'
            . '"detail":[{"loc":["body","email"],"msg":"not an email","type":"value_error"}]}');

        return [
            'README.md: When a call fails' => [
                new SampleCase([self::decision(true)], 'true', $log, $show),
                new SampleCase([self::decision(false)], 'false', $log, $show),
                new SampleCase(
                    [new Exchange('POST /allowed', StubServer::reply(401, '{"detail":"No."}'))],
                    'false Access denied, because the check failed: check: status 401: No.. '
                        . "Check that the PDP runs with the same API key as this client\n",
                    $log,
                    $show,
                ),
            ],
            'README.md: When a call fails (2)' => [
                new SampleCase([Exchange::of($update, [], '{"email":"alice@example.com"}')]),
                new SampleCase([
                    new Exchange($update, StubServer::reply(404, '{"error_code":"NOT_FOUND"}')),
                    Exchange::of(
                        'POST ' . self::USERS,
                        [],
                        '{"email":"alice@example.com","key":"alice"}',
                    ),
                ]),
                new SampleCase(
                    [new Exchange($update, $unreadable)],
                    "body.email: not an email\n",
                ),
            ],
            'README.md: Time limits and repeats' => [new SampleCase(
                [self::decision(true)],
                '{"apiTimeout":10.0,"pdpTimeout":2.0}true',
                before: '',
                after: 'echo json_encode(array_slice($permit->__debugInfo(), 2),'
                    . ' JSON_PRESERVE_ZERO_FRACTION), json_encode($allowed);',
            )],
            'docs/http-client.md: What is sent again' => [new SampleCase(
                [
                    new Exchange('POST /allowed', StubServer::reply(503)),
                    new Exchange('POST /allowed', StubServer::reply(500)),
                    self::decision(true),
                ],
                'check: status 503, true',
                before: '',
                after: 'try { $once->check("alice", "read", "document"); }'
                    . ' catch (\Permit\Exception\ServerException $e) { echo $e->getMessage(); }'
                    . ' echo ", ", json_encode($patient->check("alice", "read", "document"));',
            )],
        ];
    }

    /** @return array<string, list<SampleCase>> */
    private static function users(): array
    {
        $alice = self::USERS . '/alice';
        $role = '{"role":"viewer","tenant":"acme"}';
        $people = [['key' => 'alice', 'email' => 'alice@example.com'], ['key' => 'bob']];
        $page = 'GET ' . self::USERS . '?page=1';

        return [
            'README.md: Users and roles' => [new SampleCase([
                Exchange::of('POST /v2/facts/p/e/tenants', [], '{"key":"acme","name":"Acme Inc."}'),
                Exchange::of(
                    "PUT {$alice}",
                    [],
                    '{"email":"alice@example.com","first_name":"Alice","key":"alice"}',
                ),
                Exchange::of("POST {$alice}/roles", [], $role),
                Exchange::of(
                    'GET /v2/facts/p/e/role_assignments?user=alice&page=1&per_page=1000',
                    [['role' => 'viewer', 'tenant' => 'acme']],
                ),
                Exchange::of('GET /v2/facts/p/e/role_assignments?user=alice&page=2&per_page=1000'),
                Exchange::of("DELETE {$alice}/roles", [], $role),
            ], "viewer in acme\n")],
            'README.md: Resources and roles in code' => [new SampleCase([
                Exchange::of(
                    'POST /v2/schema/p/e/resources',
                    [],
                    '{"actions":{"read":{},"pay":{}},"key":"invoice","name":"Invoice"}',
                ),
                Exchange::of(
                    'POST /v2/schema/p/e/roles',
                    [],
                    '{"key":"accountant","name":"Accountant","permissions":["invoice:read"]}',
                ),
                Exchange::of(
                    'POST /v2/schema/p/e/roles/accountant/permissions',
                    [],
                    '{"permissions":["invoice:pay"]}',
                ),
            ])],
            'README.md: Lists' => [new SampleCase([
                Exchange::of('GET ' . self::USERS . '?role=viewer&page=1&per_page=50', $people),
                Exchange::of("{$page}&per_page=100", $people),
                Exchange::of('GET ' . self::USERS . '?page=2&per_page=100'),
            ], "2 of 2\nalice\nbob\nalice: alice@example.com\nbob: no email\n")],
            'README.md: Null, and a value that is not set' => [new SampleCase([
                Exchange::of("PATCH {$alice}", [], '{"first_name":"Ann","last_name":null}'),
            ])],
            'README.md: Null, and a value that is not set (2)' => [
                new SampleCase([Exchange::of($page)]),
                new SampleCase(
                    [Exchange::of($page)],
                    before: SampleCase::CLIENT . ' $_GET["role"] = "";',
                ),
                new SampleCase(
                    [Exchange::of('GET ' . self::USERS . '?role=viewer&page=1')],
                    before: SampleCase::CLIENT . ' $_GET["role"] = "viewer";',
                ),
            ],
            'README.md: Attributes' => [new SampleCase(
                [
                    Exchange::of(
                        "PUT {$alice}",
                        [],
                        '{"attributes":{"level":3,"teams":["finance","audit"],'
                            . '"address":{"country":"NL"}},"key":"alice"}',
                    ),
                    Exchange::of("GET {$alice}", ['attributes' => ['level' => 3]]),
                ],
                '3',
                after: 'echo json_encode($level);',
            )],
            'README.md: See a change in the next check' => [new SampleCase(
                [
                    Exchange::of('POST /facts/users/alice/roles', [], $role),
                    self::decision(true),
                ],
                'true',
                before: '',
                after: 'echo json_encode($allowed);',
            )],
            'README.md: Another project or environment' => [new SampleCase([Exchange::of(
                'GET /v2/facts/my-project/staging/users/alice',
                ['key' => 'alice'],
            )], "alice\n")],
        ];
    }

    /** @return array<string, list<SampleCase>> */
    private static function settings(): array
    {
        $logger = '$logger = new class { public function log(string $level, string $message,'
            . ' array $context): void { echo preg_replace("/\d+ ms/", "12 ms",'
            . ' "{$level} {$message} "), implode(" ", array_keys($context)), "\n"; } };';
        $context = "method route status duration_ms attempt\n";

        return [
            'README.md: Log' => [new SampleCase(
                [
                    Exchange::of('GET /v2/api-key/scope', [
                        'project_id' => 'p',
                        'environment_id' => 'e',
                    ]),
                    Exchange::of('GET ' . self::USERS . '/alice'),
                ],
                "debug GET /v2/api-key/scope 200 in 12 ms (attempt 1) {$context}"
                    . 'debug GET /v2/facts/{proj_id}/{env_id}/users/{user_id} 200 in 12 ms'
                    . " (attempt 1) {$context}",
                before: $logger,
                after: '$permit->users()->get("alice");',
            )],
            'README.md: Personal data and secrets' => [new SampleCase(
                [Exchange::of('GET ' . self::USERS . '/alice', [
                    'key' => 'alice',
                    'email' => 'alice@example.com',
                ])],
                'Read UserRead{"createdAt":"2026-01-02T03:04:05.000000+00:00",'
                    . '"environmentId":"11111111111141118111111111111111",'
                    . '"id":"11111111111141118111111111111111","key":"alice",'
                    . '"organizationId":"11111111111141118111111111111111",'
                    . '"projectId":"11111111111141118111111111111111",'
                    . '"updatedAt":"2026-01-02T03:04:05.000000+00:00","associatedTenants":[],'
                    . '"attributes":"[REDACTED]","email":"[REDACTED]","firstName":null,'
                    . "\"lastName\":null,\"roles\":[]}\n",
            )],
            'docs/http-client.md: Certificates' => [new SampleCase(
                [self::decision(true)],
                'true',
                before: '',
                after: 'echo json_encode($permit->check("alice", "read", "document"));',
                https: true,
            )],
        ];
    }

    /** @return array<string, list<SampleCase>> */
    private static function frameworks(): array
    {
        $laravel = <<<'PHP'
            class Provider {
                public array $services = [];
                public function __construct() { $this->app = $this; }
                public object $app;
                public function singleton(string $name, \Closure $make): void
                {
                    $this->services[$name] = $make;
                }
            }
            class_alias(Provider::class, 'Illuminate\Support\ServiceProvider');
            function config(string $name): ?string
            {
                return ['services.permit.key' => getenv('PERMIT_API_KEY'),
                    'services.permit.pdp_url' => getenv('PERMIT_PDP_URL')][$name];
            }
            PHP;

        return [
            'README.md: Laravel, Symfony and workers' => [new SampleCase(
                output: '{"permit":{"key":"of PERMIT_API_KEY","pdp_url":"of PERMIT_PDP_URL"}}',
                before: 'function env(string $name): string { return "of {$name}"; }',
                after: 'echo json_encode($returned);',
            )],
            'README.md: Laravel, Symfony and workers (2)' => [new SampleCase(
                [self::decision(true)],
                'true',
                before: $laravel,
                after: '$provider = new \App\Providers\AppServiceProvider(); $provider->register();'
                    . '$permit = $provider->services[\Permit\Permit::class]();'
                    . 'echo json_encode($permit->check("alice", "read", "document"));',
            )],
            'README.md: Tests of your application' => [new SampleCase(
                [self::decision(
                    true,
                    '{"user":{"key":"alice"},"action":"read","resource":{"type":"document",'
                        . '"key":"report-7","tenant":"acme","context":{"tenant":"acme"}}}',
                )],
                'true',
                after: '$reports = new PermitReportAccess($permit);'
                    . 'echo json_encode($reports->mayRead("alice", "report-7", "acme"));',
            )],
        ];
    }

    /** @return array<string, list<SampleCase>> */
    private static function contributing(): array
    {
        // The page leaves out the imports, which are those of the real class.
        $source = (string) file_get_contents(__DIR__ . '/../../src/Service/UsersService.php');
        preg_match_all('/^use .+;$/m', $source, $imports);
        $alice = self::USERS . '/a%20b';

        return [
            'docs/adding-operations.md: The service' => [new SampleCase(
                [
                    Exchange::of('GET ' . self::USERS . '?page=1', [['key' => 'a b']]),
                    Exchange::of('GET ' . self::USERS . '?page=1&per_page=100'),
                    Exchange::of("GET {$alice}", ['key' => 'a b']),
                    Exchange::of('POST ' . self::USERS, ['key' => 'a b'], '{"key":"a b"}'),
                    Exchange::of("DELETE {$alice}"),
                ],
                'a b, 0, a b, a b',
                before: '',
                after: 'use Permit\Internal\{Config, Shared};'
                    . '$options = new \Permit\ClientOptions(scope: new \Permit\Scope("p", "e"));'
                    . '$config = Config::of(null, null, null, $options, getenv(...));'
                    . '$users = new \App\UsersService(Shared::of($config)->facts());'
                    . 'echo $users->list()->items[0]->key, ", ", count([...$users->all()]), ", ",'
                    . '$users->get("a b")->key, ", ",'
                    . '$users->create(new \Permit\Model\UserCreate("a b"))->key;'
                    . '$users->delete("a b");',
                imports: 'namespace App; ' . implode(' ', $imports[0]),
            )],
        ];
    }

    /** @return array<string, list<SampleCase>> */
    private static function decisionsInComments(): array
    {
        $report = '"resource":{"type":"document","key":"report-7",'
            . '"tenant":"acme","context":{"tenant":"acme"}}';
        $may = "Alice may read the report\n";
        $failed = 'Permit\Exception\ConnectionException';
        $bulk = static fn(bool ...$allow): Exchange => Exchange::of('POST /allowed/bulk', [
            'allow' => array_map(static fn(bool $one): array => ['allow' => $one], $allow),
        ]);
        $evaluation = static fn(bool $allow): Exchange => Exchange::of(
            'POST /access/v1/evaluation',
            ['decision' => $allow],
            '{"subject":{"type":"user","id":"alice"},"action":{"name":"read"},'
                . '"resource":{"type":"document","id":"report-7",'
                . '"properties":{"tenant":"acme"}}}',
        );
        $both = 'echo json_encode([$mayRead, $mayDelete]);';
        $keys = 'echo json_encode(array_column($visible, "id"));';
        $log = ' ini_set("error_log", __DIR__ . "/error.log");';
        $logged = 'echo json_encode([$allowed, is_file(__DIR__ . "/error.log")]);';

        return [
            'src: Permit' => [
                new SampleCase([self::decision(true)], "Allowed\n", before: ''),
                new SampleCase([self::decision(false)], "Denied\n", before: ''),
                new SampleCase(
                    output: $failed,
                    before: self::HANDLER . ' putenv("PERMIT_PDP_URL=http://127.0.0.1:1");',
                ),
            ],
            'src: Permit::check()' => [
                new SampleCase(
                    [self::decision(true, '{"user":{"key":"alice"},"action":"read",' . $report . '}')],
                    $may,
                ),
                new SampleCase([self::decision(false)]),
                new SampleCase(output: $failed, before: self::UNREACHABLE),
            ],
            'src: Permit::bulkCheck()' => [
                new SampleCase([$bulk(true, false)], '[true,false]', after: $both),
                new SampleCase([$bulk(false, false)], '[false,false]', after: $both),
                new SampleCase(output: $failed, before: self::UNREACHABLE, after: $both),
            ],
            'src: Permit::filterObjects()' => [
                new SampleCase([$bulk(true, false)], '["report-7"]', after: $keys),
                new SampleCase([$bulk(false, false)], '[]', after: $keys),
                new SampleCase(output: $failed, before: self::UNREACHABLE, after: $keys),
            ],
            'src: Service\AuthZenService::evaluation()' => [
                new SampleCase([$evaluation(true)], $may),
                new SampleCase([$evaluation(false)]),
                new SampleCase(output: $failed, before: self::UNREACHABLE),
            ],
            'src: Exception\PermitException' => [
                new SampleCase([self::decision(true)], '[true,false]', after: $logged),
                new SampleCase([self::decision(false)], '[false,false]', after: $logged),
                new SampleCase(
                    output: '[false,true]',
                    before: self::UNREACHABLE . $log,
                    after: $logged,
                ),
            ],
        ];
    }

    /** @return array<string, list<SampleCase>> */
    private static function callsInComments(): array
    {
        $people = [['key' => 'alice'], ['key' => 'bob']];
        $sync = 'PUT ' . self::USERS . '/alice';
        $alice = '{"email":"alice@example.com","key":"alice"}';

        return [
            'src: Service\UsersService::list()' => [new SampleCase(
                [Exchange::of('GET ' . self::USERS . '?role=viewer&page=1&per_page=50', $people)],
                "2 of 2\nalice\nbob\n",
            )],
            'src: Service\UsersService::all()' => [new SampleCase([
                Exchange::of('GET ' . self::USERS . '?page=1&per_page=100', $people),
                Exchange::of('GET ' . self::USERS . '?page=2&per_page=100'),
            ], "alice\nbob\n")],
            'src: Service\UsersService::sync()' => [
                new SampleCase([Exchange::of($sync, [], $alice, 201)], "Created\n"),
                new SampleCase([Exchange::of($sync, [], $alice, 200)], "Updated\n"),
            ],
            'src: Service\UsersService::assignRole()' => [new SampleCase([Exchange::of(
                'POST ' . self::USERS . '/alice/roles',
                [],
                '{"role":"viewer","tenant":"acme"}',
            )])],
        ];
    }

    private static function decision(bool $allow, ?string $body = null): Exchange
    {
        return Exchange::of('POST /allowed', ['allow' => $allow], $body);
    }
}
