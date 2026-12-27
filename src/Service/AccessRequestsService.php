<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ForbiddenException;
use Permit\Exception\PermitException;
use Permit\Exception\UnauthorizedException;
use Permit\Filter\AccessRequestFilter;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Resend;
use Permit\Internal\Http\Route;
use Permit\Model\AccessRequestListItem;
use Permit\Model\AccessRequestRead;
use Permit\Model\AccessRequestReview;
use Permit\Model\AccessRequestReviewDeny;
use Permit\Model\AccessRequestUserCreate;
use Permit\NotSet;
use Permit\Page;
use Permit\Paged;

/**
 * The requests of users for access. The client uses its API key, and each method acts as the user
 * that it takes: the one who asks in {@see AccessRequestsService::create()} and
 * {@see AccessRequestsService::cancel()}, and the reviewer in
 * {@see AccessRequestsService::approve()} and {@see AccessRequestsService::deny()}. The methods of
 * `elements` do the same as the logged-in user.
 *
 * These methods fail with an unauthorized error also if the user or the tenant does not exist, or
 * the user is not in the tenant.
 *
 * Early access: the API can change, and this class with it, also in a minor release.
 */
final readonly class AccessRequestsService
{
    private const string REQUESTS = '/v2/facts/{proj_id}/{env_id}/access_requests'
        . '/{elements_config_id}/user/{user_id}/tenant/{tenant_id}';
    private const string REQUEST = self::REQUESTS . '/{access_request_id}';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the access requests that a user can see. A user with level 1 or 2 in the
     * configuration sees the requests of other users too. A user with level 3 sees only their own.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $user The key or ID of the user that the call acts as
     * @param string $tenant The key or ID of the tenant
     * @param AccessRequestFilter|null $filter Which access requests to list. Null lists all that
     *     the user can see.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many requests a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<AccessRequestListItem>
     * @throws UnauthorizedException If there is no such user or tenant, or the user is not in the
     *     tenant
     * @throws PermitException If the call fails
     */
    public function list(
        string $config,
        string $user,
        string $tenant,
        ?AccessRequestFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Page {
        $call = self::listing($config, $user, $tenant, $filter);

        return $this->api->list($call, AccessRequestListItem::read(...), $page, $perPage);
    }

    /**
     * Returns all access requests that a user can see and that match. Only reading them sends
     * requests, one for each page.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $user The key or ID of the user that the calls act as
     * @param string $tenant The key or ID of the tenant
     * @param AccessRequestFilter|null $filter Which access requests to list. Null lists all that
     *     the user can see.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many access requests are read at once. Null and any number above
     *     100 mean 100.
     * @return Paged<AccessRequestListItem> A loop over it throws a PermitException if a request
     *     fails.
     */
    public function all(
        string $config,
        string $user,
        string $tenant,
        ?AccessRequestFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Paged {
        $call = self::listing($config, $user, $tenant, $filter);

        return $this->api->all($call, AccessRequestListItem::read(...), $page, $perPage);
    }

    /**
     * Reads an access request. The API refuses this for a user who may not review it, also for the
     * one who made it. {@see AccessRequestsService::list()} returns the requests of that user.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $user The key or ID of the user that the call acts as
     * @param string $tenant The key or ID of the tenant
     * @param string $request The ID of the access request
     * @throws UnauthorizedException If there is no such user or tenant, or the user is not in the
     *     tenant
     * @throws PermitException If the call fails
     */
    public function get(
        string $config,
        string $user,
        string $tenant,
        string $request,
    ): AccessRequestRead {
        $route = Route::get('get_access_request', self::REQUEST);
        $call = Call::inScope($route, $config, $user, $tenant, $request);

        return $this->api->call($call, AccessRequestRead::read(...));
    }

    /**
     * Creates an access request for a user.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $user The key or ID of the user that the call acts as
     * @param string $tenant The key or ID of the tenant
     * @param AccessRequestUserCreate $request What the user asks for
     * @return AccessRequestRead The access request as the API stored it
     * @throws UnauthorizedException If there is no such user or tenant, or the user is not in the
     *     tenant
     * @throws PermitException If the call fails
     */
    public function create(
        string $config,
        string $user,
        string $tenant,
        AccessRequestUserCreate $request,
    ): AccessRequestRead {
        $route = Route::post('create_access_request', self::REQUESTS);
        $call = Call::inScope($route, $config, $user, $tenant)->withBody('request', $request);

        return $this->api->call($call, AccessRequestRead::read(...));
    }

    /**
     * Approves an access request, which gives the user who made it the role that they asked for, in
     * the tenant or on the resource instance of the request. To give another role, first change the
     * request with {@see ElementsService::updateAccessRequestReviewer()}.
     *
     * A reviewer is a user with level 1 in the configuration, or with level 2 if the role of the
     * request is not itself at level 1. The API refuses reviewers of their own request, and a
     * request that is not pending.
     *
     * After a ConnectionException or a ServerException the server may have done it. The client does
     * not send the request again, so read the status first.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $user The key or ID of the user that the call acts as
     * @param string $tenant The key or ID of the tenant
     * @param string $request The ID of the access request
     * @param AccessRequestReview $review What the reviewer says, without a role
     * @return AccessRequestRead The access request after the change
     * @throws \InvalidArgumentException If the review has a role
     * @throws UnauthorizedException If there is no such user or tenant, or the user is not in the
     *     tenant
     * @throws ForbiddenException If the user may not do this, or the request is not pending
     * @throws PermitException If the call fails
     */
    public function approve(
        string $config,
        string $user,
        string $tenant,
        string $request,
        AccessRequestReview $review,
    ): AccessRequestRead {
        $path = self::REQUEST . '/approve';
        $route = Route::put('approve_access_request', $path, Resend::IfRefused);
        $call = Call::inScope($route, $config, $user, $tenant, $request)
            ->withBody('review', self::approval($review));

        return $this->api->call($call, AccessRequestRead::read(...));
    }

    /**
     * Denies an access request. The users who can approve it can also deny it.
     *
     * After a ConnectionException or a ServerException the server may have done it. The client does
     * not send the request again, so read the status first.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $user The key or ID of the user that the call acts as
     * @param string $tenant The key or ID of the tenant
     * @param string $request The ID of the access request
     * @param AccessRequestReviewDeny $review What the reviewer says
     * @return AccessRequestRead The access request after the change
     * @throws UnauthorizedException If there is no such user or tenant, or the user is not in the
     *     tenant
     * @throws ForbiddenException If the user may not do this, or the request is not pending
     * @throws PermitException If the call fails
     */
    public function deny(
        string $config,
        string $user,
        string $tenant,
        string $request,
        AccessRequestReviewDeny $review,
    ): AccessRequestRead {
        $path = self::REQUEST . '/deny';
        $route = Route::put('deny_access_request', $path, Resend::IfRefused);
        $call = Call::inScope($route, $config, $user, $tenant, $request)
            ->withBody('review', $review);

        return $this->api->call($call, AccessRequestRead::read(...));
    }

    /**
     * Cancels an access request. Only the user who made it can do this, while it is pending, and
     * the API refuses a user who may not manage users in the Elements configuration. For such a
     * user, use {@see ElementsService::cancelAccessRequest()}.
     *
     * After a ConnectionException or a ServerException the server may have done it. The client does
     * not send the request again, so read the status first.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $user The key or ID of the user that the call acts as
     * @param string $tenant The key or ID of the tenant
     * @param string $request The ID of the access request
     * @return AccessRequestRead The access request after the change
     * @throws UnauthorizedException If there is no such user or tenant, or the user is not in the
     *     tenant
     * @throws ForbiddenException If the user may not do this, or the request is not pending
     * @throws PermitException If the call fails
     */
    public function cancel(
        string $config,
        string $user,
        string $tenant,
        string $request,
    ): AccessRequestRead {
        $path = self::REQUEST . '/cancel';
        $route = Route::put('cancel_access_request', $path, Resend::IfRefused);
        $call = Call::inScope($route, $config, $user, $tenant, $request);

        return $this->api->call($call, AccessRequestRead::read(...));
    }

    /**
     * Changes the review of an access request. The API has refused this call for every caller so
     * far, so expect a {@see ForbiddenException}.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $user The key or ID of the user that the call acts as
     * @param string $tenant The key or ID of the tenant
     * @param string $request The ID of the access request
     * @param AccessRequestReview $review What the reviewer says
     * @return AccessRequestRead The access request after the change
     * @throws UnauthorizedException If there is no such user or tenant, or the user is not in the
     *     tenant
     * @throws PermitException If the call fails
     */
    public function updateReviewer(
        string $config,
        string $user,
        string $tenant,
        string $request,
        AccessRequestReview $review,
    ): AccessRequestRead {
        $route = Route::patch('update_access_request_reviewer', self::REQUEST . '/reviewer');
        $call = Call::inScope($route, $config, $user, $tenant, $request)
            ->withBody('review', $review);

        return $this->api->call($call, AccessRequestRead::read(...));
    }

    /**
     * Returns the review of an approval. The API ignores a role in it, so this refuses one.
     *
     * @internal
     *
     * @throws \InvalidArgumentException If the review has a role
     */
    public static function approval(AccessRequestReview $review): AccessRequestReview
    {
        return $review->role === NotSet::Value
            ? $review
            : throw new \InvalidArgumentException(
                'review has a role, and approving gives the role of the request. Change that first'
                    . ' with updateAccessRequestReviewer() of elements.',
            );
    }

    private static function listing(
        string $config,
        string $user,
        string $tenant,
        ?AccessRequestFilter $filter,
    ): Call {
        return Call::inScope(
            Route::get('list_access_requests', self::REQUESTS),
            $config,
            $user,
            $tenant,
        )->withQuery(($filter ?? new AccessRequestFilter())->query());
    }
}
