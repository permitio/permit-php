<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Filter\RelationshipTupleFilter;
use Permit\Internal\Arguments;
use Permit\Internal\Facts;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Resend;
use Permit\Internal\Http\Route;
use Permit\Model\RelationshipTupleCreate;
use Permit\Model\RelationshipTupleDelete;
use Permit\Model\RelationshipTupleDetailedRead;
use Permit\Model\RelationshipTupleRead;
use Permit\Page;
use Permit\Paged;
use Permit\SyncPolicy;
use Permit\SyncWait;

/**
 * The relationship tuples of an environment. A tuple connects two resource instances with a
 * relation: the subject `folder:f1` is the `parent` of the object `document:doc-1`. For the
 * relations themselves, see {@see ResourceRelationsService::create()}.
 */
final readonly class RelationshipTuplesService
{
    private const string TUPLES = '/v2/facts/{proj_id}/{env_id}/relationship_tuples';
    private const string DETAILED = self::TUPLES . '/detailed';
    private const string BULK = self::TUPLES . '/bulk';

    /** @internal */
    public function __construct(private Facts $facts) {}

    /**
     * Returns a copy of this service for {@see RelationshipTuplesService::create()}. The PDP
     * container then answers such a call only after the change reaches it. The other methods of the
     * copy throw a \LogicException. This service does not change.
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
     * Reads one page of the relationship tuples. The page has no total count. To count the tuples,
     * use {@see RelationshipTuplesService::listDetailed()} with one item on the page.
     *
     * @param RelationshipTupleFilter|null $filter Which relationship tuples to list. Null lists
     *     all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many tuples a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<RelationshipTupleRead>
     * @throws PermitException If the call fails
     */
    public function list(
        ?RelationshipTupleFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Page {
        $call = self::listing($filter);

        return $this->facts->list($call, RelationshipTupleRead::read(...), $page, $perPage);
    }

    /**
     * Returns all relationship tuples that match. Only reading them sends requests, one for each
     * page.
     *
     * @param RelationshipTupleFilter|null $filter Which relationship tuples to list. Null lists
     *     all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many tuples a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<RelationshipTupleRead> A loop over it throws a PermitException if a request
     *     fails.
     */
    public function all(
        ?RelationshipTupleFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Paged {
        $call = self::listing($filter);

        return $this->facts->all($call, RelationshipTupleRead::read(...), $page, $perPage);
    }

    /**
     * Reads one page of the relationship tuples, with the details of the subject, the relation, the
     * object and the tenant of each.
     *
     * @param RelationshipTupleFilter|null $filter Which relationship tuples to list. Null lists
     *     all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many tuples a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<RelationshipTupleDetailedRead>
     * @throws PermitException If the call fails
     */
    public function listDetailed(
        ?RelationshipTupleFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Page {
        $call = self::listingDetailed($filter);

        return $this->facts->list($call, RelationshipTupleDetailedRead::read(...), $page, $perPage);
    }

    /**
     * Returns all relationship tuples that match, with the details of the subject, the relation,
     * the object and the tenant of each. Only reading them sends requests, one for each page.
     *
     * @param RelationshipTupleFilter|null $filter Which relationship tuples to list. Null lists
     *     all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many tuples a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<RelationshipTupleDetailedRead> A loop over it throws a PermitException if a
     *     request fails.
     */
    public function allDetailed(
        ?RelationshipTupleFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Paged {
        $call = self::listingDetailed($filter);

        return $this->facts->all($call, RelationshipTupleDetailedRead::read(...), $page, $perPage);
    }

    /**
     * Creates a relationship tuple, or returns the one that exists already. A resource instance
     * that does not exist is created too. If neither exists, the tuple needs a tenant. This call
     * can wait, see {@see RelationshipTuplesService::waitForSync()}.
     *
     * If one of the two instances exists, the other is created in the tenant of that one, so give
     * that tenant or none. The returned tuple names the tenant.
     *
     * @param RelationshipTupleCreate $tuple The tuple to create
     * @return RelationshipTupleRead The tuple as the API stored it
     * @throws NotFoundException If the two resources do not have such a relation
     * @throws PermitException If the call fails, for example because the two instances are in
     *     different tenants
     */
    public function create(RelationshipTupleCreate $tuple): RelationshipTupleRead
    {
        // The API returns a tuple that exists already, so the same request can be sent again.
        $route = Route::post('create_relationship_tuple', self::TUPLES, Resend::IfFailed);
        $call = Call::inScope($route->thatWaits())->withBody('tuple', $tuple);

        return $this->facts->call($call, RelationshipTupleRead::read(...));
    }

    /**
     * Deletes a relationship tuple. If both instances exist but the tuple does not, this does
     * nothing.
     *
     * @param RelationshipTupleDelete $tuple The tuple to delete
     * @throws NotFoundException If there is no such subject, relation or object
     * @throws PermitException If the call fails
     */
    public function delete(RelationshipTupleDelete $tuple): void
    {
        $route = Route::delete('delete_relationship_tuple', self::TUPLES);

        $this->facts->run(Call::inScope($route)->withBody('tuple', $tuple));
    }

    /**
     * Creates relationship tuples, as {@see RelationshipTuplesService::create()} does. Those that
     * exist already stay as they are. If the call fails with an error of the API, it creates
     * nothing.
     *
     * @param list<RelationshipTupleCreate> $tuples The tuples, at least one and at most 1000. If
     *     neither instance of a tuple exists, it needs the key of a tenant, because the API does
     *     not take an ID here.
     * @throws NotFoundException If a tuple names a relation that does not exist
     * @throws PermitException If the call fails
     */
    public function bulkCreate(array $tuples): void
    {
        $models = Arguments::models('tuples', RelationshipTupleCreate::class, $tuples);
        // Tuples that exist already stay as they are, so the same request can be sent again.
        $route = Route::post('bulk_create_relationship_tuples', self::BULK, Resend::IfFailed);

        $this->facts->run(Call::inScope($route)->withBody('tuples', ['operations' => $models]));
    }

    /**
     * Deletes relationship tuples. Tuples that do not exist between two instances that do are
     * skipped.
     *
     * @param list<RelationshipTupleDelete> $tuples The tuples, at least one and at most 1000
     * @throws NotFoundException If a tuple names a subject, a relation or an object that does not
     *     exist. The call then deletes nothing.
     * @throws PermitException If the call fails
     */
    public function bulkDelete(array $tuples): void
    {
        $models = Arguments::models('tuples', RelationshipTupleDelete::class, $tuples);
        $route = Route::delete('bulk_delete_relationship_tuples', self::BULK);

        $this->facts->run(Call::inScope($route)->withBody('tuples', ['idents' => $models]));
    }

    private static function listing(?RelationshipTupleFilter $filter): Call
    {
        return Call::inScope(Route::get('list_relationship_tuples', self::TUPLES))
            ->withQuery(($filter ?? new RelationshipTupleFilter())->query());
    }

    private static function listingDetailed(?RelationshipTupleFilter $filter): Call
    {
        return Call::inScope(Route::get('list_relationship_tuples_detailed', self::DETAILED))
            ->withQuery(($filter ?? new RelationshipTupleFilter())->query());
    }
}
