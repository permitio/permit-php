<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\ForbiddenException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Filter\RoleAssignmentFilter;
use Permit\Filter\UserFilter;
use Permit\Internal\Arguments;
use Permit\Internal\Facts;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Resend;
use Permit\Internal\Http\Route;
use Permit\Model\RoleAssignmentRead;
use Permit\Model\UserCreate;
use Permit\Model\UserRead;
use Permit\Model\UserRoleCreate;
use Permit\Model\UserRoleRemove;
use Permit\Model\UserUpdate;
use Permit\NotSet;
use Permit\Page;
use Permit\Paged;
use Permit\SyncPolicy;
use Permit\SyncWait;
use Permit\UserSyncResult;

/**
 * The users of an environment, and their roles. A method that acts on one user takes the key or the
 * ID of the user. To list or change the roles of several users, see {@see RoleAssignmentsService}.
 */
final readonly class UsersService
{
    private const string USERS = '/v2/facts/{proj_id}/{env_id}/users';
    private const string USER = self::USERS . '/{user_id}';
    private const string ROLES = self::USER . '/roles';
    private const string BULK = '/v2/facts/{proj_id}/{env_id}/bulk/users';

    /** The status of a sync that created the user. After an update it is 200. */
    private const int CREATED = 201;

    /** @internal */
    public function __construct(private Facts $facts) {}

    /**
     * Returns a copy of this service for {@see UsersService::create()},
     * {@see UsersService::update()}, {@see UsersService::sync()},
     * {@see UsersService::assignRole()} and {@see UsersService::unassignRole()}. The PDP container
     * then answers such a call only after the change reaches it. The other methods of the copy
     * throw a \LogicException, except {@see UsersService::getAssignedRoles()}, which does not use
     * the PDP. This service does not change.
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
     * Reads one page of the users.
     *
     * ```php
     * use Permit\Filter\UserFilter;
     *
     * $page = $permit->users()->list(new UserFilter(role: 'viewer'), page: 1, perPage: 50);
     *
     * echo count($page), ' of ', $page->totalCount, "\n";
     * foreach ($page as $user) {
     *     echo $user->key, "\n";
     * }
     * ```
     *
     * @param UserFilter|null $filter Which users to list. Null lists all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many users a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<UserRead>
     * @throws PermitException If the call fails
     */
    public function list(?UserFilter $filter = null, int $page = 1, ?int $perPage = null): Page
    {
        return $this->facts->list(self::listing($filter), UserRead::read(...), $page, $perPage);
    }

    /**
     * Returns all users that match. Only reading them sends requests, one for each page.
     *
     * ```php
     * foreach ($permit->users()->all() as $user) {
     *     echo $user->key, "\n";
     * }
     * ```
     *
     * @param UserFilter|null $filter Which users to list. Null lists all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many users a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<UserRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(?UserFilter $filter = null, int $page = 1, ?int $perPage = null): Paged
    {
        return $this->facts->all(self::listing($filter), UserRead::read(...), $page, $perPage);
    }

    /**
     * Reads a user.
     *
     * @param string $user The key or ID of the user
     * @throws NotFoundException If there is no such user
     * @throws PermitException If the call fails
     */
    public function get(string $user): UserRead
    {
        $call = Call::inScope(Route::get('get_user', self::USER), $user);

        return $this->facts->call($call, UserRead::read(...));
    }

    /**
     * Creates a user, with the role assignments that it has. This call can wait, see
     * {@see UsersService::waitForSync()}. The wait is for the user. A role can reach the PDP later,
     * such as one on a resource instance. To wait for a role, use
     * {@see UsersService::assignRole()}.
     *
     * @param UserCreate $user The user to create
     * @return UserRead The user as the API stored it
     * @throws ConflictException If there is already a user with this key, or a role assignment
     *     names a resource instance that is in another tenant
     * @throws NotFoundException If a role assignment names a role, a tenant or a resource that does
     *     not exist
     * @throws PermitException If the call fails
     */
    public function create(UserCreate $user): UserRead
    {
        $call = Call::inScope(Route::post('create_user', self::USERS)->thatWaits())
            ->withBody('user', $user);

        return $this->facts->call($call, UserRead::read(...));
    }

    /**
     * Changes a user. Fields that the update leaves out stay as they are, and new attributes
     * replace all old ones. This call can wait, see {@see UsersService::waitForSync()}.
     *
     * @param string $user The key or ID of the user
     * @param UserUpdate $update The changes
     * @return UserRead The user after the change
     * @throws NotFoundException If there is no such user
     * @throws PermitException If the call fails
     */
    public function update(string $user, UserUpdate $update): UserRead
    {
        $call = Call::inScope(Route::patch('update_user', self::USER)->thatWaits(), $user)
            ->withBody('update', $update);

        return $this->facts->call($call, UserRead::read(...));
    }

    /**
     * Deletes a user with everything that belongs to it, such as its role assignments.
     *
     * @param string $user The key or ID of the user
     * @throws NotFoundException If there is no such user, unless an earlier attempt of this call
     *     may have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(string $user): void
    {
        $this->facts->run(Call::inScope(Route::delete('delete_user', self::USER), $user));
    }

    /**
     * Creates a user, or updates the one with the same key. Use this when a user logs in, for
     * example. This call can wait, see {@see UsersService::waitForSync()}. The wait is for the
     * user. A role can reach the PDP later, such as one on a resource instance. To wait for a role,
     * use {@see UsersService::assignRole()}.
     *
     * Fields of an existing user that the new definition leaves out stay as they are, and new
     * attributes replace all old ones. The role assignments of the definition are added to those
     * that the user has. This never removes a role, see {@see UsersService::unassignRole()}.
     *
     * ```php
     * use Permit\Model\UserCreate;
     *
     * $result = $permit->users()->sync(new UserCreate('alice', email: 'alice@example.com'));
     *
     * echo $result->created ? 'Created' : 'Updated', "\n";
     * ```
     *
     * @param UserCreate $user The user to create or update
     * @return UserSyncResult The user after the change, and whether it is new
     * @throws ConflictException If a role assignment names a resource instance that is in another
     *     tenant
     * @throws NotFoundException If a role assignment names a role, a tenant or a resource that does
     *     not exist
     * @throws PermitException If the call fails
     */
    public function sync(UserCreate $user): UserSyncResult
    {
        // Two calls that create the same user at once can conflict. The next attempt updates it.
        $route = Route::put('replace_user', self::USER, Resend::IfFailedOrConflict)->thatWaits();
        $call = Call::inScope($route, $user->key)->withBody('user', $user);
        $answer = $this->facts->answer($call, UserRead::read(...));

        return new UserSyncResult($answer->value, created: $answer->status === self::CREATED);
    }

    /**
     * Assigns a role to a user, or returns the assignment that exists already. It needs a tenant, a
     * resource instance or both. With both, a resource instance that does not exist is created in
     * the tenant, unless it is given by its ID. This call can wait, see
     * {@see UsersService::waitForSync()}.
     *
     * ```php
     * use Permit\Model\UserRoleCreate;
     *
     * $permit->users()->assignRole('alice', new UserRoleCreate('viewer', tenant: 'acme'));
     * ```
     *
     * @param string $user The key or ID of the user
     * @param UserRoleCreate $role The role, and where the user gets it
     * @return RoleAssignmentRead The assignment as the API stored it
     * @throws ConflictException If the resource instance is in another tenant, or if another call
     *     for the same assignment runs at the same moment
     * @throws NotFoundException If there is no such user, role, tenant or resource instance
     * @throws PermitException If the call fails
     */
    public function assignRole(string $user, UserRoleCreate $role): RoleAssignmentRead
    {
        $resend = RoleAssignmentsService::assigning($role->role);
        $route = Route::post('assign_role_to_user', self::ROLES, $resend)->thatWaits();
        $call = Call::inScope($route, $user)->withBody('role', $role);

        return $this->facts->call($call, RoleAssignmentRead::read(...));
    }

    /**
     * Removes a role from a user. This call can wait, see {@see UsersService::waitForSync()}.
     *
     * @param string $user The key or ID of the user
     * @param UserRoleRemove $role The role, and where the user has it
     * @throws NotFoundException If the user does not have this role there, also if an earlier
     *     attempt of this call may have removed it
     * @throws PermitException If the call fails
     */
    public function unassignRole(string $user, UserRoleRemove $role): void
    {
        $route = Route::delete('unassign_role_from_user', self::ROLES)->thatWaits();

        $this->facts->run(Call::inScope($route, $user)->withBody('role', $role));
    }

    /**
     * Returns the role assignments of a user in all tenants or in one, with those on resource
     * instances. Only reading them sends requests, one for each page.
     *
     * This always asks the Permit API, even with the option factsViaPdp, which the other methods of
     * this service follow. To read them through the PDP, use
     * {@see RoleAssignmentsService::all()}.
     *
     * @param string $user The key or ID of the user
     * @param string|NotSet $tenant The key or ID of the tenant. Without it, that is all tenants.
     * @return Paged<RoleAssignmentRead> None if there is no such user or tenant. A loop over it
     *     throws a PermitException if a request fails.
     * @throws \InvalidArgumentException If the user or the tenant is blank
     */
    public function getAssignedRoles(string $user, string|NotSet $tenant = NotSet::Value): Paged
    {
        $filter = new RoleAssignmentFilter(
            users: [Arguments::text('user', $user)],
            tenants: $tenant instanceof NotSet ? $tenant : [Arguments::text('tenant', $tenant)],
        );

        return (new RoleAssignmentsService(new Facts($this->facts->api)))->all($filter);
    }

    /**
     * Creates users, as {@see UsersService::create()} does. If the call fails with an error of the
     * API, for example because one user exists already, it creates none of them.
     *
     * @param list<UserCreate> $users The users, at least one. The API limits how many one call
     *     takes, see <https://docs.permit.io/how-to/bulk-operations#bulk-limits>.
     * @throws ConflictException If there is already a user with one of the keys, or a role
     *     assignment names a resource instance that is in another tenant
     * @throws ForbiddenException If there are more users than the API allows in one call, or the
     *     API key may not create users
     * @throws NotFoundException If a role assignment names a role, a tenant or a resource that does
     *     not exist
     * @throws PermitException If the call fails
     */
    public function bulkCreate(array $users): void
    {
        $this->facts->run(self::saving(Route::post('bulk_create_users', self::BULK), $users));
    }

    /**
     * Creates each user that does not exist, and updates each one that does, as
     * {@see UsersService::sync()} does. Fields that a definition leaves out stay as they are, and
     * no role is removed. If the call fails with an error of the API, it changes nothing.
     *
     * @param list<UserCreate> $users The users, at least one, each key once. The API limits how
     *     many one call takes, see <https://docs.permit.io/how-to/bulk-operations#bulk-limits>.
     * @throws ConflictException If a role assignment names a resource instance that is in another
     *     tenant
     * @throws ForbiddenException If there are more users or role assignments than the API allows in
     *     one call, or the API key may not update users
     * @throws NotFoundException If a role assignment names a role, a tenant or a resource that does
     *     not exist
     * @throws PermitException If the call fails
     */
    public function bulkReplace(array $users): void
    {
        $this->facts->run(self::saving(Route::put('bulk_replace_users', self::BULK), $users));
    }

    /**
     * Deletes users with everything that belongs to them, such as their role assignments. Users
     * that do not exist are skipped, and the API does not say which or how many those were.
     *
     * @param list<string> $users The keys or IDs of the users, at least one. The API limits how
     *     many one call takes, see <https://docs.permit.io/how-to/bulk-operations#bulk-limits>.
     * @throws ForbiddenException If there are more users than the API allows in one call, or the
     *     API key may not delete users
     * @throws PermitException If the call fails
     */
    public function bulkDelete(array $users): void
    {
        $call = Call::inScope(Route::delete('bulk_delete_users', self::BULK))
            ->withBody('users', ['idents' => Arguments::texts('users', $users)]);

        $this->facts->run($call);
    }

    /** @param array<array-key, mixed> $users */
    private static function saving(Route $route, array $users): Call
    {
        return Call::inScope($route)->withBody('users', [
            'operations' => Arguments::models('users', UserCreate::class, $users),
        ]);
    }

    private static function listing(?UserFilter $filter): Call
    {
        return Call::inScope(Route::get('list_users', self::USERS))
            ->withQuery(($filter ?? new UserFilter())->query());
    }
}
