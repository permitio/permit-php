<?php

declare(strict_types=1);

namespace Permit;

use Permit\Exception\PermitException;
use Permit\Internal\Config;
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
        return new AuthZenService($this->shared->pdp());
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
     * Closes the client. A later call throws a \LogicException. For a client from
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

    /** @throws \LogicException Always */
    public function __serialize(): never
    {
        throw new \LogicException(
            'A Permit client cannot be serialized. Create one where it is used.',
        );
    }

    /**
     * @param array<array-key, mixed> $data
     * @throws \LogicException Always
     */
    public function __unserialize(array $data): never
    {
        throw new \LogicException('A Permit client cannot be unserialized.');
    }

    private function with(Shared $shared): self
    {
        $client = clone $this;
        $client->shared = $shared;

        return $client;
    }
}
