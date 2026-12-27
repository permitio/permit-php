<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\ForbiddenException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Filter\RoleAssignmentFilter;
use Permit\Internal\Arguments;
use Permit\Internal\Facts;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Query;
use Permit\Internal\Http\Resend;
use Permit\Internal\Http\Route;
use Permit\Model\BulkRoleAssignmentReport;
use Permit\Model\BulkRoleUnassignmentReport;
use Permit\Model\MissingUserPolicy;
use Permit\Model\RoleAssignmentCreate;
use Permit\Model\RoleAssignmentDetailedRead;
use Permit\Model\RoleAssignmentRead;
use Permit\Model\RoleAssignmentRemove;
use Permit\NotSet;
use Permit\Page;
use Permit\Paged;
use Permit\SyncPolicy;
use Permit\SyncWait;

/**
 * The role assignments of an environment. An assignment gives a user a role in a tenant, or on one
 * resource instance.
 *
 * The first role in a tenant also makes the user a member of the tenant, and removing the last one
 * ends the membership.
 */
final readonly class RoleAssignmentsService
{
    private const string ASSIGNMENTS = '/v2/facts/{proj_id}/{env_id}/role_assignments';
    private const string DETAILED = self::ASSIGNMENTS . '/detailed';
    private const string BULK = self::ASSIGNMENTS . '/bulk';

    /** The most items that both lists accept for a page. */
    private const int MAX_PER_PAGE = 1000;

    /** The role with which the API only adds the user to the tenant. */
    private const string TENANT_ASSOCIATION = '__role_tenant_association';

    /** @internal */
    public function __construct(private Facts $facts) {}

    /**
     * Returns a copy of this service for {@see RoleAssignmentsService::assign()} and
     * {@see RoleAssignmentsService::unassign()}. The PDP container then answers such a call only
     * after the change reaches it. The other methods of the copy throw a \LogicException. This
     * service does not change.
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
     * Reads one page of the role assignments.
     *
     * @param RoleAssignmentFilter|null $filter Which role assignments to list. Null lists all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many assignments a page has, up to 1000. Null leaves it to the
     *     API, which then gives 30.
     * @param bool $includeTotalCount Whether to ask for the total count of the page, which is null
     *     without this. {@see RoleAssignmentsService::listDetailed()} always gives it. The API
     *     marks this parameter as deprecated.
     * @return Page<RoleAssignmentRead>
     * @throws NotFoundException If there is no such resource or resource instance to filter by
     * @throws PermitException If the call fails
     */
    public function list(
        ?RoleAssignmentFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
        bool $includeTotalCount = false,
    ): Page {
        $call = self::listing($filter);
        $total = Query::of(['include_total_count' => $includeTotalCount ? true : NotSet::Value]);

        return $this->facts->list(
            $call->withQuery($call->query->and($total)),
            RoleAssignmentRead::read(...),
            $page,
            $perPage,
        );
    }

    /**
     * Returns all role assignments that match. Only reading them sends requests, one for each page.
     *
     * @param RoleAssignmentFilter|null $filter Which role assignments to list. Null lists all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many assignments a request reads. Null and any number above 1000
     *     mean 1000.
     * @return Paged<RoleAssignmentRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(
        ?RoleAssignmentFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Paged {
        return $this->facts->all(
            self::listing($filter),
            RoleAssignmentRead::read(...),
            $page,
            $perPage,
            self::MAX_PER_PAGE,
        );
    }

    /**
     * Reads one page of the role assignments, with the details of the user, the role, the tenant
     * and the resource instance of each.
     *
     * @param RoleAssignmentFilter|null $filter Which role assignments to list. Null lists all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many assignments a page has, up to 1000. Null leaves it to the
     *     API, which then gives 30.
     * @return Page<RoleAssignmentDetailedRead>
     * @throws NotFoundException If there is no such resource or resource instance to filter by
     * @throws PermitException If the call fails
     */
    public function listDetailed(
        ?RoleAssignmentFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Page {
        return $this->facts->list(
            self::listingDetailed($filter),
            RoleAssignmentDetailedRead::read(...),
            $page,
            $perPage,
        );
    }

    /**
     * Returns all role assignments that match, with the details of the user, the role, the tenant
     * and the resource instance of each. Only reading them sends requests, one for each page.
     *
     * The API leaves an assignment out of its page if the user or the role no longer exists. A page
     * that has only such assignments is empty and ends the loop, although others can follow. This
     * is most likely with small pages, so keep the default of 1000, or use
     * {@see RoleAssignmentsService::all()}, which has these assignments too.
     *
     * @param RoleAssignmentFilter|null $filter Which role assignments to list. Null lists all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many assignments a request reads. Null and any number above 1000
     *     mean 1000.
     * @return Paged<RoleAssignmentDetailedRead> A loop over it throws a PermitException if a
     *     request fails.
     */
    public function allDetailed(
        ?RoleAssignmentFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Paged {
        return $this->facts->all(
            self::listingDetailed($filter),
            RoleAssignmentDetailedRead::read(...),
            $page,
            $perPage,
            self::MAX_PER_PAGE,
        );
    }

    /**
     * Assigns a role to a user, or returns the assignment that exists already. It needs a tenant, a
     * resource instance or both. With both, a resource instance that does not exist is created in
     * the tenant, unless it is given by its ID. This call can wait, see
     * {@see RoleAssignmentsService::waitForSync()}.
     *
     * @param RoleAssignmentCreate $assignment The assignment to create
     * @return RoleAssignmentRead The assignment as the API stored it
     * @throws ConflictException If the resource instance is in another tenant, or if another call
     *     for the same assignment runs at the same moment
     * @throws NotFoundException If there is no such user, role, tenant or resource instance
     * @throws PermitException If the call fails
     */
    public function assign(RoleAssignmentCreate $assignment): RoleAssignmentRead
    {
        $resend = self::assigning($assignment->role);
        $route = Route::post('assign_role', self::ASSIGNMENTS, $resend)->thatWaits();
        $call = Call::inScope($route)->withBody('assignment', $assignment);

        return $this->facts->call($call, RoleAssignmentRead::read(...));
    }

    /**
     * Removes a role from a user. This call can wait, see
     * {@see RoleAssignmentsService::waitForSync()}.
     *
     * @param RoleAssignmentRemove $assignment The assignment to remove
     * @throws NotFoundException If the user does not have this role there, also if an earlier
     *     attempt of this call may have removed it
     * @throws PermitException If the call fails
     */
    public function unassign(RoleAssignmentRemove $assignment): void
    {
        $route = Route::delete('unassign_role', self::ASSIGNMENTS)->thatWaits();

        $this->facts->run(Call::inScope($route)->withBody('assignment', $assignment));
    }

    /**
     * Assigns roles to users, as {@see RoleAssignmentsService::assign()} does, and sets what
     * happens to an assignment whose user does not exist. If the call fails with an error of the
     * API, it assigns nothing.
     *
     * With {@see MissingUserPolicy::Ignore}, the call succeeds even if it skips assignments.
     * Compare the count in the report with the number of assignments. The report does not say which
     * ones were skipped, and does not tell them from those that existed already. The API still
     * creates the resource instances of skipped assignments, if they do not exist.
     *
     * The client sends the request again after a server error or a lost reply. The count is that of
     * the last request, and leaves out what an earlier one assigned.
     *
     * @param list<RoleAssignmentCreate> $assignments The assignments, at least one. One on a
     *     resource instance that does not exist needs the key of a tenant, because the API does not
     *     take an ID here. The API limits how many one call takes, see
     *     <https://docs.permit.io/how-to/bulk-operations#bulk-limits>.
     * @param MissingUserPolicy|string $missingUsers Whether to fail, to skip the assignment or to
     *     create the user
     * @return BulkRoleAssignmentReport How many assignments are new
     * @throws ConflictException If a resource instance is in another tenant
     * @throws ForbiddenException If there are more assignments than the API allows in one call, or
     *     the API key may not assign roles
     * @throws NotFoundException If there is no such role or tenant, no resource instance with the
     *     given ID, or no such user with {@see MissingUserPolicy::Fail}
     * @throws PermitException If the call fails, for example with status 400 because there is no
     *     resource instance with the given key, and the assignment has no tenant
     */
    public function bulkAssign(
        array $assignments,
        MissingUserPolicy|string $missingUsers = MissingUserPolicy::Fail,
    ): BulkRoleAssignmentReport {
        $assignments = Arguments::models('assignments', RoleAssignmentCreate::class, $assignments);
        $call = Call::inScope(Route::post('bulk_assign_role', self::BULK, Resend::IfFailed))
            ->withQuery(Query::of(['missing_user_policy' => $missingUsers]))
            ->withBody('assignments', $assignments);

        return $this->facts->call($call, BulkRoleAssignmentReport::read(...));
    }

    /**
     * Removes roles from users. Assignments that do not exist are skipped, and the call still
     * succeeds. Compare the count in the report with the number of assignments. The report does not
     * say which ones were skipped.
     *
     * An assignment on a resource instance is skipped only if the instance exists. If the tenant of
     * one assignment does not have the instance, for example because it was deleted, the call
     * throws a NotFoundException and removes none of the roles. Deleting an instance also removes
     * the roles on it, so leave out assignments on deleted instances.
     *
     * The client sends the request again after a server error or a lost reply. The report then does
     * not count what an earlier request removed.
     *
     * @param list<RoleAssignmentRemove> $assignments The assignments, at least one. The API limits
     *     how many one call takes, see <https://docs.permit.io/how-to/bulk-operations#bulk-limits>.
     * @return BulkRoleUnassignmentReport How many assignments were removed
     * @throws ForbiddenException If there are more assignments than the API allows in one call, or
     *     the API key may not remove roles
     * @throws NotFoundException If a resource instance does not exist in the tenant of its
     *     assignment. The call then removes nothing.
     * @throws PermitException If the call fails
     */
    public function bulkUnassign(array $assignments): BulkRoleUnassignmentReport
    {
        $assignments = Arguments::models('assignments', RoleAssignmentRemove::class, $assignments);
        $call = Call::inScope(Route::delete('bulk_unassign_role', self::BULK))
            ->withBody('assignments', $assignments);

        return $this->facts->call($call, BulkRoleUnassignmentReport::read(...));
    }

    /**
     * Returns when a request that assigns a role can be sent again. The API accepts the same
     * assignment twice, but answers 409 if it has to add a user to a tenant twice. A second request
     * would then report the first one as a conflict.
     *
     * @internal
     */
    public static function assigning(string $role): Resend
    {
        return $role === self::TENANT_ASSOCIATION ? Resend::IfRefused : Resend::IfFailed;
    }

    private static function listing(?RoleAssignmentFilter $filter): Call
    {
        return Call::inScope(Route::get('list_role_assignments', self::ASSIGNMENTS))
            ->withQuery(($filter ?? new RoleAssignmentFilter())->query());
    }

    private static function listingDetailed(?RoleAssignmentFilter $filter): Call
    {
        return Call::inScope(Route::get('list_role_assignments_detailed', self::DETAILED))
            ->withQuery(($filter ?? new RoleAssignmentFilter())->query());
    }
}
