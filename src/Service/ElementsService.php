<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ForbiddenException;
use Permit\Exception\PermitException;
use Permit\Filter\ElementsAccessRequestFilter;
use Permit\Filter\OperationApprovalFilter;
use Permit\Internal\Arguments;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Resend;
use Permit\Internal\Http\Route;
use Permit\Model\AccessRequestListItem;
use Permit\Model\AccessRequestRead;
use Permit\Model\AccessRequestReview;
use Permit\Model\AccessRequestReviewDeny;
use Permit\Model\AccessRequestUserCreate;
use Permit\Model\ElementsLogin;
use Permit\Model\OperationApprovalListItem;
use Permit\Model\OperationApprovalRead;
use Permit\Model\OperationApprovalReview;
use Permit\Model\OperationApprovalUserCreate;
use Permit\Page;
use Permit\Paged;

/**
 * Permit Elements, the embedded user interfaces.
 *
 * {@see ElementsService::loginAs()} uses the API key. The other methods act as the logged-in user:
 * they send the token of that user in place of the API key, and the client does not keep it. The
 * token is `$login->elementsToken?->reveal()` of the reply. If these methods fail with an
 * unauthorized error, the token is not valid or no longer valid, so log the user in again.
 */
final readonly class ElementsService
{
    private const string CONFIG = '/v2/elements/{proj_id}/{env_id}/config/{elements_config_id}';
    private const string ACCESS_REQUESTS = self::CONFIG . '/access_requests';
    private const string ACCESS_REQUEST = self::ACCESS_REQUESTS . '/{access_request_id}';
    private const string APPROVALS = self::CONFIG . '/operation_approval';
    private const string APPROVAL = self::APPROVALS . '/{operation_approval_id}';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Logs a user in to Permit Elements, in one tenant. The environment is the one that the API key
     * belongs to; the scope of the client does not change it. The key must belong to an environment
     * and have write or admin access.
     *
     * The URL and the tokens of the reply log the user in, so do not log them.
     *
     * What your login route returns to the browser depends on the login method there. For `cookie`,
     * redirect to the URL. For `bearer` and `header`, return the JSON object `{"url": "..."}` with
     * the URL. For `supportsPrivateBrowser`, return the same object with the `elementsToken` as the
     * `url`.
     *
     * A login that the API refuses does not throw. The reply has `error` and `errorCode` set and no
     * token, so check them before you use the URL.
     *
     * @param string $user The key or ID of the user
     * @param string $tenant The key or ID of the tenant that the user can see
     * @return ElementsLogin The URL to send the user to, and the tokens of the session
     * @throws PermitException If the call fails
     */
    public function loginAs(string $user, string $tenant): ElementsLogin
    {
        $call = Call::of(Route::post('elements_login_as', '/v2/auth/elements_login_as'))
            ->withBody('login', [
                'tenant_id' => Arguments::noModel('tenant', $tenant),
                'user_id' => Arguments::noModel('user', $user),
            ]);

        return $this->api->call($call, ElementsLogin::read(...));
    }

    /**
     * Reads one page of the access requests that the user can see. A user with level 1 or 2 in the
     * configuration sees the requests of other users too. A user with level 3 sees only their own.
     *
     * To list the requests of one tenant, give that tenant in the filter, also if it is the one
     * that the user logged in to.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $elementsToken The text of {@see ElementsLogin::$elementsToken}, from the login
     *     of the user
     * @param ElementsAccessRequestFilter|null $filter Which access requests to list. Null lists all
     *     that the user can see.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many requests a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<AccessRequestListItem>
     * @throws PermitException If the call fails
     */
    public function listAccessRequests(
        string $config,
        #[\SensitiveParameter]
        string $elementsToken,
        ?ElementsAccessRequestFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Page {
        $call = self::listing($config, $elementsToken, $filter);

        return $this->api->list($call, AccessRequestListItem::read(...), $page, $perPage);
    }

    /**
     * Returns all access requests that the user can see and that match. Only reading them sends
     * requests, one for each page.
     *
     * To list the requests of one tenant, give that tenant in the filter, also if it is the one
     * that the user logged in to.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $elementsToken The text of {@see ElementsLogin::$elementsToken}, from the login
     *     of the user
     * @param ElementsAccessRequestFilter|null $filter Which access requests to list. Null lists all
     *     that the user can see.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many access requests are read at once. Null and any number above
     *     100 mean 100.
     * @return Paged<AccessRequestListItem> A loop over it throws a PermitException if a request
     *     fails.
     */
    public function allAccessRequests(
        string $config,
        #[\SensitiveParameter]
        string $elementsToken,
        ?ElementsAccessRequestFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Paged {
        $call = self::listing($config, $elementsToken, $filter);

        return $this->api->all($call, AccessRequestListItem::read(...), $page, $perPage);
    }

    /**
     * Reads an access request. The API refuses this for a user who may not review it, also for the
     * one who made it. {@see ElementsService::listAccessRequests()} returns the requests of that
     * user.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $elementsToken The text of {@see ElementsLogin::$elementsToken}, from the login
     *     of the user
     * @param string $request The ID of the access request
     * @throws PermitException If the call fails
     */
    public function getAccessRequest(
        string $config,
        #[\SensitiveParameter]
        string $elementsToken,
        string $request,
    ): AccessRequestRead {
        $route = Route::get('get_elements_access_request', self::ACCESS_REQUEST);
        $call = self::asUser($elementsToken, $route, $config, $request);

        return $this->api->call($call, AccessRequestRead::read(...));
    }

    /**
     * Creates an access request for the user.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $elementsToken The text of {@see ElementsLogin::$elementsToken}, from the login
     *     of the user
     * @param AccessRequestUserCreate $request What the user asks for
     * @return AccessRequestRead The access request as the API stored it
     * @throws PermitException If the call fails
     */
    public function createAccessRequest(
        string $config,
        #[\SensitiveParameter]
        string $elementsToken,
        AccessRequestUserCreate $request,
    ): AccessRequestRead {
        $route = Route::post('create_elements_access_request', self::ACCESS_REQUESTS);
        $call = self::asUser($elementsToken, $route, $config)->withBody('request', $request);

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
     * @param string $elementsToken The text of {@see ElementsLogin::$elementsToken}, from the login
     *     of the user
     * @param string $request The ID of the access request
     * @param AccessRequestReview $review What the reviewer says, without a role
     * @return AccessRequestRead The access request after the change
     * @throws \InvalidArgumentException If the review has a role
     * @throws ForbiddenException If the user may not do this, or the request is not pending
     * @throws PermitException If the call fails
     */
    public function approveAccessRequest(
        string $config,
        #[\SensitiveParameter]
        string $elementsToken,
        string $request,
        AccessRequestReview $review,
    ): AccessRequestRead {
        $path = self::ACCESS_REQUEST . '/approve';
        $route = Route::put('approve_elements_access_request', $path, Resend::IfRefused);
        $call = self::asUser($elementsToken, $route, $config, $request)
            ->withBody('review', AccessRequestsService::approval($review));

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
     * @param string $elementsToken The text of {@see ElementsLogin::$elementsToken}, from the login
     *     of the user
     * @param string $request The ID of the access request
     * @param AccessRequestReviewDeny $review What the reviewer says
     * @return AccessRequestRead The access request after the change
     * @throws ForbiddenException If the user may not do this, or the request is not pending
     * @throws PermitException If the call fails
     */
    public function denyAccessRequest(
        string $config,
        #[\SensitiveParameter]
        string $elementsToken,
        string $request,
        AccessRequestReviewDeny $review,
    ): AccessRequestRead {
        $path = self::ACCESS_REQUEST . '/deny';
        $route = Route::put('deny_elements_access_request', $path, Resend::IfRefused);
        $call = self::asUser($elementsToken, $route, $config, $request)
            ->withBody('review', $review);

        return $this->api->call($call, AccessRequestRead::read(...));
    }

    /**
     * Cancels an access request. Only the user who made it can do this, while it is pending.
     *
     * After a ConnectionException or a ServerException the server may have done it. The client does
     * not send the request again, so read the status first.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $elementsToken The text of {@see ElementsLogin::$elementsToken}, from the login
     *     of the user
     * @param string $request The ID of the access request
     * @return AccessRequestRead The access request after the change
     * @throws ForbiddenException If the user may not do this, or the request is not pending
     * @throws PermitException If the call fails
     */
    public function cancelAccessRequest(
        string $config,
        #[\SensitiveParameter]
        string $elementsToken,
        string $request,
    ): AccessRequestRead {
        $path = self::ACCESS_REQUEST . '/cancel';
        $route = Route::put('cancel_elements_access_request', $path, Resend::IfRefused);
        $call = self::asUser($elementsToken, $route, $config, $request);

        return $this->api->call($call, AccessRequestRead::read(...));
    }

    /**
     * Changes the comment of a pending access request, and the role that it asks for. If the review
     * has a role, {@see ElementsService::approveAccessRequest()} then gives that role. Only a user
     * who can approve the request with that role can do this.
     *
     * A review without a comment removes the earlier comment, here and when the request is approved
     * or denied. After a change of the role, {@see AccessRequestsService::list()} no longer returns
     * the request, but {@see ElementsService::listAccessRequests()} still does. Approving it then
     * does not call the webhook of the configuration.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $elementsToken The text of {@see ElementsLogin::$elementsToken}, from the login
     *     of the user
     * @param string $request The ID of the access request
     * @param AccessRequestReview $review What the reviewer says
     * @return AccessRequestRead The access request after the change
     * @throws ForbiddenException If the user may not do this, or the request is not pending
     * @throws PermitException If the call fails
     */
    public function updateAccessRequestReviewer(
        string $config,
        #[\SensitiveParameter]
        string $elementsToken,
        string $request,
        AccessRequestReview $review,
    ): AccessRequestRead {
        $path = self::ACCESS_REQUEST . '/reviewer';
        $route = Route::patch('update_elements_access_request_reviewer', $path);
        $call = self::asUser($elementsToken, $route, $config, $request)
            ->withBody('review', $review);

        return $this->api->call($call, AccessRequestRead::read(...));
    }

    /**
     * Reads one page of the operation approvals that the user can review, in the tenant that they
     * logged in to. It leaves out what the user asked for, unless they can review it too.
     *
     * There is no method that reads all pages, because a page can be empty before the last one. To
     * read them all, set $perPage, and read the next page while the number of the page times
     * $perPage is less than the `totalCount` of the page.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $elementsToken The text of {@see ElementsLogin::$elementsToken}, from the login
     *     of the user
     * @param OperationApprovalFilter|null $filter Which operation approvals to list. Null lists all
     *     that the user can review.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many approvals a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<OperationApprovalListItem>
     * @throws PermitException If the call fails
     */
    public function listOperationApprovals(
        string $config,
        #[\SensitiveParameter]
        string $elementsToken,
        ?OperationApprovalFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Page {
        $route = Route::get('list_operation_approvals', self::APPROVALS);
        $call = self::asUser($elementsToken, $route, $config)
            ->withQuery(($filter ?? new OperationApprovalFilter())->query());

        return $this->api->list($call, OperationApprovalListItem::read(...), $page, $perPage);
    }

    /**
     * Reads an operation approval, for the user who asked for it or for a reviewer.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $elementsToken The text of {@see ElementsLogin::$elementsToken}, from the login
     *     of the user
     * @param string $approval The ID of the operation approval
     * @throws PermitException If the call fails
     */
    public function getOperationApproval(
        string $config,
        #[\SensitiveParameter]
        string $elementsToken,
        string $approval,
    ): OperationApprovalRead {
        $route = Route::get('get_operation_approval', self::APPROVAL);
        $call = self::asUser($elementsToken, $route, $config, $approval);

        return $this->api->call($call, OperationApprovalRead::read(...));
    }

    /**
     * Creates an operation approval for the user. If the resource instance does not exist, the API
     * creates it, with a random key if the details name no instance.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $elementsToken The text of {@see ElementsLogin::$elementsToken}, from the login
     *     of the user
     * @param OperationApprovalUserCreate $approval What the user asks for
     * @return OperationApprovalRead The operation approval as the API stored it
     * @throws PermitException If the call fails
     */
    public function createOperationApproval(
        string $config,
        #[\SensitiveParameter]
        string $elementsToken,
        OperationApprovalUserCreate $approval,
    ): OperationApprovalRead {
        $route = Route::post('create_operation_approval', self::APPROVALS);
        $call = self::asUser($elementsToken, $route, $config)->withBody('approval', $approval);

        return $this->api->call($call, OperationApprovalRead::read(...));
    }

    /**
     * Approves an operation approval. This gives the user who asked for it the role `_Approved_` on
     * the resource instance, and they keep it until it is unassigned.
     *
     * A reviewer is a user with the role `_Reviewer_` on the resource instance. The API refuses
     * reviewers of their own request, and a request that is not pending.
     *
     * After a ConnectionException or a ServerException the server may have done it. The client does
     * not send the request again, so read the status first.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $elementsToken The text of {@see ElementsLogin::$elementsToken}, from the login
     *     of the user
     * @param string $approval The ID of the operation approval
     * @param OperationApprovalReview $review What the reviewer says
     * @return OperationApprovalRead The operation approval after the change
     * @throws ForbiddenException If the user may not do this, or the request is not pending
     * @throws PermitException If the call fails
     */
    public function approveOperationApproval(
        string $config,
        #[\SensitiveParameter]
        string $elementsToken,
        string $approval,
        OperationApprovalReview $review,
    ): OperationApprovalRead {
        $path = self::APPROVAL . '/approve';
        $route = Route::put('approve_operation_approval', $path, Resend::IfRefused);
        $call = self::asUser($elementsToken, $route, $config, $approval)
            ->withBody('review', $review);

        return $this->api->call($call, OperationApprovalRead::read(...));
    }

    /**
     * Denies an operation approval. The users who can approve it can also deny it.
     *
     * After a ConnectionException or a ServerException the server may have done it. The client does
     * not send the request again, so read the status first.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $elementsToken The text of {@see ElementsLogin::$elementsToken}, from the login
     *     of the user
     * @param string $approval The ID of the operation approval
     * @param OperationApprovalReview $review What the reviewer says
     * @return OperationApprovalRead The operation approval after the change
     * @throws ForbiddenException If the user may not do this, or the request is not pending
     * @throws PermitException If the call fails
     */
    public function denyOperationApproval(
        string $config,
        #[\SensitiveParameter]
        string $elementsToken,
        string $approval,
        OperationApprovalReview $review,
    ): OperationApprovalRead {
        $path = self::APPROVAL . '/deny';
        $route = Route::put('deny_operation_approval', $path, Resend::IfRefused);
        $call = self::asUser($elementsToken, $route, $config, $approval)
            ->withBody('review', $review);

        return $this->api->call($call, OperationApprovalRead::read(...));
    }

    /**
     * Cancels an operation approval. Only the user who asked for it can do this, while it is
     * pending.
     *
     * After a ConnectionException or a ServerException the server may have done it. The client does
     * not send the request again, so read the status first.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $elementsToken The text of {@see ElementsLogin::$elementsToken}, from the login
     *     of the user
     * @param string $approval The ID of the operation approval
     * @return OperationApprovalRead The operation approval after the change
     * @throws ForbiddenException If the user may not do this, or the request is not pending
     * @throws PermitException If the call fails
     */
    public function cancelOperationApproval(
        string $config,
        #[\SensitiveParameter]
        string $elementsToken,
        string $approval,
    ): OperationApprovalRead {
        $path = self::APPROVAL . '/cancel';
        $route = Route::put('cancel_operation_approval', $path, Resend::IfRefused);
        $call = self::asUser($elementsToken, $route, $config, $approval);

        return $this->api->call($call, OperationApprovalRead::read(...));
    }

    /**
     * Changes the comment of a pending operation approval. Only a reviewer can do this.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the Elements configuration
     * @param string $elementsToken The text of {@see ElementsLogin::$elementsToken}, from the login
     *     of the user
     * @param string $approval The ID of the operation approval
     * @param OperationApprovalReview $review What the reviewer says
     * @return OperationApprovalRead The operation approval after the change
     * @throws ForbiddenException If the user may not do this, or the request is not pending
     * @throws PermitException If the call fails
     */
    public function updateOperationApprovalReviewer(
        string $config,
        #[\SensitiveParameter]
        string $elementsToken,
        string $approval,
        OperationApprovalReview $review,
    ): OperationApprovalRead {
        $route = Route::patch('update_operation_approval_reviewer', self::APPROVAL . '/reviewer');
        $call = self::asUser($elementsToken, $route, $config, $approval)
            ->withBody('review', $review);

        return $this->api->call($call, OperationApprovalRead::read(...));
    }

    private static function listing(
        string $config,
        #[\SensitiveParameter]
        string $elementsToken,
        ?ElementsAccessRequestFilter $filter,
    ): Call {
        $route = Route::get('list_elements_access_requests', self::ACCESS_REQUESTS);

        return self::asUser($elementsToken, $route, $config)
            ->withQuery(($filter ?? new ElementsAccessRequestFilter())->query());
    }

    /** Returns a call that sends the token of a user in place of the API key. */
    private static function asUser(
        #[\SensitiveParameter]
        string $elementsToken,
        Route $route,
        string ...$keys,
    ): Call {
        return Call::inScope($route, ...$keys)
            ->withBearer(Arguments::token('elementsToken', $elementsToken));
    }
}
