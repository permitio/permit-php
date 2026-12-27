<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ApiException;
use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Exception\ValidationException;
use Permit\Filter\ConditionSetFilter;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Query;
use Permit\Internal\Http\Route;
use Permit\Internal\Json\Read;
use Permit\Model\ConditionSetCreate;
use Permit\Model\ConditionSetRead;
use Permit\Model\ConditionSetType;
use Permit\Model\ConditionSetUpdate;
use Permit\NotSet;
use Permit\Page;
use Permit\Paged;

/**
 * The condition sets of an environment. A user set holds the users, and a resource set the
 * resources, whose attributes match its conditions. A rule gives a user set a permission on a
 * resource set, see {@see ConditionSetRulesService::create()}.
 *
 * A set can have a parent of the same type, and for the same resource. It then holds only what
 * matches its own conditions and those of all sets above it.
 */
final readonly class ConditionSetsService
{
    private const string SETS = '/v2/schema/{proj_id}/{env_id}/condition_sets';
    private const string SET = self::SETS . '/{condition_set_id}';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the condition sets. The API leaves out the sets that it makes itself for
     * roles and resources. {@see ConditionSetsService::get()} can read them.
     *
     * @param ConditionSetFilter|null $filter Which condition sets to list. Null lists all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many condition sets a page has, up to 100. Null leaves it to the
     *     API, which then gives 30.
     * @param bool $includeTotalCount Whether to ask for {@see Page::$totalCount}, which is null
     *     without this. The API marks its parameter for this as deprecated.
     * @return Page<ConditionSetRead>
     * @throws PermitException If the call fails
     */
    public function list(
        ?ConditionSetFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
        bool $includeTotalCount = false,
    ): Page {
        return $this->api->list(
            self::listing($filter, $includeTotalCount),
            ConditionSetRead::read(...),
            $page,
            $perPage,
        );
    }

    /**
     * Returns all condition sets that match, without those that
     * {@see ConditionSetsService::list()} leaves out. Only reading them sends requests, one for
     * each page.
     *
     * @param ConditionSetFilter|null $filter Which condition sets to list. Null lists all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many condition sets a request reads. Null and any number above
     *     100 mean 100.
     * @return Paged<ConditionSetRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(
        ?ConditionSetFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Paged {
        return $this->api->all(
            self::listing($filter),
            ConditionSetRead::read(...),
            $page,
            $perPage,
        );
    }

    /**
     * Reads a condition set.
     *
     * @param string $conditionSet The key or ID of the condition set
     * @throws NotFoundException If there is no such condition set
     * @throws PermitException If the call fails
     */
    public function get(string $conditionSet): ConditionSetRead
    {
        $call = Call::inScope(Route::get('get_condition_set', self::SET), $conditionSet);

        return $this->api->call($call, ConditionSetRead::read(...));
    }

    /**
     * Creates a condition set. To put it under a parent, give the ID of the parent and not its key,
     * which the API answers with an error.
     *
     * The API refuses a condition set that has no conditions. It answers with status 400, so this
     * throws a plain {@see ApiException} and not a {@see ValidationException}.
     *
     * The API also stores some conditions that it cannot apply, and this call does not report it. A
     * later {@see ConditionSetsService::get()} can name the problem, in
     * {@see ConditionSetRead::$renderIssue}.
     *
     * @param ConditionSetCreate $conditionSet The condition set to create
     * @return ConditionSetRead The condition set as the API stored it
     * @throws \InvalidArgumentException If a user set has a resource. A set without a type is a
     *     user set.
     * @throws ConflictException If there is already a condition set or a role with this key
     * @throws NotFoundException If there is no such resource or parent
     * @throws ApiException With status 406 if the parent has another type or resource
     * @throws ValidationException If the API does not accept the conditions.
     *     {@see ApiException::$additionalInfo} can hold a report for each problem.
     * @throws PermitException If the call fails
     */
    public function create(ConditionSetCreate $conditionSet): ConditionSetRead
    {
        $isUserSet = \in_array(
            $conditionSet->type,
            [NotSet::Value, ConditionSetType::Userset, ConditionSetType::Userset->value],
            true,
        );
        if ($isUserSet && $conditionSet->resourceId !== NotSet::Value) {
            throw new \InvalidArgumentException(
                'conditionSet is a user set and has a resourceId, which only a resource set has.'
                    . ' Set the type resourceset, or leave out resourceId.',
            );
        }
        $call = Call::inScope(Route::post('create_condition_set', self::SETS))
            ->withBody('conditionSet', $conditionSet);

        return $this->api->call($call, ConditionSetRead::read(...));
    }

    /**
     * Changes a condition set. Fields that the update leaves out stay as they are, and each field
     * that it has replaces the whole old value. A parent is given by its ID and not its key.
     *
     * The API also stores some conditions that it cannot apply, and this call does not report it.
     * Checks then use the conditions from before this update until you correct them. A later
     * {@see ConditionSetsService::get()} can name the problem, in
     * {@see ConditionSetRead::$renderIssue}.
     *
     * So do not empty the conditions to take access away. The API cannot apply an empty map, nor an
     * empty group in a user set without a parent, and the users keep their access. A set with a
     * parent and an empty group matches all that the parent matches. To take access away, delete
     * the rules of the set with {@see ConditionSetRulesService::delete()}, or delete the set.
     *
     * @param string $conditionSet The key or ID of the condition set
     * @param ConditionSetUpdate $update The changes
     * @return ConditionSetRead The condition set after the change
     * @throws NotFoundException If there is no such condition set or parent
     * @throws ApiException With status 406 if the parent has another type or resource, or is the
     *     condition set itself or a set below it
     * @throws ValidationException If the API does not accept the conditions.
     *     {@see ApiException::$additionalInfo} can hold a report for each problem.
     * @throws PermitException If the call fails
     */
    public function update(string $conditionSet, ConditionSetUpdate $update): ConditionSetRead
    {
        $call = Call::inScope(Route::patch('update_condition_set', self::SET), $conditionSet)
            ->withBody('update', $update);

        return $this->api->call($call, ConditionSetRead::read(...));
    }

    /**
     * Deletes a condition set with its rules. The API also deletes all sets below it, which
     * {@see ConditionSetsService::descendants()} returns, with their rules, so users can lose
     * access.
     *
     * @param string $conditionSet The key or ID of the condition set
     * @throws NotFoundException If there is no such condition set, unless an earlier attempt of
     *     this call may have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(string $conditionSet): void
    {
        $route = Route::delete('delete_condition_set', self::SET);
        $this->api->run(Call::inScope($route, $conditionSet));
    }

    /**
     * Reads the parent of a condition set, the parent of the parent, and so on. The API gives all
     * of them in one reply.
     *
     * @param string $conditionSet The key or ID of the condition set
     * @return list<ConditionSetRead> The condition sets, from the parent up
     * @throws NotFoundException If there is no such condition set
     * @throws PermitException If the call fails
     */
    public function ancestors(string $conditionSet): array
    {
        $route = Route::get('get_condition_set_ancestors', self::SET . '/ancestors');

        return $this->api->call(
            Call::inScope($route, $conditionSet),
            Read::listOf(ConditionSetRead::read(...)),
        );
    }

    /**
     * Reads the condition sets whose parent is a condition set, their own children, and so on. The
     * API gives all of them in one reply.
     *
     * @param string $conditionSet The key or ID of the condition set
     * @return list<ConditionSetRead> The condition sets, in the order of the API
     * @throws NotFoundException If there is no such condition set
     * @throws PermitException If the call fails
     */
    public function descendants(string $conditionSet): array
    {
        $route = Route::get('get_condition_set_descendants', self::SET . '/descendants');

        return $this->api->call(
            Call::inScope($route, $conditionSet),
            Read::listOf(ConditionSetRead::read(...)),
        );
    }

    private static function listing(
        ?ConditionSetFilter $filter,
        bool $includeTotalCount = false,
    ): Call {
        $count = Query::of(['include_total_count' => $includeTotalCount ? true : NotSet::Value]);

        return Call::inScope(Route::get('list_condition_sets', self::SETS))
            ->withQuery(($filter ?? new ConditionSetFilter())->query()->and($count));
    }
}
