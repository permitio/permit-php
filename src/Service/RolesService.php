<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Filter\RoleFilter;
use Permit\Internal\Arguments;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Query;
use Permit\Internal\Http\Route;
use Permit\Internal\Json\Read;
use Permit\Model\RoleCreate;
use Permit\Model\RoleCreateBulk;
use Permit\Model\RoleCreateBulkOperationResult;
use Permit\Model\RoleRead;
use Permit\Model\RoleUpdate;
use Permit\NotSet;
use Permit\Page;
use Permit\Paged;

/**
 * The tenant roles of an environment. A user has such a role in a tenant, and it can grant
 * permissions on every resource. For the roles of one resource, see
 * {@see ResourceRolesService::create()}.
 */
final readonly class RolesService
{
    private const string ROLES = '/v2/schema/{proj_id}/{env_id}/roles';
    private const string ROLE = self::ROLES . '/{role_id}';
    private const string PERMISSIONS = self::ROLE . '/permissions';
    private const string BULK = '/v2/schema/{proj_id}/{env_id}/bulk/roles';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the roles.
     *
     * @param RoleFilter|null $filter Which roles to list. Null lists all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many roles a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @param bool $includeTotalCount Whether to ask for {@see Page::$totalCount}, which is null
     *     without this. The API marks its parameter for this as deprecated.
     * @return Page<RoleRead>
     * @throws PermitException If the call fails
     */
    public function list(
        ?RoleFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
        bool $includeTotalCount = false,
    ): Page {
        $call = self::listing($filter, $includeTotalCount);

        return $this->api->list($call, RoleRead::read(...), $page, $perPage);
    }

    /**
     * Returns all roles that match. Only reading them sends requests, one for each page.
     *
     * The API sorts them by the time of creation, which is the same for all roles of one
     * {@see RolesService::bulkReplace()}. If these fill more than one page, a loop can miss a role
     * or give it twice, also when nothing changes. Before you act on a role that is missing, ask
     * for it with {@see RolesService::get()}.
     *
     * @param RoleFilter|null $filter Which roles to list. Null lists all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many roles a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<RoleRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(?RoleFilter $filter = null, int $page = 1, ?int $perPage = null): Paged
    {
        return $this->api->all(self::listing($filter), RoleRead::read(...), $page, $perPage);
    }

    /**
     * Reads a role.
     *
     * @param string $role The key or ID of the role
     * @throws NotFoundException If there is no such role
     * @throws PermitException If the call fails
     */
    public function get(string $role): RoleRead
    {
        $call = Call::inScope(Route::get('get_role', self::ROLE), $role);

        return $this->api->call($call, RoleRead::read(...));
    }

    /**
     * Creates a role.
     *
     * @param RoleCreate $role The role to create
     * @return RoleRead The role as the API stored it
     * @throws ConflictException If there is already a tenant role, a user set or a resource with
     *     this key
     * @throws NotFoundException If the role names a permission or a role that does not exist
     * @throws PermitException If the call fails
     */
    public function create(RoleCreate $role): RoleRead
    {
        $call = Call::inScope(Route::post('create_role', self::ROLES))->withBody('role', $role);

        return $this->api->call($call, RoleRead::read(...));
    }

    /**
     * Changes a role. Fields that the update leaves out stay as they are, and each field that it
     * has replaces the whole old value, except for `grantedTo`, see
     * {@see \Permit\Model\DerivedRoleBlockEdit}. To add or remove single permissions, use
     * {@see RolesService::assignPermissions()} and {@see RolesService::removePermissions()}.
     *
     * @param string $role The key or ID of the role
     * @param RoleUpdate $update The changes
     * @return RoleRead The role after the change
     * @throws NotFoundException If there is no such role, or the update names a permission or a
     *     role that does not exist
     * @throws PermitException If the call fails
     */
    public function update(string $role, RoleUpdate $update): RoleRead
    {
        $call = Call::inScope(Route::patch('update_role', self::ROLE), $role)
            ->withBody('update', $update);

        return $this->api->call($call, RoleRead::read(...));
    }

    /**
     * Deletes a role with everything that belongs to it: its permissions, its assignments to users
     * and its condition set rules. The roles that extend it stay, without the permissions that they
     * had from it.
     *
     * @param string $role The key or ID of the role
     * @throws NotFoundException If there is no such role, unless an earlier attempt of this call
     *     may have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(string $role): void
    {
        $this->api->run(Call::inScope(Route::delete('delete_role', self::ROLE), $role));
    }

    /**
     * Reads the roles that a role extends, those that they extend, and so on.
     *
     * @param string $role The key or ID of the role
     * @return list<RoleRead>
     * @throws NotFoundException If there is no such role
     * @throws PermitException If the call fails
     */
    public function ancestors(string $role): array
    {
        $route = Route::get('get_role_ancestors', self::ROLE . '/ancestors');

        return $this->api->call(Call::inScope($route, $role), self::readRoles(...));
    }

    /**
     * Reads the roles that extend a role, those that extend them, and so on.
     *
     * @param string $role The key or ID of the role
     * @return list<RoleRead>
     * @throws NotFoundException If there is no such role
     * @throws PermitException If the call fails
     */
    public function descendants(string $role): array
    {
        $route = Route::get('get_role_descendants', self::ROLE . '/descendants');

        return $this->api->call(Call::inScope($route, $role), self::readRoles(...));
    }

    /**
     * Adds permissions to a role, which keeps those that it has.
     *
     * @param string $role The key or ID of the role
     * @param list<string> $permissions The permissions, each an action or an action group with its
     *     resource, such as `document:read`
     * @return RoleRead The role after the change
     * @throws NotFoundException If there is no such role or permission
     * @throws PermitException If the call fails
     */
    public function assignPermissions(string $role, array $permissions): RoleRead
    {
        $route = Route::post('assign_permissions_to_role', self::PERMISSIONS);

        return $this->changePermissions($route, $role, $permissions);
    }

    /**
     * Removes permissions from a role. Permissions that the role does not have are skipped.
     *
     * @param string $role The key or ID of the role
     * @param list<string> $permissions The permissions, each an action or an action group with its
     *     resource, such as `document:read`
     * @return RoleRead The role after the change
     * @throws NotFoundException If there is no such role
     * @throws PermitException If the call fails
     */
    public function removePermissions(string $role, array $permissions): RoleRead
    {
        $route = Route::delete('remove_permissions_from_role', self::PERMISSIONS);

        return $this->changePermissions($route, $role, $permissions);
    }

    /**
     * Creates each role that does not exist, and replaces each one that does. The list can hold
     * tenant roles and roles of resources. Other roles stay as they are. If the call fails with an
     * error of the API, it changes nothing.
     *
     * This is not an {@see RolesService::update()}. A role that exists loses its description, its
     * attributes and its permissions for single actions if the new definition leaves them out. It
     * keeps the roles that it extends, its derivations and its action groups. To change the
     * settings of a derivation that the role already has, use an update of the role and not this
     * call, as {@see \Permit\Model\DerivedRoleBlockEdit} says.
     *
     * The client sends the request again after a server error or a lost reply. The roles that an
     * earlier request created are then in `$updated`, not in `$created`.
     *
     * @param list<RoleCreateBulk> $roles The roles, at least one, and each role only once. The API
     *     limits how many one call takes, see
     *     <https://docs.permit.io/how-to/bulk-operations#bulk-limits>.
     * @return RoleCreateBulkOperationResult The keys of the roles that the call created and of
     *     those that it replaced, in no particular order. The key of a role of a resource has the
     *     form `document#editor`.
     * @throws NotFoundException If a role names a resource, an action or a role that does not exist
     * @throws PermitException If the call fails
     */
    public function bulkReplace(array $roles): RoleCreateBulkOperationResult
    {
        $roles = Arguments::models('roles', RoleCreateBulk::class, $roles);
        $call = Call::inScope(Route::put('bulk_create_or_replace_roles', self::BULK))
            ->withBody('body', ['operations' => $roles]);

        return $this->api->call($call, RoleCreateBulkOperationResult::read(...));
    }

    private static function listing(?RoleFilter $filter, bool $includeTotalCount = false): Call
    {
        $count = Query::of(['include_total_count' => $includeTotalCount ? true : NotSet::Value]);

        return Call::inScope(Route::get('list_roles', self::ROLES))
            ->withQuery(($filter ?? new RoleFilter())->query()->and($count));
    }

    /** @param array<array-key, mixed> $permissions */
    private function changePermissions(Route $route, string $role, array $permissions): RoleRead
    {
        $permissions = Arguments::texts('permissions', $permissions);
        $call = Call::inScope($route, $role)->withBody('body', ['permissions' => $permissions]);

        return $this->api->call($call, RoleRead::read(...));
    }

    /**
     * Reads the roles in the field `roles`: a list, or a page of it.
     *
     * @return list<RoleRead>
     */
    private static function readRoles(#[\SensitiveParameter] mixed $value, string $path): array
    {
        return Read::fields($value, $path)->required('roles', Read::items(RoleRead::read(...)));
    }
}
