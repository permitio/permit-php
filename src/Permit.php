<?php

declare(strict_types=1);

namespace Permit;

use Permit\Decision\AuthorizedUsers;
use Permit\Decision\LocalRoleAssignment;
use Permit\Decision\ObjectPermissions;
use Permit\Decision\TenantDetails;
use Permit\Exception\PermitException;
use Permit\Exception\UnexpectedResponseException;
use Permit\Filter\LocalRoleAssignmentFilter;
use Permit\Internal\Config;
use Permit\Internal\Decisions;
use Permit\Internal\Shared;
use Permit\Internal\Version;
use Permit\Service\AccessRequestsService;
use Permit\Service\ApiKeysService;
use Permit\Service\AuditLogsService;
use Permit\Service\AuthZenService;
use Permit\Service\ConditionSetRulesService;
use Permit\Service\ConditionSetsService;
use Permit\Service\ElementsConfigsService;
use Permit\Service\ElementsService;
use Permit\Service\EnvironmentsService;
use Permit\Service\GroupsService;
use Permit\Service\PdpsService;
use Permit\Service\PolicyGuardsService;
use Permit\Service\ProjectsService;
use Permit\Service\ProxyConfigsService;
use Permit\Service\RelationshipTuplesService;
use Permit\Service\ResourceActionGroupsService;
use Permit\Service\ResourceActionsService;
use Permit\Service\ResourceAttributesService;
use Permit\Service\ResourceInstancesService;
use Permit\Service\ResourceRelationsService;
use Permit\Service\ResourceRolesService;
use Permit\Service\ResourcesService;
use Permit\Service\RoleAssignmentsService;
use Permit\Service\RolesService;
use Permit\Service\TenantsService;
use Permit\Service\UserAttributesService;
use Permit\Service\UserInvitesService;
use Permit\Service\UsersService;

/**
 * The client for Permit.io. Create one and keep it, because it holds the connections.
 *
 * ```php
 * use Permit\Permit;
 *
 * // Reads the API key from PERMIT_API_KEY, and the URL of the PDP from PERMIT_PDP_URL.
 * $permit = new Permit();
 *
 * echo $permit->check('alice', 'read', 'document') ? 'Allowed' : 'Denied', "\n";
 * ```
 *
 * {@see Permit::withScope()} and {@see Permit::withTimeout()} return clients that share the
 * connections and the API key of this one.
 */
final class Permit
{
    /** The version of this SDK. */
    public const string VERSION = Version::NUMBER;

    private Shared $shared;

    /**
     * Creates a client. This sends nothing. An argument that is null is read from its environment
     * variable with getenv(). A framework that keeps its settings elsewhere has to pass them.
     *
     * @param string|null $apiKey The API key. The variable is PERMIT_API_KEY, and there is no
     *     default.
     * @param string|null $pdpUrl The URL of the PDP, which makes the decisions. The variable is
     *     PERMIT_PDP_URL, and the default is http://localhost:7766.
     * @param string|null $apiUrl The URL of the Permit API. The variable is PERMIT_API_URL, and the
     *     default is https://api.permit.io.
     * @param ClientOptions $options The other settings, such as the time limits and the default
     *     tenant
     * @throws \InvalidArgumentException If there is no API key, or a setting is not valid
     */
    public function __construct(
        #[\SensitiveParameter]
        ?string $apiKey = null,
        #[\SensitiveParameter]
        ?string $pdpUrl = null,
        #[\SensitiveParameter]
        ?string $apiUrl = null,
        #[\SensitiveParameter]
        ClientOptions $options = new ClientOptions(),
    ) {
        $this->shared = Shared::of(Config::of($apiKey, $pdpUrl, $apiUrl, $options, getenv(...)));
    }

    /**
     * Returns the project and the environment that calls to the Permit API act on. If the client
     * was built without a scope, they are those of the API key, which the first call that needs
     * them looks up and the client then keeps.
     *
     * @throws PermitException If the lookup fails
     */
    public function getScope(): Scope
    {
        return $this->shared->getScope();
    }

    /**
     * Returns a client whose calls to the Permit API act on another project and environment, on the
     * same connections. It sends nothing, so it does not check that the API key can reach them.
     *
     * The scope does not apply to the PDP, which decides with the data of the environment of its
     * own API key. With factsViaPdp, the calls of the new client for facts throw a \LogicException,
     * because they would go to that environment.
     *
     * @param string $project The key or ID of the project
     * @param string|null $environment The key or ID of the environment, or null for calls that act
     *     on a project
     * @throws \InvalidArgumentException If a key is blank or can't be a part of a URL
     */
    public function withScope(string $project, ?string $environment = null): self
    {
        return $this->with($this->shared->withScope(new Scope($project, $environment)));
    }

    /**
     * Returns a client with another time limit, for calls to the Permit API and to the PDP, on the
     * same connections.
     *
     * @param float $seconds The most seconds for a whole call, with all attempts and waits
     * @throws \InvalidArgumentException If it is not a finite number above 0
     */
    public function withTimeout(float $seconds): self
    {
        return $this->with($this->shared->withTimeout($seconds));
    }

    /**
     * Returns whether a user may do an action on a resource.
     *
     * ```php
     * use Permit\CheckResource;
     *
     * $report = new CheckResource('document', 'report-7', tenant: 'acme');
     *
     * if ($permit->check('alice', 'read', $report)) {
     *     echo "Alice may read the report\n";
     * }
     * ```
     *
     * False always means that the PDP denied the action. Every failure throws. To deny when the PDP
     * cannot answer, catch {@see PermitException}. The cloud PDP does not evaluate attribute-based
     * rules, and does not say so.
     *
     * @param CheckUser|string $user The user, or its key
     * @param string $action The key of the action, such as `read`
     * @param CheckResource|string $resource The resource, or a text such as `document` or
     *     `document:budget`
     * @param array<string, mixed> $context What the policy can read. It is merged with the context
     *     of the client, and wins.
     * @return bool True if the PDP allows it, and false if it denies it
     * @throws \InvalidArgumentException If a text is blank, JSON has no form for a value, or
     *     neither the resource nor the client has a tenant
     * @throws UnexpectedResponseException If the reply is not a decision
     * @throws PermitException If the call fails for another reason
     */
    public function check(
        CheckUser|string $user,
        string $action,
        CheckResource|string $resource,
        #[\SensitiveParameter]
        array $context = [],
    ): bool {
        return $this->decisions()->check(new CheckRequest($user, $action, $resource, $context));
    }

    /**
     * Makes several checks with one request.
     *
     * ```php
     * use Permit\CheckRequest;
     *
     * [$mayRead, $mayDelete] = $permit->bulkCheck([
     *     new CheckRequest('alice', 'read', 'document:report-7'),
     *     new CheckRequest('alice', 'delete', 'document:report-7'),
     * ]);
     * ```
     *
     * The PDP limits the size of a request and the time for it. If a list is too long, the call
     * throws and returns no decision, so split a long list into several calls.
     *
     * @param list<CheckRequest> $checks Who wants to do what. Without any, the call sends nothing.
     * @return list<bool> One decision for each check, in the same order
     * @throws \InvalidArgumentException If the list is not one of checks, JSON has no form for a
     *     value, or neither the resource of a check nor the client has a tenant. Then no check is
     *     made.
     * @throws UnexpectedResponseException If the reply does not have one decision for each check
     * @throws PermitException If the call fails for another reason
     */
    public function bulkCheck(array $checks): array
    {
        return $this->decisions()->bulkCheck($checks);
    }

    /**
     * Returns the objects that a user may do an action on. It makes one bulk check.
     *
     * ```php
     * use Permit\CheckResource;
     *
     * $reports = [['id' => 'report-7'], ['id' => 'report-8']];
     *
     * $visible = $permit->filterObjects(
     *     'alice',
     *     'read',
     *     $reports,
     *     fn(array $report) => new CheckResource('document', $report['id'], tenant: 'acme'),
     * );
     * ```
     *
     * The PDP limits the size of a request and the time for it. If there are too many objects, the
     * call throws and returns none, so split them into several calls.
     *
     * @template T
     * @param CheckUser|string $user The user, or its key
     * @param string $action The key of the action, such as `read`
     * @param array<array-key, T> $objects What to choose from, such as the rows of a query.
     *     Without any, the call sends nothing.
     * @param callable(T): (CheckResource|string) $resourceOf Gets one of the objects, and returns
     *     what to check for it
     * @param array<string, mixed> $context What the policy can read. It is merged with the context
     *     of the client, and wins.
     * @return list<T> The allowed objects, in the same order and without their array keys
     * @throws \InvalidArgumentException If a text is blank, JSON has no form for a value, or
     *     neither a resource nor the client has a tenant. Then no check is made.
     * @throws UnexpectedResponseException If the reply does not have one decision for each object
     * @throws PermitException If the call fails for another reason
     */
    public function filterObjects(
        CheckUser|string $user,
        string $action,
        #[\SensitiveParameter]
        array $objects,
        callable $resourceOf,
        #[\SensitiveParameter]
        array $context = [],
    ): array {
        return $this->decisions()->filterObjects($user, $action, $objects, $resourceOf, $context);
    }

    /**
     * Returns the tenants in which a user may do an action on a resource. The PDP decides for each
     * tenant, so the tenant of the resource does not matter. The list can have a tenant that the
     * object is not in, because the PDP does not compare it with that of the stored object.
     *
     * Only the PDP container serves this call. {@see Permit::getUserPermissions()} works with the
     * cloud PDP too.
     *
     * @param CheckUser|string $user The user, or its key
     * @param string $action The key of the action, such as `read`
     * @param CheckResource|string $resource The resource, or a text such as `document` or
     *     `document:budget`
     * @param array<string, mixed> $context What the policy can read. It is merged with the context
     *     of the client, and wins.
     * @return list<TenantDetails> The tenants that allow it
     * @throws \InvalidArgumentException If a text is blank, or JSON has no form for a value
     * @throws UnexpectedResponseException If the reply is not a list of decisions
     * @throws PermitException If the call fails for another reason
     */
    public function checkInAllTenants(
        CheckUser|string $user,
        string $action,
        CheckResource|string $resource,
        #[\SensitiveParameter]
        array $context = [],
    ): array {
        $check = new CheckRequest($user, $action, $resource, $context);

        return $this->decisions()->checkInAllTenants($check);
    }

    /**
     * Returns whether a user may send an HTTP request to a URL. The URL mapping rules of the
     * environment decide which action and resource that is. The PDP denies a URL without a rule.
     *
     * Only the PDP container serves this call.
     *
     * @param CheckUser|string $user The user, or its key
     * @param string $httpMethod The HTTP method, such as `GET`
     * @param string $url The URL, such as `https://app.example.com/documents/budget`
     * @param string $tenant The key of the tenant to decide in
     * @param array<string, mixed> $context What the policy can read. It is merged with the context
     *     of the client, and wins.
     * @return bool True if the PDP allows it, and false if it denies it
     * @throws \InvalidArgumentException If a text is blank, or JSON has no form for a value
     * @throws UnexpectedResponseException If the reply is not a decision
     * @throws PermitException If the call fails for another reason
     */
    public function checkUrl(
        CheckUser|string $user,
        string $httpMethod,
        #[\SensitiveParameter]
        string $url,
        string $tenant,
        #[\SensitiveParameter]
        array $context = [],
    ): bool {
        return $this->decisions()->checkUrl($user, $httpMethod, $url, $tenant, $context);
    }

    /**
     * Returns the tenants in which a user has a role. The PDP leaves out a tenant in which the user
     * is a member without a role, and does not count roles on single objects.
     *
     * @param CheckUser|string $user The user, or its key
     * @param array<string, mixed> $context What the policy can read. It is merged with the context
     *     of the client, and wins.
     * @return list<TenantDetails>
     * @throws \InvalidArgumentException If the key is blank, or JSON has no form for a value
     * @throws UnexpectedResponseException If the reply is not a list of tenants
     * @throws PermitException If the call fails for another reason
     */
    public function getUserTenants(
        CheckUser|string $user,
        #[\SensitiveParameter]
        array $context = [],
    ): array {
        return $this->decisions()->getUserTenants($user, $context);
    }

    /**
     * Returns the permissions and roles of a user, in each tenant and on each object. Without a
     * filter, it returns all of them.
     *
     * The PDP container includes what attribute-based rules allow only if the context has
     * `enable_abac_user_permissions` set to true, and only for the types in $resourceTypes. Name
     * `__tenant` there too, to keep what the roles in tenants allow. The cloud PDP never includes
     * what attribute-based rules allow.
     *
     * Your own policy code cannot read the context here. If it makes an attribute from the context,
     * a rule on that attribute can decide otherwise than in {@see Permit::check()}.
     *
     * @param CheckUser|string $user The user, or its key
     * @param list<string>|NotSet $tenants Only what the user has in the tenants with these keys.
     *     This narrows the result, and is not a permission check. Before you use an entry for one
     *     tenant, compare the key of its tenant.
     * @param list<string>|NotSet $resources Only what the user has on these objects, each with its
     *     type, such as `document:budget`. A tenant is an object of the type `__tenant`, such as
     *     `__tenant:acme`. What a role in a tenant allows is listed under the tenant, and not under
     *     each object.
     * @param list<string>|NotSet $resourceTypes Only what the user has on objects of the types with
     *     these keys. Without `__tenant`, the result leaves out what the roles in tenants allow,
     *     also for objects of the other types.
     * @param array<string, mixed> $context What the PDP can read. It is merged with the context of
     *     the client, and wins.
     * @return array<array-key, ObjectPermissions> By object, such as `__tenant:acme` for a tenant
     *     and `document:budget` for an object
     * @throws \InvalidArgumentException If a filter is an empty list, a text is blank, or JSON has
     *     no form for a value
     * @throws UnexpectedResponseException If the reply is not a map of permissions
     * @throws PermitException If the call fails for another reason
     */
    public function getUserPermissions(
        CheckUser|string $user,
        array|NotSet $tenants = NotSet::Value,
        array|NotSet $resources = NotSet::Value,
        array|NotSet $resourceTypes = NotSet::Value,
        #[\SensitiveParameter]
        array $context = [],
    ): array {
        return $this->decisions()->getUserPermissions(
            $user,
            $tenants,
            $resources,
            $resourceTypes,
            $context,
        );
    }

    /**
     * Returns the users who may do an action on a resource.
     *
     * The PDP container includes a user whom only an attribute-based rule allows if the context has
     * `enable_abac_authorized_users` set to true. The cloud PDP never includes such a user.
     *
     * Your own policy code cannot read the context here. If it makes an attribute from the context,
     * a rule on that attribute can decide otherwise than in {@see Permit::check()}.
     *
     * @param string $action The key of the action, such as `read`
     * @param CheckResource|string $resource The resource, or a text such as `document` or
     *     `document:budget`
     * @param array<string, mixed> $context What the PDP can read. It is merged with the context of
     *     the client, and wins.
     * @return AuthorizedUsers The users, and what allows each of them
     * @throws \InvalidArgumentException If a text is blank, JSON has no form for a value, or
     *     neither the resource nor the client has a tenant
     * @throws UnexpectedResponseException If the reply is not a map of users
     * @throws PermitException If the call fails for another reason
     */
    public function getAuthorizedUsers(
        string $action,
        CheckResource|string $resource,
        #[\SensitiveParameter]
        array $context = [],
    ): AuthorizedUsers {
        return $this->decisions()->getAuthorizedUsers($action, $resource, $context);
    }

    /**
     * Reads one page of the role assignments that the PDP container holds. They are not a decision:
     * use {@see Permit::check()} to allow something.
     *
     * Only the PDP container serves this call.
     *
     * @param LocalRoleAssignmentFilter|null $filter Which role assignments to list. Null lists all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many role assignments a page has, up to 100. Null leaves it to
     *     the container, which then gives 30.
     * @return Page<LocalRoleAssignment> Without counts, because the container does not send them
     * @throws \InvalidArgumentException If a text of the filter is blank, or a number is below 1
     * @throws PermitException If the call fails
     */
    public function getLocalRoleAssignments(
        ?LocalRoleAssignmentFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Page {
        return $this->decisions()->getLocalRoleAssignments($filter, $page, $perPage);
    }

    /**
     * Returns all role assignments that the PDP container holds and that match. Only reading them
     * sends requests, one for each page. Only the PDP container serves this call.
     *
     * @param LocalRoleAssignmentFilter|null $filter Which role assignments to list. Null lists all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many role assignments a request reads. Null and any number above
     *     100 mean 100.
     * @return Paged<LocalRoleAssignment> A loop over it throws a PermitException if a request fails
     * @throws \InvalidArgumentException If a text of the filter is blank, or a number is below 1
     */
    public function getAllLocalRoleAssignments(
        ?LocalRoleAssignmentFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Paged {
        return $this->decisions()->getAllLocalRoleAssignments($filter, $page, $perPage);
    }

    /**
     * Returns the requests of users for access.
     *
     * Early access: the API can change, and this service with it, also in a minor release.
     */
    public function accessRequests(): AccessRequestsService
    {
        return new AccessRequestsService($this->shared->api());
    }

    /** Returns the service for API keys. */
    public function apiKeys(): ApiKeysService
    {
        return new ApiKeysService($this->shared->api());
    }

    /** Returns the service for the audit logs, which record the decisions of the PDPs. */
    public function auditLogs(): AuditLogsService
    {
        return new AuditLogsService($this->shared->api());
    }

    /** Returns the AuthZEN Authorization API of the PDP. */
    public function authZen(): AuthZenService
    {
        return new AuthZenService($this->shared->pdp(), $this->shared->config->context);
    }

    /** Returns the service for the rules that give user sets permissions on resource sets. */
    public function conditionSetRules(): ConditionSetRulesService
    {
        return new ConditionSetRulesService($this->shared->api());
    }

    /** Returns the service for condition sets, which are user sets and resource sets. */
    public function conditionSets(): ConditionSetsService
    {
        return new ConditionSetsService($this->shared->api());
    }

    /** Returns Permit Elements: logins and the calls of a logged-in user. */
    public function elements(): ElementsService
    {
        return new ElementsService($this->shared->api());
    }

    /**
     * Returns the configurations of Permit Elements.
     *
     * Early access: the API can change, and this service with it, also in a minor release.
     */
    public function elementsConfigs(): ElementsConfigsService
    {
        return new ElementsConfigsService($this->shared->api());
    }

    /** Returns the service for the environments of a project. */
    public function environments(): EnvironmentsService
    {
        return new EnvironmentsService($this->shared->api());
    }

    /** Returns the service for groups of users. */
    public function groups(): GroupsService
    {
        return new GroupsService($this->shared->api());
    }

    /** Returns the service for the configurations of the PDPs, and to refresh the data of PDPs. */
    public function pdps(): PdpsService
    {
        return new PdpsService($this->shared->api());
    }

    /**
     * Returns the service for policy guards, which lock permissions in several projects.
     *
     * Early access: the API can change, and this service with it, also in a minor release.
     */
    public function policyGuards(): PolicyGuardsService
    {
        return new PolicyGuardsService($this->shared->api());
    }

    /** Returns the service for projects. */
    public function projects(): ProjectsService
    {
        return new ProjectsService($this->shared->api());
    }

    /** Returns the service for the configurations of the Permit proxy. */
    public function proxyConfigs(): ProxyConfigsService
    {
        return new ProxyConfigsService($this->shared->api());
    }

    /** Returns the service for relationship tuples, which connect resource instances. */
    public function relationshipTuples(): RelationshipTuplesService
    {
        return new RelationshipTuplesService($this->shared->facts());
    }

    /** Returns the service for the action groups of a resource. */
    public function resourceActionGroups(): ResourceActionGroupsService
    {
        return new ResourceActionGroupsService($this->shared->api());
    }

    /** Returns the service for the actions of a resource. */
    public function resourceActions(): ResourceActionsService
    {
        return new ResourceActionsService($this->shared->api());
    }

    /** Returns the service for the attributes of a resource. */
    public function resourceAttributes(): ResourceAttributesService
    {
        return new ResourceAttributesService($this->shared->api());
    }

    /** Returns the service for resource instances, which are the objects to protect. */
    public function resourceInstances(): ResourceInstancesService
    {
        return new ResourceInstancesService($this->shared->facts());
    }

    /** Returns the service for the relations between resources. */
    public function resourceRelations(): ResourceRelationsService
    {
        return new ResourceRelationsService($this->shared->api());
    }

    /** Returns the service for the roles of a resource and their derivations. */
    public function resourceRoles(): ResourceRolesService
    {
        return new ResourceRolesService($this->shared->api());
    }

    /** Returns the service for resources, which are the types of objects to protect. */
    public function resources(): ResourcesService
    {
        return new ResourcesService($this->shared->api());
    }

    /** Returns the service for role assignments, which give users their roles. */
    public function roleAssignments(): RoleAssignmentsService
    {
        return new RoleAssignmentsService($this->shared->facts());
    }

    /** Returns the service for tenant roles. */
    public function roles(): RolesService
    {
        return new RolesService($this->shared->api());
    }

    /** Returns the service for tenants and the users in them. */
    public function tenants(): TenantsService
    {
        return new TenantsService($this->shared->facts());
    }

    /** Returns the service for the attributes that users can have. */
    public function userAttributes(): UserAttributesService
    {
        return new UserAttributesService($this->shared->api());
    }

    /** Returns the service for user invites. */
    public function userInvites(): UserInvitesService
    {
        return new UserInvitesService($this->shared->api());
    }

    /** Returns the service for users. */
    public function users(): UsersService
    {
        return new UsersService($this->shared->facts());
    }

    /**
     * Closes the client. A later call throws a \LogicException. A call that still has a request to
     * send throws a {@see Exception\ConnectionException}. For a client from
     * {@see Permit::withScope()} or {@see Permit::withTimeout()}, this ends only its own calls. For
     * the first client, it closes the connections, and ends the calls of all clients that came from
     * it. A second call does nothing.
     *
     * An application does not have to call this, because PHP closes the connections when nothing
     * uses them any more.
     */
    public function close(): void
    {
        $this->shared->close();
    }

    /**
     * Returns what var_dump() and print_r() show: the URLs and the time limits.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return $this->shared->config->shown();
    }

    /**
     * Refuses to write the client and its API key into serialized data.
     *
     * @throws \LogicException Always
     */
    public function __serialize(): never
    {
        throw new \LogicException(
            'A Permit client cannot be serialized. Create one where it is used.',
        );
    }

    /**
     * Refuses to read a client from serialized data.
     *
     * @param array<array-key, mixed> $data Not used
     * @throws \LogicException Always
     */
    public function __unserialize(array $data): never
    {
        throw new \LogicException('A Permit client cannot be unserialized.');
    }

    private function decisions(): Decisions
    {
        return new Decisions(
            $this->shared->pdp(),
            $this->shared->config->context,
            $this->shared->config->options->defaultTenant,
        );
    }

    private function with(Shared $shared): self
    {
        $client = clone $this;
        $client->shared = $shared;

        return $client;
    }
}
