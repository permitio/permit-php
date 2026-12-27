<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Filter\GroupFilter;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Resend;
use Permit\Internal\Http\Route;
use Permit\Model\GroupAddRole;
use Permit\Model\GroupAssignment;
use Permit\Model\GroupAssignUser;
use Permit\Model\GroupCreate;
use Permit\Model\GroupRead;
use Permit\Model\GroupRoleRead;
use Permit\Model\GroupUserRead;
use Permit\Model\GroupWithMembers;
use Permit\Page;
use Permit\Paged;

/**
 * The groups of an environment. The members of a group are users, and they get the roles that the
 * group has on objects. A group can join another group, and its members then get the roles of that
 * group too, see {@see GroupsService::joinGroup()}.
 *
 * A group is an object of a resource type, which is `group` unless {@see GroupsService::create()}
 * names another. The methods take a group as `support` for the type `group`, as `team:support` for
 * another type, or by its ID. The `$groupInstanceKey` of a returned group is the key without the
 * type. The lists of the users, roles, children and parents of a group take the key and not the ID.
 *
 * A group belongs to one tenant, and its users and roles are always assigned in that tenant.
 *
 * In those four lists, name a group with the key `direct` as `group:direct`. The API reads `direct`
 * alone as another operation.
 *
 * The API reads a key in the form of a UUID as an ID. If the key of a group has that form, put
 * `group:` in front of it too. Otherwise the API does not find the group, and the list of its users
 * is empty. Only a {@see GroupAssignment} always takes the key alone.
 */
final readonly class GroupsService
{
    private const string GROUPS = '/v2/schema/{proj_id}/{env_id}/groups';
    private const string DIRECT_GROUPS = self::GROUPS . '/direct';
    private const string DIRECT_GROUP = self::DIRECT_GROUPS . '/{group_instance_key}';
    private const string GROUP = self::GROUPS . '/{group_instance_key}';
    private const string USERS = self::GROUP . '/users';
    private const string USER = self::USERS . '/{user_id}';
    private const string ROLES = self::GROUP . '/roles';
    private const string JOINED_GROUP = self::GROUP . '/assign_group';
    private const string CHILDREN = self::GROUP . '/children';
    private const string PARENTS = self::GROUP . '/parents';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the groups.
     *
     * @param GroupFilter|null $filter Which groups to list. Null lists all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many groups a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<GroupRead>
     * @throws PermitException If the call fails
     */
    public function list(?GroupFilter $filter = null, int $page = 1, ?int $perPage = null): Page
    {
        return $this->api->list(self::listing($filter), GroupRead::read(...), $page, $perPage);
    }

    /**
     * Returns all groups that match. Only reading them sends requests, one for each page.
     *
     * @param GroupFilter|null $filter Which groups to list. Null lists all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many groups a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<GroupRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(?GroupFilter $filter = null, int $page = 1, ?int $perPage = null): Paged
    {
        return $this->api->all(self::listing($filter), GroupRead::read(...), $page, $perPage);
    }

    /**
     * Reads a group.
     *
     * @param string $group The key or ID of the group
     * @throws NotFoundException If there is no such group
     * @throws PermitException If the call fails
     */
    public function get(string $group): GroupRead
    {
        $call = Call::inScope(Route::get('get_direct_group', self::DIRECT_GROUP), $group);

        return $this->api->call($call, GroupRead::read(...));
    }

    /**
     * Creates a group. If the environment does not have its resource type yet, the API creates it.
     * If the type has no role `member`, the API also creates that role, without permissions.
     *
     * @param GroupCreate $group The group to create
     * @return GroupWithMembers The new group
     * @throws ConflictException If the group exists
     * @throws NotFoundException If the tenant does not exist
     * @throws PermitException If the call fails
     */
    public function create(GroupCreate $group): GroupWithMembers
    {
        $call = Call::inScope(Route::post('create_group', self::GROUPS))
            ->withBody('group', $group);

        return $this->api->call($call, GroupWithMembers::read(...));
    }

    /**
     * Deletes a group. Its members lose the roles that they had through it.
     *
     * If this was the last object of its resource type, the API also deletes the role `member` of
     * the type with the permissions that you gave it. {@see GroupsService::create()} makes the role
     * again, but without permissions.
     *
     * @param string $group The key or ID of the group
     * @throws NotFoundException If there is no such group, unless an earlier attempt of this call
     *     may have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(string $group): void
    {
        $this->api->run(Call::inScope(Route::delete('delete_group', self::GROUP), $group));
    }

    /**
     * Makes a user a member of a group.
     *
     * The tenant of the assignment is the tenant of the group, not one of the user. The API
     * requires it but does not use it: the user is always assigned in the tenant of the group.
     *
     * @param string $user The key or ID of the user
     * @param string $group The key or ID of the group
     * @param GroupAssignUser $assignment The tenant of the group
     * @return GroupWithMembers The group
     * @throws NotFoundException If there is no such group or user
     * @throws PermitException If the call fails
     */
    public function assignUserToGroup(
        string $user,
        string $group,
        GroupAssignUser $assignment,
    ): GroupWithMembers {
        $call = Call::inScope(Route::put('assign_user_to_group', self::USER), $group, $user)
            ->withBody('assignment', $assignment);

        return $this->api->call($call, GroupWithMembers::read(...));
    }

    /**
     * Removes a user from a group. Removing one who is not a member also succeeds. The tenant of
     * the assignment is the tenant of the group, as in {@see GroupsService::assignUserToGroup()}.
     *
     * @param string $user The key or ID of the user
     * @param string $group The key or ID of the group
     * @param GroupAssignUser $assignment The tenant of the group
     * @throws NotFoundException If there is no such group or user
     * @throws PermitException If the call fails
     */
    public function removeUserFromGroup(
        string $user,
        string $group,
        GroupAssignUser $assignment,
    ): void {
        $route = Route::delete('remove_user_from_group', self::USER);
        $this->api->run(
            Call::inScope($route, $group, $user)->withBody('assignment', $assignment),
        );
    }

    /**
     * Reads one page of the users who are members of a group.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $group The key of the group, not its ID
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many users a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<GroupUserRead> The page, without users if there is no such group
     * @throws PermitException If the call fails
     */
    public function listUsers(string $group, int $page = 1, ?int $perPage = null): Page
    {
        $call = Call::inScope(Route::get('list_group_users', self::USERS), $group);

        return $this->api->list($call, GroupUserRead::read(...), $page, $perPage);
    }

    /**
     * Returns all users who are members of a group. Only reading them sends requests, one for each
     * page.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $group The key of the group, not its ID
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many users a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<GroupUserRead> The users, or none if there is no such group. A loop over it
     *     throws a PermitException if a request fails.
     */
    public function allUsers(string $group, int $page = 1, ?int $perPage = null): Paged
    {
        $call = Call::inScope(Route::get('list_group_users', self::USERS), $group);

        return $this->api->all($call, GroupUserRead::read(...), $page, $perPage);
    }

    /**
     * Gives a group a role on an object. The members of the group get the role. If the object does
     * not exist, the API creates it in the tenant of the group. Name the object by its key: the API
     * reads an ID here as the key of a new object.
     *
     * The tenant of the role is the tenant of the group. The API requires it but does not use it:
     * the role is always assigned in the tenant of the group.
     *
     * @param string $group The key or ID of the group
     * @param GroupAddRole $role The role, the object and the tenant of the group
     * @return GroupWithMembers The group
     * @throws ConflictException If the object is in another tenant than the group
     * @throws NotFoundException If there is no such group, role or resource type
     * @throws PermitException If the call fails
     */
    public function assignRoleToGroup(string $group, GroupAddRole $role): GroupWithMembers
    {
        $route = Route::post('assign_role_to_group', self::ROLES, Resend::IfFailed);
        $call = Call::inScope($route, $group)->withBody('role', $role);

        return $this->api->call($call, GroupWithMembers::read(...));
    }

    /**
     * Takes a role on an object from a group. The tenant of the role is the tenant of the group, as
     * in {@see GroupsService::assignRoleToGroup()}.
     *
     * If the group does not have the role, the call either succeeds or throws a NotFoundException,
     * depending on the roles of the other groups.
     *
     * @param string $group The key or ID of the group
     * @param GroupAddRole $role The role, the object and the tenant of the group
     * @throws NotFoundException If there is no such group, role or object. It can also mean that
     *     the group does not have the role, for example because an earlier attempt of this call
     *     took it from the group.
     * @throws PermitException If the call fails
     */
    public function removeRoleFromGroup(string $group, GroupAddRole $role): void
    {
        $route = Route::delete('remove_role_from_group', self::ROLES);
        $this->api->run(Call::inScope($route, $group)->withBody('role', $role));
    }

    /**
     * Reads one page of the roles that a group has on objects. To review or remove the access of a
     * group, see {@see GroupsService::allRoles()}.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $group The key of the group, not its ID
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many roles a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<GroupRoleRead>
     * @throws NotFoundException If there is no such group
     * @throws PermitException If the call fails
     */
    public function listRoles(string $group, int $page = 1, ?int $perPage = null): Page
    {
        $call = Call::inScope(Route::get('list_group_roles', self::ROLES), $group);

        return $this->api->list($call, GroupRoleRead::read(...), $page, $perPage);
    }

    /**
     * Returns all roles that a group has on objects. Only reading them sends requests, one for each
     * page.
     *
     * The groups that this group joined are not in this list, and their roles also count for its
     * members. To review or remove the access of a group, read
     * {@see RelationshipTuplesService::all()} with the group as the subject, such as
     * `group:support`. Each tuple names an object, or a group that this group joined.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $group The key of the group, not its ID
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many roles a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<GroupRoleRead> A loop over it throws a PermitException if a request fails.
     */
    public function allRoles(string $group, int $page = 1, ?int $perPage = null): Paged
    {
        $call = Call::inScope(Route::get('list_group_roles', self::ROLES), $group);

        return $this->api->all($call, GroupRoleRead::read(...), $page, $perPage);
    }

    /**
     * Lets a group join another group of the same resource type, so that its members get the roles
     * of the group that it joins, and not the reverse.
     *
     * For example, if `backend` joins `engineering`, the members of `backend` get the roles of
     * `engineering`. The members of `engineering` get nothing from `backend`. The API calls
     * `engineering` a child of `backend`, see {@see GroupsService::listChildren()}.
     *
     * If the reply is lost, the SDK does not send the request again, because the API refuses a
     * group that has joined already.
     *
     * @param string $member The key or ID of the group that joins, such as `backend`
     * @param GroupAssignment $group The group that it joins, such as `engineering`, by its ID or by
     *     its key without the resource type
     * @return GroupWithMembers The group that joins
     * @throws ConflictException If the group has joined the other one already
     * @throws NotFoundException If one of the groups does not exist
     * @throws PermitException If the call fails
     */
    public function joinGroup(string $member, GroupAssignment $group): GroupWithMembers
    {
        $route = Route::put('assign_group_to_group', self::JOINED_GROUP, Resend::IfRefused);
        $call = Call::inScope($route, $member)->withBody('group', $group);

        return $this->api->call($call, GroupWithMembers::read(...));
    }

    /**
     * Lets a group leave a group that it joined with {@see GroupsService::joinGroup()}. Its members
     * lose the roles that they had through that group. Leaving a group that it has not joined also
     * succeeds.
     *
     * @param string $member The key or ID of the group that leaves
     * @param GroupAssignment $group The group that it leaves, by its ID or by its key without the
     *     resource type
     * @throws NotFoundException If one of the groups does not exist, or no group of this resource
     *     type has ever joined another
     * @throws PermitException If the call fails
     */
    public function leaveGroup(string $member, GroupAssignment $group): void
    {
        $route = Route::delete('remove_group_from_group', self::JOINED_GROUP);
        $this->api->run(Call::inScope($route, $member)->withBody('group', $group));
    }

    /**
     * Reads one page of the children of a group: the groups that it has joined. The members of the
     * group get the roles of its children.
     *
     * Name a group from this list by its type and its key, such as `team:support`. Its `$id` is the
     * ID of the relationship between the two groups, not of the group.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $group The key of the group, not its ID
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many groups a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<GroupRead>
     * @throws NotFoundException If there is no such group
     * @throws PermitException If the call fails
     */
    public function listChildren(string $group, int $page = 1, ?int $perPage = null): Page
    {
        $call = Call::inScope(Route::get('list_group_children', self::CHILDREN), $group);

        return $this->api->list($call, GroupRead::read(...), $page, $perPage);
    }

    /**
     * Returns all children of a group: the groups that it has joined, as in
     * {@see GroupsService::listChildren()}. Only reading them sends requests, one for each page.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $group The key of the group, not its ID
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many groups a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<GroupRead> A loop over it throws a PermitException if a request fails.
     */
    public function allChildren(string $group, int $page = 1, ?int $perPage = null): Paged
    {
        $call = Call::inScope(Route::get('list_group_children', self::CHILDREN), $group);

        return $this->api->all($call, GroupRead::read(...), $page, $perPage);
    }

    /**
     * Reads one page of the parents of a group: the groups that have joined it. The members of the
     * parents get the roles of the group.
     *
     * Name a group from this list by its type and its key, such as `team:support`. Its `$id` is the
     * ID of the relationship between the two groups, not of the group.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $group The key of the group, not its ID
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many groups a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<GroupRead>
     * @throws NotFoundException If there is no such group
     * @throws PermitException If the call fails
     */
    public function listParents(string $group, int $page = 1, ?int $perPage = null): Page
    {
        $call = Call::inScope(Route::get('list_group_parents', self::PARENTS), $group);

        return $this->api->list($call, GroupRead::read(...), $page, $perPage);
    }

    /**
     * Returns all parents of a group: the groups that have joined it, as in
     * {@see GroupsService::listParents()}. Only reading them sends requests, one for each page.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $group The key of the group, not its ID
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many groups a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<GroupRead> A loop over it throws a PermitException if a request fails.
     */
    public function allParents(string $group, int $page = 1, ?int $perPage = null): Paged
    {
        $call = Call::inScope(Route::get('list_group_parents', self::PARENTS), $group);

        return $this->api->all($call, GroupRead::read(...), $page, $perPage);
    }

    private static function listing(?GroupFilter $filter): Call
    {
        return Call::inScope(Route::get('list_direct_group', self::DIRECT_GROUPS))
            ->withQuery(($filter ?? new GroupFilter())->query());
    }
}
