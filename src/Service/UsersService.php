<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Filter\UserFilter;
use Permit\Internal\Facts;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Resend;
use Permit\Internal\Http\Route;
use Permit\Model\UserCreate;
use Permit\Model\UserRead;
use Permit\Model\UserUpdate;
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

    /** The status of a sync that created the user. After an update it is 200. */
    private const int CREATED = 201;

    /** @internal */
    public function __construct(private Facts $facts) {}

    /**
     * Returns a copy of this service for {@see UsersService::create()},
     * {@see UsersService::update()} and {@see UsersService::sync()}. The PDP container then answers
     * such a call only after the change reaches it. The other methods of the copy throw a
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
     * Reads one page of the users.
     *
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
     * such as one on a resource instance.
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
     * user. A role can reach the PDP later, such as one on a resource instance.
     *
     * Fields of an existing user that the new definition leaves out stay as they are, and new
     * attributes replace all old ones. The role assignments of the definition are added to those
     * that the user has. This never removes a role.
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

    private static function listing(?UserFilter $filter): Call
    {
        return Call::inScope(Route::get('list_users', self::USERS))
            ->withQuery(($filter ?? new UserFilter())->query());
    }
}
