<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ApiException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Filter\UserInviteFilter;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Route;
use Permit\Model\UserInviteApprove;
use Permit\Model\UserInviteCreate;
use Permit\Model\UserInviteRead;
use Permit\Model\UserInviteStatus;
use Permit\Model\UserInviteUpdate;
use Permit\Model\UserRead;
use Permit\Page;
use Permit\Paged;

/** The invites for people to become users with a role in a tenant. */
final readonly class UserInvitesService
{
    private const string INVITES = '/v2/facts/{proj_id}/{env_id}/user_invites';
    private const string INVITE = self::INVITES . '/{user_invite_id}';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the user invites.
     *
     * @param UserInviteFilter|null $filter Which invites to list. Null lists all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many invites a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<UserInviteRead>
     * @throws NotFoundException If the filter names a role or a tenant that does not exist
     * @throws PermitException If the call fails
     */
    public function list(
        ?UserInviteFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Page {
        return $this->api->list(self::listing($filter), UserInviteRead::read(...), $page, $perPage);
    }

    /**
     * Returns all user invites that match. Only reading them sends requests, one for each page.
     *
     * @param UserInviteFilter|null $filter Which invites to list. Null lists all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many invites a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<UserInviteRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(
        ?UserInviteFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Paged {
        return $this->api->all(self::listing($filter), UserInviteRead::read(...), $page, $perPage);
    }

    /**
     * Reads a user invite.
     *
     * @param string $invite The ID of the invite
     * @throws NotFoundException If there is no such invite
     * @throws PermitException If the call fails
     */
    public function get(string $invite): UserInviteRead
    {
        $call = Call::inScope(Route::get('get_user_invite', self::INVITE), $invite);

        return $this->api->call($call, UserInviteRead::read(...));
    }

    /**
     * Creates a user invite. The API stores it and sends no email.
     *
     * @param UserInviteCreate $invite The invite to create
     * @return UserInviteRead The invite as the API stored it
     * @throws PermitException If the call fails
     */
    public function create(UserInviteCreate $invite): UserInviteRead
    {
        $call = Call::inScope(Route::post('create_user_invite', self::INVITES))
            ->withBody('invite', $invite);

        return $this->api->call($call, UserInviteRead::read(...));
    }

    /**
     * Changes a user invite. The update needs the email, role, tenant and status, and must set or
     * clear the key, the names and the resource instance.
     *
     * The API only stores a new status. With {@see UserInviteStatus::Approved}, the invite counts
     * as approved, but there is no user and no role assignment. Use
     * {@see UserInvitesService::approve()} instead.
     *
     * @param string $invite The ID of the invite
     * @param UserInviteUpdate $update The changes
     * @return UserInviteRead The invite after the change
     * @throws NotFoundException If there is no such invite
     * @throws PermitException If the call fails
     */
    public function update(string $invite, UserInviteUpdate $update): UserInviteRead
    {
        $call = Call::inScope(Route::patch('update_user_invite', self::INVITE), $invite)
            ->withBody('update', $update);

        return $this->api->call($call, UserInviteRead::read(...));
    }

    /**
     * Deletes a user invite.
     *
     * @param string $invite The ID of the invite
     * @throws NotFoundException If there is no such invite, unless an earlier attempt of this call
     *     may have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(string $invite): void
    {
        $this->api->run(Call::inScope(Route::delete('delete_user_invite', self::INVITE), $invite));
    }

    /**
     * Approves a user invite. This creates the user, adds it to the tenant of the invite and
     * assigns it the role of the invite. If there is already a user with the key, the API uses that
     * user. If that user has another email or none, the API stores the email and the attributes of
     * the approval. If the user has the same email already, the API ignores the attributes without
     * an error. In that case, set them with {@see UsersService::update()}.
     *
     * @param string $invite The ID of the invite
     * @param UserInviteApprove $approval The key of the user, and the email, which must be that of
     *     the invite
     * @return UserRead The user, without the role that this call assigned.
     *     {@see UsersService::get()} returns the user with it. For a role on a resource instance,
     *     use {@see UsersService::getAssignedRoles()}.
     * @throws ApiException With status 400 if the invite is approved already, or if the email is
     *     not that of the invite. The message of this error does not repeat the text of the API,
     *     which can have personal data. {@see ApiException::$detail} has it.
     * @throws NotFoundException If there is no such invite
     * @throws PermitException If the call fails
     */
    public function approve(string $invite, UserInviteApprove $approval): UserRead
    {
        $route = Route::post('approve_user_invite', self::INVITE . '/approve');
        $call = Call::inScope($route, $invite)->withBody('approval', $approval);

        return $this->api->call($call, UserRead::read(...));
    }

    private static function listing(?UserInviteFilter $filter): Call
    {
        return Call::inScope(Route::get('list_user_invites', self::INVITES))
            ->withQuery(($filter ?? new UserInviteFilter())->query());
    }
}
