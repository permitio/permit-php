<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Internal\Arguments;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Route;
use Permit\Internal\Json\Read;
use Permit\Model\DerivedRoleRuleCreate;
use Permit\Model\DerivedRoleRuleDelete;
use Permit\Model\DerivedRoleRuleRead;
use Permit\Model\ResourceRoleCreate;
use Permit\Model\ResourceRoleRead;
use Permit\Model\ResourceRoleUpdate;
use Permit\Model\RoleDerivationSettings;
use Permit\Page;
use Permit\Paged;

/**
 * The roles of a resource, and their derivations. A user has such a role on one instance of the
 * resource, such as `editor` on one document.
 *
 * A role derivation gives the role to users who have another role on a related resource. For
 * example, the owner of a folder is an editor of each document in it.
 */
final readonly class ResourceRolesService
{
    private const string ROLES = '/v2/schema/{proj_id}/{env_id}/resources/{resource_id}/roles';
    private const string ROLE = self::ROLES . '/{role_id}';
    private const string PERMISSIONS = self::ROLE . '/permissions';
    private const string DERIVATIONS = self::ROLE . '/implicit_grants';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the roles of a resource. It is empty if there is no such resource.
     *
     * @param string $resource The key or ID of the resource
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many roles a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<ResourceRoleRead>
     * @throws PermitException If the call fails
     */
    public function list(string $resource, int $page = 1, ?int $perPage = null): Page
    {
        return $this->api->list(
            self::listing($resource),
            ResourceRoleRead::read(...),
            $page,
            $perPage,
        );
    }

    /**
     * Returns all roles of a resource. Only reading them sends requests, one for each page.
     *
     * @param string $resource The key or ID of the resource
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many roles a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<ResourceRoleRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(string $resource, int $page = 1, ?int $perPage = null): Paged
    {
        return $this->api->all(
            self::listing($resource),
            ResourceRoleRead::read(...),
            $page,
            $perPage,
        );
    }

    /**
     * Reads a role of a resource.
     *
     * @param string $resource The key or ID of the resource
     * @param string $role The key or ID of the role
     * @throws NotFoundException If there is no such resource or role
     * @throws PermitException If the call fails
     */
    public function get(string $resource, string $role): ResourceRoleRead
    {
        $call = Call::inScope(Route::get('get_resource_role', self::ROLE), $resource, $role);

        return $this->api->call($call, ResourceRoleRead::read(...));
    }

    /**
     * Creates a role of a resource.
     *
     * @param string $resource The key or ID of the resource
     * @param ResourceRoleCreate $role The role to create
     * @return ResourceRoleRead The role as the API stored it
     * @throws NotFoundException If there is no such resource, or the role names a permission or a
     *     role that the resource does not have
     * @throws ConflictException If the resource already has a role with this key
     * @throws PermitException If the call fails
     */
    public function create(string $resource, ResourceRoleCreate $role): ResourceRoleRead
    {
        $call = Call::inScope(Route::post('create_resource_role', self::ROLES), $resource)
            ->withBody('role', $role);

        return $this->api->call($call, ResourceRoleRead::read(...));
    }

    /**
     * Changes a role of a resource. Fields that the update leaves out stay as they are, and each
     * field that it has replaces the whole old value, except for `grantedTo`, see
     * {@see \Permit\Model\DerivedRoleBlockEdit}. To add or remove single permissions, use
     * {@see ResourceRolesService::assignPermissions()} and
     * {@see ResourceRolesService::removePermissions()}.
     *
     * @param string $resource The key or ID of the resource
     * @param string $role The key or ID of the role
     * @param ResourceRoleUpdate $update The changes
     * @return ResourceRoleRead The role after the change
     * @throws NotFoundException If there is no such resource or role, or the update names a
     *     permission or a role that the resource does not have
     * @throws PermitException If the call fails
     */
    public function update(
        string $resource,
        string $role,
        ResourceRoleUpdate $update,
    ): ResourceRoleRead {
        $call = Call::inScope(Route::patch('update_resource_role', self::ROLE), $resource, $role)
            ->withBody('update', $update);

        return $this->api->call($call, ResourceRoleRead::read(...));
    }

    /**
     * Deletes a role of a resource with everything that belongs to it: its permissions, its
     * assignments to users and its derivations. The API also deletes the derivations that give
     * other roles to users who have this one. The roles that extend it stay, without the
     * permissions that they had from it.
     *
     * @param string $resource The key or ID of the resource
     * @param string $role The key or ID of the role
     * @throws NotFoundException If there is no such resource or role, unless an earlier attempt of
     *     this call may have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(string $resource, string $role): void
    {
        $route = Route::delete('delete_resource_role', self::ROLE);
        $this->api->run(Call::inScope($route, $resource, $role));
    }

    /**
     * Reads the roles that a role extends, those that they extend, and so on.
     *
     * @param string $resource The key or ID of the resource
     * @param string $role The key or ID of the role
     * @return list<ResourceRoleRead>
     * @throws NotFoundException If there is no such resource or role
     * @throws PermitException If the call fails
     */
    public function ancestors(string $resource, string $role): array
    {
        $route = Route::get('get_resource_role_ancestors', self::ROLE . '/ancestors');

        return $this->api->call(Call::inScope($route, $resource, $role), self::readRoles(...));
    }

    /**
     * Reads the roles that extend a role, those that extend them, and so on.
     *
     * @param string $resource The key or ID of the resource
     * @param string $role The key or ID of the role
     * @return list<ResourceRoleRead>
     * @throws NotFoundException If there is no such resource or role
     * @throws PermitException If the call fails
     */
    public function descendants(string $resource, string $role): array
    {
        $route = Route::get('get_resource_role_descendants', self::ROLE . '/descendants');

        return $this->api->call(Call::inScope($route, $resource, $role), self::readRoles(...));
    }

    /**
     * Adds permissions to a role of a resource, which keeps those that it has.
     *
     * @param string $resource The key or ID of the resource
     * @param string $role The key or ID of the role
     * @param list<string> $permissions The permissions, each only the key of an action or an action
     *     group of the resource, such as `read` and not `document:read`
     * @return ResourceRoleRead The role after the change
     * @throws NotFoundException If there is no such resource, role, action or action group
     * @throws PermitException If the call fails
     */
    public function assignPermissions(
        string $resource,
        string $role,
        array $permissions,
    ): ResourceRoleRead {
        $route = Route::post('assign_permissions_to_resource_role', self::PERMISSIONS);

        return $this->changePermissions($route, $resource, $role, $permissions);
    }

    /**
     * Removes permissions from a role of a resource. Permissions that the role does not have are
     * skipped without an error, and so is a permission that is given with its resource.
     *
     * @param string $resource The key or ID of the resource
     * @param string $role The key or ID of the role
     * @param list<string> $permissions The permissions, each only the key of an action or an action
     *     group of the resource, such as `read` and not `document:read`
     * @return ResourceRoleRead The role after the change
     * @throws NotFoundException If there is no such resource or role
     * @throws PermitException If the call fails
     */
    public function removePermissions(
        string $resource,
        string $role,
        array $permissions,
    ): ResourceRoleRead {
        $route = Route::delete('remove_permissions_from_resource_role', self::PERMISSIONS);

        return $this->changePermissions($route, $resource, $role, $permissions);
    }

    /**
     * Creates a role derivation, which gives a role to users who have another role on a related
     * resource.
     *
     * The API does not keep the settings of the rule, so users have the role without them from this
     * call on. For a rule with settings, use {@see ResourceRolesService::update()} instead: give it
     * all rules that the role is to have in `grantedTo`, with the settings of the new one.
     *
     * @param string $resource The key or ID of the resource of the role that users get
     * @param string $role The key or ID of the role that users get
     * @param DerivedRoleRuleCreate $rule The role that users must have, its resource, and the
     *     relation between the two resources
     * @return DerivedRoleRuleRead The rule
     * @throws NotFoundException If there is no such resource, role or relation
     * @throws ConflictException If the role already has this derivation
     * @throws PermitException If the call fails
     */
    public function createRoleDerivation(
        string $resource,
        string $role,
        DerivedRoleRuleCreate $rule,
    ): DerivedRoleRuleRead {
        $route = Route::post('create_implicit_grant', self::DERIVATIONS);
        $call = Call::inScope($route, $resource, $role)->withBody('rule', $rule);

        return $this->api->call($call, DerivedRoleRuleRead::read(...));
    }

    /**
     * Deletes a role derivation.
     *
     * @param string $resource The key or ID of the resource of the role that users get
     * @param string $role The key or ID of the role that users get
     * @param DerivedRoleRuleDelete $rule The role that users must have, its resource, and the
     *     relation between the two resources
     * @throws NotFoundException If there is no such resource, role or derivation, also if an earlier
     *     attempt of this call may have deleted the derivation
     * @throws PermitException If the call fails
     */
    public function deleteRoleDerivation(
        string $resource,
        string $role,
        DerivedRoleRuleDelete $rule,
    ): void {
        $route = Route::delete('delete_implicit_grant', self::DERIVATIONS);
        $this->api->run(Call::inScope($route, $resource, $role)->withBody('rule', $rule));
    }

    /**
     * Replaces the conditions for all derivations of a role, including those that it gets later.
     *
     * @param string $resource The key or ID of the resource of the role that users get
     * @param string $role The key or ID of the role that users get
     * @param RoleDerivationSettings $conditions The new conditions
     * @return RoleDerivationSettings The conditions after the change
     * @throws NotFoundException If there is no such resource or role
     * @throws PermitException If the call fails
     */
    public function updateRoleDerivationConditions(
        string $resource,
        string $role,
        RoleDerivationSettings $conditions,
    ): RoleDerivationSettings {
        $route = Route::put(
            'update_implicit_grants_conditions',
            self::DERIVATIONS . '/conditions',
        );
        $call = Call::inScope($route, $resource, $role)->withBody('conditions', $conditions);

        return $this->api->call($call, RoleDerivationSettings::read(...));
    }

    private static function listing(string $resource): Call
    {
        return Call::inScope(Route::get('list_resource_roles', self::ROLES), $resource);
    }

    /** @param array<array-key, mixed> $permissions */
    private function changePermissions(
        Route $route,
        string $resource,
        string $role,
        array $permissions,
    ): ResourceRoleRead {
        $permissions = Arguments::texts('permissions', $permissions);
        $call = Call::inScope($route, $resource, $role)
            ->withBody('body', ['permissions' => $permissions]);

        return $this->api->call($call, ResourceRoleRead::read(...));
    }

    /**
     * Reads the roles in the field `roles`: a list, or a page of it.
     *
     * @return list<ResourceRoleRead>
     */
    private static function readRoles(#[\SensitiveParameter] mixed $value, string $path): array
    {
        return Read::fields($value, $path)
            ->required('roles', Read::items(ResourceRoleRead::read(...)));
    }
}
