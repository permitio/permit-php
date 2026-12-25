<?php

declare(strict_types=1);

namespace Permit\Internal;

use Permit\CheckRequest;
use Permit\CheckResource;
use Permit\CheckUser;
use Permit\Decision\AuthorizedUsers;
use Permit\Decision\LocalRoleAssignment;
use Permit\Decision\ObjectPermissions;
use Permit\Decision\TenantDetails;
use Permit\Filter\LocalRoleAssignmentFilter;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Route;
use Permit\Internal\Json\InvalidReply;
use Permit\Internal\Json\Read;
use Permit\Internal\Json\Write;
use Permit\NotSet;
use Permit\Page;
use Permit\Paged;

/**
 * Asks the PDP. Only the JSON values true and false in the documented field are a decision.
 * Anything else throws, so that an error never looks like an answer.
 *
 * @internal
 */
final readonly class Decisions
{
    /** The characters that a header can hold. */
    private const string HEADER_TEXT = '/\A[!-~]+\z/';

    public function __construct(
        private Caller $pdp,
        private Context $context,
        private ?string $defaultTenant,
    ) {}

    public function check(CheckRequest $check): bool
    {
        $tenant = $this->tenantOf($check->resource);
        $call = Call::of(Route::decision('check', '/allowed'))
            ->withBody('check', $this->inTenant($check, $tenant));

        return $this->pdp->call(self::namingTenant($call, $tenant), self::readAllow(...));
    }

    /**
     * @param array<array-key, mixed> $checks
     * @return list<bool> One for each check, in the same order
     */
    public function bulkCheck(array $checks): array
    {
        $bodies = [];
        foreach (Arguments::models('checks', CheckRequest::class, $checks) as $check) {
            $bodies[] = $this->inTenant($check, $this->tenantOf($check->resource));
        }
        if ($bodies === []) {
            $this->pdp->requireOpen();

            return [];
        }
        $call = Call::of(Route::decision('bulk_check', '/allowed/bulk'))
            ->withBody('checks', $bodies);

        return $this->pdp->call($call, self::readBulk(\count($bodies)));
    }

    /**
     * @template T
     * @param array<array-key, T> $objects
     * @param callable(T): (CheckResource|string) $resourceOf
     * @param array<string, mixed> $context
     * @return list<T>
     */
    public function filterObjects(
        CheckUser|string $user,
        string $action,
        #[\SensitiveParameter]
        array $objects,
        callable $resourceOf,
        #[\SensitiveParameter]
        array $context,
    ): array {
        $user = self::user($user);
        Arguments::text('action', $action);
        Write::map('context', $context);
        $objects = array_values($objects);
        $checks = [];
        foreach ($objects as $object) {
            $checks[] = new CheckRequest($user, $action, $resourceOf($object), $context);
        }
        $allowed = [];
        foreach ($this->bulkCheck($checks) as $index => $isAllowed) {
            if ($isAllowed) {
                $allowed[] = $objects[$index];
            }
        }

        return $allowed;
    }

    /** @return list<TenantDetails> */
    public function checkInAllTenants(CheckRequest $check): array
    {
        $resource = $check->resource;
        $tenant = $resource->tenant ?? $this->defaultTenant;
        if ($tenant !== null) {
            // The PDP puts each tenant only in this field, so a copy in the context would be wrong.
            $resource = self::with($resource, $tenant, $resource->context);
        }
        $route = Route::decision('check_in_all_tenants', '/allowed/all-tenants');
        $call = Call::of($route->onlyInContainer())
            ->withBody('check', $this->body($check, $resource));

        return $this->pdp->call($call, self::readAllowedTenants(...));
    }

    /** @param array<array-key, mixed> $context */
    public function checkUrl(
        CheckUser|string $user,
        string $httpMethod,
        #[\SensitiveParameter]
        string $url,
        string $tenant,
        #[\SensitiveParameter]
        array $context,
    ): bool {
        $body = [
            'user' => self::user($user),
            'http_method' => Arguments::text('httpMethod', $httpMethod),
            'url' => Arguments::text('url', $url),
            'tenant' => Arguments::text('tenant', $tenant),
        ];
        $call = Call::of(Route::decision('check_url', '/allowed_url')->onlyInContainer())
            ->withBody('check', $this->context->addTo($body, $context));

        return $this->pdp->call(self::namingTenant($call, $tenant), self::readAllow(...));
    }

    /**
     * @param array<array-key, mixed> $context
     * @return list<TenantDetails>
     */
    public function getUserTenants(
        CheckUser|string $user,
        #[\SensitiveParameter]
        array $context,
    ): array {
        $call = Call::of(Route::decision('get_user_tenants', '/user-tenants'))
            ->withBody('query', $this->context->addTo(['user' => self::user($user)], $context));

        return $this->pdp->call($call, Read::listOf(TenantDetails::read(...)));
    }

    /**
     * @param array<array-key, mixed>|NotSet $tenants
     * @param array<array-key, mixed>|NotSet $resources
     * @param array<array-key, mixed>|NotSet $resourceTypes
     * @param array<array-key, mixed> $context
     * @return array<array-key, ObjectPermissions>
     */
    public function getUserPermissions(
        CheckUser|string $user,
        array|NotSet $tenants,
        array|NotSet $resources,
        array|NotSet $resourceTypes,
        #[\SensitiveParameter]
        array $context,
    ): array {
        $filters = [
            'tenants' => Arguments::filterTexts('tenants', $tenants),
            'resources' => Arguments::filterTexts('resources', $resources),
            'resource_types' => Arguments::filterTexts('resourceTypes', $resourceTypes),
        ];
        $body = ['user' => self::user($user)];
        foreach ($filters as $name => $keys) {
            if ($keys !== null) {
                $body[$name] = $keys;
            }
        }
        $call = Call::of(Route::decision('get_user_permissions', '/user-permissions'))
            ->withBody('query', $this->context->addTo($body, $context));

        return $this->pdp->call($call, Read::mapOf(ObjectPermissions::read(...)));
    }

    /** @param array<array-key, mixed> $context */
    public function getAuthorizedUsers(
        string $action,
        CheckResource|string $resource,
        #[\SensitiveParameter]
        array $context,
    ): AuthorizedUsers {
        $resource = \is_string($resource) ? CheckResource::of($resource) : $resource;
        $body = [
            'action' => Arguments::text('action', $action),
            'resource' => self::placed($resource, $this->tenantOf($resource)),
        ];
        $call = Call::of(Route::decision('get_authorized_users', '/authorized_users'))
            ->withBody('query', $this->context->addTo($body, $context));

        return $this->pdp->call($call, AuthorizedUsers::read(...));
    }

    /** @return Page<LocalRoleAssignment> */
    public function getLocalRoleAssignments(
        ?LocalRoleAssignmentFilter $filter,
        int $page,
        ?int $perPage,
    ): Page {
        $read = LocalRoleAssignment::read(...);

        return $this->pdp->list(self::localRoleAssignments($filter), $read, $page, $perPage);
    }

    /** @return Paged<LocalRoleAssignment> */
    public function getAllLocalRoleAssignments(
        ?LocalRoleAssignmentFilter $filter,
        int $page,
        ?int $perPage,
    ): Paged {
        $read = LocalRoleAssignment::read(...);

        return $this->pdp->all(self::localRoleAssignments($filter), $read, $page, $perPage);
    }

    private static function localRoleAssignments(?LocalRoleAssignmentFilter $filter): Call
    {
        $route = Route::get('get_local_role_assignments', '/local/role_assignments');

        return Call::of($route->onlyInContainer())
            ->withQuery(($filter ?? new LocalRoleAssignmentFilter())->query());
    }

    // Requests

    private static function user(CheckUser|string $user): CheckUser
    {
        return \is_string($user) ? new CheckUser($user) : $user;
    }

    private function tenantOf(CheckResource $resource): string
    {
        return $resource->tenant ?? $this->defaultTenant ?? throw new \InvalidArgumentException(
            'The resource has no tenant, and the client has no default tenant. Give the tenant to'
                . ' new CheckResource().',
        );
    }

    /** @return array<string, mixed> The body of a check in this tenant */
    private function inTenant(CheckRequest $check, string $tenant): array
    {
        return $this->body($check, self::placed($check->resource, $tenant));
    }

    /** @return array<string, mixed> */
    private function body(CheckRequest $check, CheckResource $resource): array
    {
        $body = ['user' => $check->user, 'action' => $check->action, 'resource' => $resource];

        return $this->context->addTo($body, $check->context);
    }

    /** Returns the resource in a tenant, which its context names too unless it has one already. */
    private static function placed(CheckResource $resource, string $tenant): CheckResource
    {
        return self::with($resource, $tenant, $resource->context + ['tenant' => $tenant]);
    }

    /** @param array<string, mixed> $context */
    private static function with(
        CheckResource $resource,
        string $tenant,
        #[\SensitiveParameter]
        array $context,
    ): CheckResource {
        return new CheckResource(
            $resource->type,
            $resource->key ?? NotSet::Value,
            $tenant,
            $resource->attributes,
            $context,
        );
    }

    /** Names the tenant for a proxy that chooses between PDPs. A header can't hold every key. */
    private static function namingTenant(Call $call, string $tenant): Call
    {
        return preg_match(self::HEADER_TEXT, $tenant) === 1
            ? $call->withHeader('X-Tenant-ID', $tenant)
            : $call;
    }

    // Replies

    private static function readAllow(#[\SensitiveParameter] mixed $value, string $path): bool
    {
        return Read::fields($value, $path)->required('allow', Read::boolean(...));
    }

    /** @return \Closure(mixed, string): list<bool> */
    private static function readBulk(int $checks): \Closure
    {
        return static function (
            #[\SensitiveParameter]
            mixed $value,
            string $path,
        ) use ($checks): array {
            $decisions = Read::fields($value, $path)
                ->required('allow', Read::listOf(self::readAllow(...)));
            $count = \count($decisions);
            if ($count !== $checks) {
                throw new InvalidReply(
                    "the reply has {$count} decisions for {$checks} checks. If you run the PDP"
                        . ' yourself, check its version and its logs'
                        . ($count === 0
                            ? '. A container older than 0.9.0 gives none until its policy is loaded'
                            : ''),
                );
            }

            return $decisions;
        };
    }

    /** @return list<TenantDetails> Those that allow it. The others have to be valid too. */
    private static function readAllowedTenants(
        #[\SensitiveParameter]
        mixed $value,
        string $path,
    ): array {
        $entries = Read::listOf(static function (
            #[\SensitiveParameter]
            mixed $entry,
            string $path,
        ): ?TenantDetails {
            $isAllowed = self::readAllow($entry, $path);
            $tenant = Read::fields($entry, $path)->required('tenant', TenantDetails::read(...));

            return $isAllowed ? $tenant : null;
        });
        $allowed = [];
        foreach (Read::fields($value, $path)->required('allowed_tenants', $entries) as $tenant) {
            if ($tenant !== null) {
                $allowed[] = $tenant;
            }
        }

        return $allowed;
    }
}
