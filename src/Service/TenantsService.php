<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\ForbiddenException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Filter\TenantFilter;
use Permit\Filter\TenantUserFilter;
use Permit\Internal\Arguments;
use Permit\Internal\Facts;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Query;
use Permit\Internal\Http\Route;
use Permit\Model\TenantCreate;
use Permit\Model\TenantRead;
use Permit\Model\TenantUpdate;
use Permit\Model\UserCreate;
use Permit\Model\UserRead;
use Permit\NotSet;
use Permit\Page;
use Permit\Paged;
use Permit\SyncPolicy;
use Permit\SyncWait;

/**
 * The tenants of an environment, and the users that belong to them. A method takes a tenant or a
 * user by key or ID.
 */
final readonly class TenantsService
{
    private const string TENANTS = '/v2/facts/{proj_id}/{env_id}/tenants';
    private const string TENANT = self::TENANTS . '/{tenant_id}';
    private const string USERS = self::TENANT . '/users';
    private const string USER = self::USERS . '/{user_id}';
    private const string BULK = '/v2/facts/{proj_id}/{env_id}/bulk/tenants';

    /** @internal */
    public function __construct(private Facts $facts) {}

    /**
     * Returns a copy of this service for {@see TenantsService::create()}. The PDP container then
     * answers such a call only after the change reaches it. The other methods of the copy throw a
     * \LogicException. This service does not change.
     *
     * @param float $seconds The longest wait, which is added to the time limit of the call. 0 asks
     *     for none.
     * @param SyncPolicy|null $policy What the container does after the wait. Null takes the policy
     *     of the client, or else leaves it to the container.
     * @throws \InvalidArgumentException If the wait is below 0 or no finite number
     * @throws \LogicException If the client was built without factsViaPdp
     */
    public function waitForSync(float $seconds, ?SyncPolicy $policy = null): self
    {
        return new self($this->facts->waitForSync(new SyncWait($seconds, $policy)));
    }

    /**
     * Reads one page of the tenants.
     *
     * @param TenantFilter|null $filter Which tenants to list. Null lists all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many tenants a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @param bool $includeTotalCount Whether to ask for {@see Page::$totalCount}, which is null
     *     without this. The API marks its parameter for this as deprecated.
     * @return Page<TenantRead>
     * @throws PermitException If the call fails
     */
    public function list(
        ?TenantFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
        bool $includeTotalCount = false,
    ): Page {
        $call = self::listing($filter, $includeTotalCount);

        return $this->facts->list($call, TenantRead::read(...), $page, $perPage);
    }

    /**
     * Returns all tenants that match. Only reading them sends requests, one for each page.
     *
     * @param TenantFilter|null $filter Which tenants to list. Null lists all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many tenants a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<TenantRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(?TenantFilter $filter = null, int $page = 1, ?int $perPage = null): Paged
    {
        return $this->facts->all(self::listing($filter), TenantRead::read(...), $page, $perPage);
    }

    /**
     * Reads a tenant.
     *
     * @param string $tenant The key or ID of the tenant
     * @throws NotFoundException If there is no such tenant
     * @throws PermitException If the call fails
     */
    public function get(string $tenant): TenantRead
    {
        $call = Call::inScope(Route::get('get_tenant', self::TENANT), $tenant);

        return $this->facts->call($call, TenantRead::read(...));
    }

    /**
     * Creates a tenant. This call can wait, see {@see TenantsService::waitForSync()}.
     *
     * @param TenantCreate $tenant The tenant to create
     * @return TenantRead The tenant as the API stored it
     * @throws ConflictException If there is already a tenant with this key, even an identical one
     * @throws PermitException If the call fails
     */
    public function create(TenantCreate $tenant): TenantRead
    {
        $call = Call::inScope(Route::post('create_tenant', self::TENANTS)->thatWaits())
            ->withBody('tenant', $tenant);

        return $this->facts->call($call, TenantRead::read(...));
    }

    /**
     * Changes a tenant. Fields that the update leaves out stay as they are, and each field that it
     * has replaces the whole old value.
     *
     * @param string $tenant The key or ID of the tenant
     * @param TenantUpdate $update The changes
     * @return TenantRead The tenant after the change
     * @throws NotFoundException If there is no such tenant
     * @throws PermitException If the call fails
     */
    public function update(string $tenant, TenantUpdate $update): TenantRead
    {
        $call = Call::inScope(Route::patch('update_tenant', self::TENANT), $tenant)
            ->withBody('update', $update);

        return $this->facts->call($call, TenantRead::read(...));
    }

    /**
     * Deletes a tenant with all data that belongs to it.
     *
     * @param string $tenant The key or ID of the tenant
     * @throws NotFoundException If there is no such tenant, unless an earlier attempt of this call
     *     may have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(string $tenant): void
    {
        $this->facts->run(Call::inScope(Route::delete('delete_tenant', self::TENANT), $tenant));
    }

    /**
     * Reads one page of the users of a tenant.
     *
     * @param string $tenant The key or ID of the tenant
     * @param TenantUserFilter|null $filter Which users to list. Null lists all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many users a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<UserRead> The page, without users if there is no such tenant
     * @throws PermitException If the call fails
     */
    public function listTenantUsers(
        string $tenant,
        ?TenantUserFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Page {
        $call = self::listingUsers($tenant, $filter);

        return $this->facts->list($call, UserRead::read(...), $page, $perPage);
    }

    /**
     * Returns all users of a tenant that match. Only reading them sends requests, one for each
     * page.
     *
     * @param string $tenant The key or ID of the tenant
     * @param TenantUserFilter|null $filter Which users to list. Null lists all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many users a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<UserRead> The users, none if there is no such tenant. A loop over it throws a
     *     PermitException if a request fails.
     */
    public function allTenantUsers(
        string $tenant,
        ?TenantUserFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Paged {
        $call = self::listingUsers($tenant, $filter);

        return $this->facts->all($call, UserRead::read(...), $page, $perPage);
    }

    /**
     * Creates a user and adds it to a tenant. A role assignment of the user applies in the tenant
     * that it names, which can be another one, and adds the user to that tenant too.
     *
     * To add a user that exists already, assign it a role in the tenant with
     * {@see UsersService::assignRole()}.
     *
     * @param string $tenant The key or ID of the tenant
     * @param UserCreate $user The user to create
     * @return UserRead The user as the API stored it
     * @throws ConflictException If the environment already has a user with this key, in this tenant
     *     or not, or a role assignment names a resource instance that is in another tenant
     * @throws NotFoundException If there is no such tenant, or a role assignment names a role, a
     *     tenant or a resource that does not exist
     * @throws PermitException If the call fails
     */
    public function addUser(string $tenant, UserCreate $user): UserRead
    {
        $call = Call::inScope(Route::post('add_user_to_tenant', self::USERS), $tenant)
            ->withBody('user', $user);

        return $this->facts->call($call, UserRead::read(...));
    }

    /**
     * Removes a user from a tenant, with the roles that the user has in it, also on its resource
     * instances. A user who then has no role or membership in any tenant is deleted from the
     * environment.
     *
     * @param string $tenant The key or ID of the tenant
     * @param string $user The key or ID of the user
     * @throws NotFoundException If the user has neither a role nor a membership in the tenant,
     *     unless an earlier attempt of this call may have removed them
     * @throws PermitException If the call fails
     */
    public function removeUser(string $tenant, string $user): void
    {
        $route = Route::delete('delete_tenant_user', self::USER);
        $this->facts->run(Call::inScope($route, $tenant, $user));
    }

    /**
     * Creates tenants in one call. If the call fails with an error of the API, for example because
     * one tenant exists already, it creates none of them.
     *
     * @param list<TenantCreate> $tenants The tenants, at least one. The API limits how many one
     *     call takes, see <https://docs.permit.io/how-to/bulk-operations#bulk-limits>.
     * @throws ConflictException If there is already a tenant with one of the keys
     * @throws ForbiddenException If there are more tenants than the API allows in one call, or the
     *     API key may not create tenants
     * @throws PermitException If the call fails
     */
    public function bulkCreate(array $tenants): void
    {
        $tenants = Arguments::models('tenants', TenantCreate::class, $tenants);
        $this->facts->run(Call::inScope(Route::post('bulk_create_tenants', self::BULK))
            ->withBody('tenants', ['operations' => $tenants]));
    }

    /**
     * Deletes tenants with all data that belongs to them. If one of them does not exist, the call
     * fails and deletes none, unlike {@see UsersService::bulkDelete()}.
     *
     * The client sends the request again after a server error or a lost reply. The call can then
     * throw a {@see NotFoundException} although an earlier request deleted the tenants.
     *
     * @param list<string> $tenants The keys or IDs of the tenants, at least one, each tenant once.
     *     The API limits how many one call takes, see
     *     <https://docs.permit.io/how-to/bulk-operations#bulk-limits>.
     * @throws ForbiddenException If there are more tenants than the API allows in one call, or the
     *     API key may not delete tenants
     * @throws NotFoundException If one of the tenants does not exist
     * @throws PermitException If the call fails
     */
    public function bulkDelete(array $tenants): void
    {
        $tenants = Arguments::texts('tenants', $tenants);
        $this->facts->run(Call::inScope(Route::delete('bulk_delete_tenants', self::BULK))
            ->withBody('tenants', ['idents' => $tenants]));
    }

    private static function listing(?TenantFilter $filter, bool $includeTotalCount = false): Call
    {
        $count = Query::of(['include_total_count' => $includeTotalCount ? true : NotSet::Value]);

        return Call::inScope(Route::get('list_tenants', self::TENANTS))
            ->withQuery(($filter ?? new TenantFilter())->query()->and($count));
    }

    private static function listingUsers(string $tenant, ?TenantUserFilter $filter): Call
    {
        return Call::inScope(Route::get('list_tenant_users', self::USERS), $tenant)
            ->withQuery(($filter ?? new TenantUserFilter())->query());
    }
}
