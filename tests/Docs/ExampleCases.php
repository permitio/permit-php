<?php

declare(strict_types=1);

namespace Permit\Tests\Docs;

use Permit\Tests\Support\StubServer;

/** The requests that each program in examples/ has to send, and the replies to them. */
final class ExampleCases
{
    private const string FACTS = '/v2/facts/p/e';
    private const string SCHEMA = '/v2/schema/p/e';
    private const string ID = '22222222222242228222222222222222';

    /** @return array<string, list<Exchange>> By the name of the file */
    public static function all(): array
    {
        return [
            ...self::questions(),
            ...self::people(),
            ...self::objects(),
            ...self::resources(),
            ...self::roles(),
            ...self::rules(),
            ...self::account(),
            ...self::pdps(),
            ...self::elements(),
        ];
    }

    /** @return array<string, list<Exchange>> */
    private static function questions(): array
    {
        $acme = '"tenant":"engineering","context":{"tenant":"engineering"}}}';
        $check = '{"user":{"key":"alice"},"action":"%s","resource":'
            . '{"type":"document","key":"%s",' . $acme;
        $reads = sprintf($check, 'read', 'report-7') . ',' . sprintf($check, 'read', 'report-8');

        return [
            'check' => [
                Exchange::of(
                    'POST /allowed',
                    ['allow' => true],
                    sprintf($check, 'read', 'report-7'),
                ),
                Exchange::of(
                    'POST /allowed',
                    ['allow' => false],
                    sprintf($check, 'write', 'report-7'),
                ),
                Exchange::of(
                    'POST /allowed/bulk',
                    ['allow' => [['allow' => true], ['allow' => true]]],
                    "[{$reads}]",
                ),
            ],
            'auth-zen' => [Exchange::of(
                'POST /access/v1/evaluations',
                ['evaluations' => [['decision' => true], ['decision' => false]]],
            )],
        ];
    }

    /** @return array<string, list<Exchange>> */
    private static function people(): array
    {
        $carol = ['key' => 'carol', 'email' => 'carol@example.com'];
        $viewer = ['role' => 'viewer', 'user' => 'carol', 'tenant' => 'engineering'];
        $invites = self::FACTS . '/user_invites';
        $assignments = self::FACTS . '/role_assignments';
        $reviewer = '{"resource_instance":"document:report-7","role":"reviewer",'
            . '"tenant":"engineering","user":"bob"}';

        return [
            'users' => [
                self::scope(),
                Exchange::of(
                    'PUT ' . self::FACTS . '/users/carol',
                    $carol,
                    '{"email":"carol@example.com","key":"carol"}',
                    status: 201,
                ),
                Exchange::of(
                    'POST ' . self::FACTS . '/users/carol/roles',
                    $viewer,
                    '{"role":"viewer","tenant":"engineering"}',
                ),
                Exchange::of("GET {$assignments}?user=carol&page=1&per_page=1000", [$viewer]),
                Exchange::of("GET {$assignments}?user=carol&page=2&per_page=1000"),
                Exchange::of('DELETE ' . self::FACTS . '/users/carol'),
            ],
            'tenants' => [
                self::scope(),
                Exchange::of(
                    'POST ' . self::FACTS . '/tenants',
                    ['key' => 'acme', 'name' => 'Acme Inc'],
                    '{"attributes":{"tier":"gold"},"key":"acme","name":"Acme Inc"}',
                ),
                Exchange::of(
                    'POST ' . self::FACTS . '/tenants/acme/users',
                    $carol,
                    '{"email":"carol@example.com","key":"carol"}',
                ),
                Exchange::of(
                    'GET ' . self::FACTS . '/tenants/acme/users?page=1&per_page=100',
                    [$carol],
                ),
                Exchange::of('GET ' . self::FACTS . '/tenants/acme/users?page=2&per_page=100'),
                Exchange::of('DELETE ' . self::FACTS . '/tenants/acme/users/carol'),
                Exchange::of('DELETE ' . self::FACTS . '/tenants/acme'),
            ],
            'role-assignments' => [
                self::scope(),
                Exchange::of(
                    "POST {$assignments}/bulk?missing_user_policy=fail",
                    ['assignments_created' => 2],
                    '[{"role":"viewer","tenant":"engineering","user":"bob"},' . $reviewer . ']',
                ),
                Exchange::of(
                    "DELETE {$assignments}",
                    [],
                    '{"role":"viewer","tenant":"engineering","user":"bob"}',
                ),
                Exchange::of("GET {$assignments}?user=bob&page=1&per_page=1000", [[
                    'role' => 'reviewer',
                    'resource_instance' => 'document:report-7',
                ]]),
                Exchange::of("GET {$assignments}?user=bob&page=2&per_page=1000"),
                Exchange::of("DELETE {$assignments}", [], $reviewer),
            ],
            'groups' => [
                self::scope(),
                Exchange::of(
                    'POST ' . self::SCHEMA . '/groups',
                    [],
                    '{"group_instance_key":"support","group_tenant":"engineering"}',
                ),
                Exchange::of(
                    'POST ' . self::SCHEMA . '/groups/support/roles',
                    [],
                    '{"resource":"document","resource_instance":"report-7","role":"reviewer",'
                        . '"tenant":"engineering"}',
                ),
                Exchange::of(
                    'PUT ' . self::SCHEMA . '/groups/support/users/bob',
                    [],
                    '{"tenant":"engineering"}',
                ),
                Exchange::of(
                    'GET ' . self::SCHEMA . '/groups/direct?tenant=engineering&search=support'
                        . '&page=1&per_page=100',
                    [['group_instance_key' => 'support', 'group_tenant' => 'engineering']],
                ),
                Exchange::of(
                    'GET ' . self::SCHEMA . '/groups/direct?tenant=engineering&search=support'
                        . '&page=2&per_page=100',
                ),
                Exchange::of('DELETE ' . self::SCHEMA . '/groups/support'),
            ],
            'user-invites' => [
                self::scope(),
                Exchange::of('GET ' . self::SCHEMA . '/roles/viewer', ['id' => 'role-id']),
                Exchange::of('GET ' . self::FACTS . '/tenants/engineering', ['id' => 'tenant-id']),
                Exchange::of(
                    "POST {$invites}",
                    ['id' => self::ID, 'email' => 'carol@example.com'],
                    '{"email":"carol@example.com","first_name":null,"key":"carol",'
                        . '"last_name":null,"resource_instance_id":null,"role_id":"role-id",'
                        . '"status":"pending","tenant_id":"tenant-id"}',
                ),
                Exchange::of(
                    "POST {$invites}/" . self::ID . '/approve',
                    $carol,
                    '{"attributes":null,"email":"carol@example.com","key":"carol"}',
                ),
                Exchange::of('DELETE ' . self::FACTS . '/users/carol'),
                Exchange::of("DELETE {$invites}/" . self::ID),
            ],
            'user-attributes' => [
                self::scope(),
                Exchange::of(
                    'POST ' . self::SCHEMA . '/users/attributes',
                    ['key' => 'department', 'type' => 'string'],
                    '{"description":"Where the user works","key":"department","type":"string"}',
                ),
                Exchange::of(
                    'POST ' . self::FACTS . '/users',
                    ['attributes' => ['department' => 'engineering']],
                    '{"attributes":{"department":"engineering"},"key":"alice"}',
                ),
                Exchange::of('DELETE ' . self::FACTS . '/users/alice'),
                Exchange::of('DELETE ' . self::SCHEMA . '/users/attributes/department'),
            ],
        ];
    }

    /** @return array<string, list<Exchange>> */
    private static function objects(): array
    {
        $instances = self::FACTS . '/resource_instances';
        $report = static fn(bool $confidential): array => [
            'key' => 'report-9',
            'attributes' => ['confidential' => $confidential],
        ];
        $tuples = self::FACTS . '/relationship_tuples';

        return [
            'resource-instances' => [
                self::scope(),
                Exchange::of(
                    "POST {$instances}",
                    $report(true),
                    '{"attributes":{"confidential":true},"key":"report-9","resource":"document",'
                        . '"tenant":"engineering"}',
                ),
                Exchange::of(
                    "PATCH {$instances}/document%3Areport-9",
                    $report(false),
                    '{"attributes":{"confidential":false}}',
                ),
                Exchange::of("DELETE {$instances}/document%3Areport-9"),
                new Exchange(
                    "GET {$instances}/document%3Areport-9",
                    StubServer::reply(404, '{"error_code":"NOT_FOUND"}'),
                ),
            ],
            'relationship-tuples' => [
                self::scope(),
                Exchange::of(
                    "POST {$tuples}",
                    [],
                    '{"object":"document:draft-1","relation":"parent","subject":"folder:drafts",'
                        . '"tenant":"engineering"}',
                ),
                Exchange::of(
                    "GET {$tuples}?subject=folder%3Adrafts&page=1&per_page=100",
                    [['object' => 'document:draft-1', 'subject' => 'folder:drafts']],
                ),
                Exchange::of("GET {$tuples}?subject=folder%3Adrafts&page=2&per_page=100"),
                Exchange::of(
                    'DELETE ' . self::FACTS . '/bulk/resource_instances',
                    [],
                    '{"idents":["folder:drafts","document:draft-1"]}',
                ),
            ],
        ];
    }

    /** @return array<string, list<Exchange>> */
    private static function resources(): array
    {
        $resources = self::SCHEMA . '/resources';
        $document = "{$resources}/document";
        $share = ['key' => 'share', 'name' => 'Share', 'permission_name' => 'document:share'];
        $parent = ['key' => 'parent', 'subject_resource' => 'document'];

        return [
            'resources' => [
                self::scope(),
                Exchange::of(
                    "POST {$resources}",
                    ['key' => 'invoice', 'actions' => ['read' => [], 'pay' => []]],
                    '{"actions":{"read":{},"pay":{"name":"Pay the invoice"}},"key":"invoice",'
                        . '"name":"Invoice"}',
                ),
                Exchange::of(
                    "PATCH {$resources}/invoice",
                    ['description' => 'What customers owe'],
                    '{"description":"What customers owe"}',
                ),
                Exchange::of("DELETE {$resources}/invoice"),
            ],
            'resource-actions' => [
                self::scope(),
                Exchange::of(
                    "POST {$document}/actions",
                    $share,
                    '{"attributes":{"risk":"high"},"key":"share","name":"Share"}',
                ),
                Exchange::of(
                    "GET {$document}/actions?attr_risk=high&page=1&per_page=100",
                    [$share],
                ),
                Exchange::of("GET {$document}/actions?attr_risk=high&page=2&per_page=100"),
                Exchange::of("DELETE {$document}/actions/share"),
            ],
            'resource-action-groups' => [
                self::scope(),
                Exchange::of(
                    "POST {$document}/action_groups",
                    ['key' => 'manage', 'actions' => ['read', 'write']],
                    '{"actions":["read","write"],"key":"manage","name":"Manage"}',
                ),
                Exchange::of(
                    "PATCH {$document}/action_groups/manage",
                    ['actions' => ['write']],
                    '{"actions":["write"]}',
                ),
                Exchange::of("DELETE {$document}/action_groups/manage"),
            ],
            'resource-attributes' => [
                self::scope(),
                Exchange::of(
                    "POST {$document}/attributes",
                    ['key' => 'pages', 'type' => 'number'],
                    '{"key":"pages","type":"number"}',
                ),
                Exchange::of(
                    "PATCH {$document}/attributes/pages",
                    ['key' => 'pages', 'description' => 'How long the document is'],
                    '{"description":"How long the document is"}',
                ),
                Exchange::of("DELETE {$document}/attributes/pages"),
            ],
            'resource-relations' => [
                self::scope(),
                Exchange::of(
                    "POST {$resources}/comment/relations",
                    $parent,
                    '{"key":"parent","name":"Parent","subject_resource":"document"}',
                ),
                Exchange::of(
                    "GET {$resources}/comment/relations?page=1&per_page=100",
                    [$parent],
                ),
                Exchange::of("GET {$resources}/comment/relations?page=2&per_page=100"),
                Exchange::of("DELETE {$resources}/comment/relations/parent"),
            ],
        ];
    }

    /** @return array<string, list<Exchange>> */
    private static function roles(): array
    {
        $roles = self::SCHEMA . '/roles';
        $editor = self::SCHEMA . '/resources/document/roles';

        return [
            'roles' => [
                self::scope(),
                Exchange::of(
                    "POST {$roles}",
                    ['key' => 'auditor', 'permissions' => ['document:read']],
                    '{"key":"auditor","name":"Auditor","permissions":["document:read"]}',
                ),
                Exchange::of(
                    "POST {$roles}/auditor/permissions",
                    ['permissions' => ['folder:read', 'document:read']],
                    '{"permissions":["folder:read"]}',
                ),
                Exchange::of("DELETE {$roles}/auditor"),
            ],
            'resource-roles' => [
                self::scope(),
                Exchange::of(
                    "POST {$editor}",
                    ['key' => 'editor'],
                    '{"key":"editor","name":"Editor","permissions":["read","write"]}',
                ),
                Exchange::of(
                    "POST {$editor}/editor/implicit_grants",
                    ['role' => 'owner', 'on_resource' => 'folder'],
                    '{"linked_by_relation":"parent","on_resource":"folder","role":"owner"}',
                ),
                Exchange::of("DELETE {$editor}/editor"),
            ],
        ];
    }

    /** @return array<string, list<Exchange>> */
    private static function rules(): array
    {
        $sets = self::SCHEMA . '/condition_sets';
        $rules = self::FACTS . '/set_rules';
        $rule = '{"permission":"document:read","resource_set":"public_documents",'
            . '"user_set":"employees"}';
        $guard = [
            'role_key' => 'viewer',
            'action_key' => 'read',
            'resource_key' => 'document',
        ];

        return [
            'condition-sets' => [
                self::scope(),
                Exchange::of("POST {$sets}", ['key' => 'staff', 'type' => 'userset']),
                Exchange::of("POST {$sets}", ['key' => 'open_documents', 'type' => 'resourceset']),
                Exchange::of("DELETE {$sets}/staff"),
                Exchange::of("DELETE {$sets}/open_documents"),
            ],
            'condition-set-rules' => [
                self::scope(),
                Exchange::of("POST {$rules}", [], $rule),
                Exchange::of(
                    "GET {$rules}?user_set=employees&page=1&per_page=100",
                    [['permission' => 'document:read', 'resource_set' => 'public_documents']],
                ),
                Exchange::of("GET {$rules}?user_set=employees&page=2&per_page=100"),
                Exchange::of("DELETE {$rules}", [], $rule),
            ],
            'policy-guards' => [
                Exchange::of('POST /v2/policy_guards/scopes'),
                Exchange::of(
                    'POST /v2/policy_guards/scopes/company/rules?wait=10',
                    ['status' => 'success'],
                ),
                Exchange::of(
                    'GET /v2/policy_guards/scopes/company/rules?page=1&per_page=100',
                    [$guard],
                ),
                Exchange::of('GET /v2/policy_guards/scopes/company/rules?page=2&per_page=100'),
                Exchange::of('DELETE /v2/policy_guards/scopes/company'),
            ],
        ];
    }

    /** @return array<string, list<Exchange>> */
    private static function account(): array
    {
        $staging = '/v2/projects/shop/envs';
        $copy = "{$staging}/staging/copy/async";

        return [
            'projects' => [
                Exchange::of(
                    'POST /v2/projects',
                    ['key' => 'example-billing'],
                    '{"initial_environments":[],"key":"example-billing","name":"Billing"}',
                ),
                Exchange::of(
                    'PATCH /v2/projects/example-billing',
                    ['key' => 'example-billing', 'name' => 'Billing and invoices'],
                    '{"name":"Billing and invoices"}',
                ),
                Exchange::of('DELETE /v2/projects/example-billing'),
            ],
            'environments' => [
                Exchange::of("POST {$copy}", ['task_id' => self::ID, 'status' => 'processing']),
                Exchange::of(
                    "GET {$copy}/" . self::ID . '/result?wait=20',
                    ['task_id' => self::ID, 'status' => 'success'],
                ),
                Exchange::of(
                    "GET {$staging}/example-copy",
                    ['key' => 'example-copy', 'name' => 'A copy of staging'],
                ),
                Exchange::of("DELETE {$staging}/example-copy"),
            ],
            'api-keys' => [
                Exchange::of('GET /v2/api-key/shop/staging', ['secret' => 'a-made-up-secret']),
                self::scope(),
                Exchange::of('GET ' . self::FACTS . '/users/alice', ['key' => 'alice']),
            ],
        ];
    }

    /** @return array<string, list<Exchange>> */
    private static function pdps(): array
    {
        $configs = '/v2/pdps/p/e/configs';
        $proxies = self::FACTS . '/proxy_configs';

        return [
            'audit-logs' => [
                self::scope(),
                Exchange::of(
                    'GET /v2/pdps/p/e/audit_logs?users=bob&decision=false&timestamp_from={time}'
                        . '&timestamp_to=253402300799&page=1',
                    [
                        ['user_key' => 'bobby', 'action' => 'read', 'resource_type' => 'folder'],
                        ['user_key' => 'bob', 'action' => 'write', 'resource_type' => 'document'],
                    ],
                ),
            ],
            'pdps' => [
                self::scope(),
                Exchange::of(
                    "GET {$configs}?page=1&per_page=100",
                    [['name' => 'Default PDP config']],
                ),
                Exchange::of("GET {$configs}?page=2&per_page=100"),
                Exchange::of("POST {$configs}/refresh", ['pdp_ids' => [self::ID]]),
            ],
            'proxy-configs' => [
                self::scope(),
                Exchange::of("POST {$proxies}", [
                    'name' => 'Reports',
                    'auth_mechanism' => 'Bearer',
                    'mapping_rules' => [[
                        'url' => 'https://reports.example.com/documents',
                        'action' => 'read',
                        'resource' => 'document',
                    ]],
                ]),
                Exchange::of("DELETE {$proxies}/reports"),
            ],
        ];
    }

    /** @return array<string, list<Exchange>> */
    private static function elements(): array
    {
        $asked = ['id' => self::ID, 'status' => 'pending'];
        $wish = '{"access_request_details":{"role":"editor","tenant":"engineering"},'
            . '"reason":"I write the next report"}';
        $elements = '/v2/elements/p/e';
        $config = "{$elements}/config";
        $access = self::FACTS . '/access_requests/document-access/user';

        return [
            'elements' => [
                Exchange::of(
                    'POST /v2/auth/elements_login_as',
                    [
                        'redirect_url' => 'https://app.example.com/login?token=made-up',
                        'element_bearer_token' => 'a-made-up-token',
                    ],
                    '{"tenant_id":"engineering","user_id":"alice"}',
                ),
                self::scope(),
                Exchange::of("POST {$config}/document-access/access_requests", $asked, $wish),
                Exchange::of(
                    "PUT {$config}/document-access/access_requests/" . self::ID . '/cancel',
                    ['status' => 'canceled'],
                ),
            ],
            'elements-configs' => [
                self::scope(),
                Exchange::of("POST {$config}"),
                Exchange::of("GET {$config}/members", [
                    'name' => 'Members',
                    'elements_type' => 'user_management',
                    'roles_to_levels' => ['LEVEL_1' => [['key' => 'admin']]],
                ]),
                Exchange::of("DELETE {$elements}/members"),
            ],
            'access-requests' => [
                self::scope(),
                Exchange::of("POST {$access}/alice/tenant/engineering", $asked, $wish),
                Exchange::of(
                    "PUT {$access}/dana/tenant/engineering/" . self::ID . '/approve',
                    ['status' => 'approved'],
                ),
                Exchange::of(
                    'DELETE ' . self::FACTS . '/users/alice/roles',
                    [],
                    '{"role":"editor","tenant":"engineering"}',
                ),
            ],
        ];
    }

    /** The question for the project and the environment of the API key. */
    private static function scope(): Exchange
    {
        return Exchange::of('GET /v2/api-key/scope', [
            'project_id' => 'p',
            'environment_id' => 'e',
        ]);
    }
}
