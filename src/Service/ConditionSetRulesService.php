<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Filter\ConditionSetRuleFilter;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Route;
use Permit\Internal\Json\Read;
use Permit\Model\ConditionSetRuleCreate;
use Permit\Model\ConditionSetRuleRead;
use Permit\Model\ConditionSetRuleRemove;
use Permit\Page;
use Permit\Paged;

/**
 * The condition set rules of an environment. A rule gives the users of a user set a permission on
 * the resources of a resource set, see {@see ConditionSetsService::create()}.
 */
final readonly class ConditionSetRulesService
{
    private const string RULES = '/v2/facts/{proj_id}/{env_id}/set_rules';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the rules.
     *
     * @param ConditionSetRuleFilter|null $filter Which rules to list. Null lists all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many rules a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<ConditionSetRuleRead>
     * @throws PermitException If the call fails
     */
    public function list(
        ?ConditionSetRuleFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Page {
        return $this->api->list(
            self::listing($filter),
            ConditionSetRuleRead::read(...),
            $page,
            $perPage,
        );
    }

    /**
     * Returns all rules that match. Only reading them sends requests, one for each page.
     *
     * @param ConditionSetRuleFilter|null $filter Which rules to list. Null lists all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many rules a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<ConditionSetRuleRead> A loop over it throws a PermitException if a request
     *     fails.
     */
    public function all(
        ?ConditionSetRuleFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Paged {
        return $this->api->all(
            self::listing($filter),
            ConditionSetRuleRead::read(...),
            $page,
            $perPage,
        );
    }

    /**
     * Creates a rule. After a server error or a connection error, the rule may exist, and
     * {@see ConditionSetRulesService::list()} tells.
     *
     * @param ConditionSetRuleCreate $rule The user set, the permission and the resource set
     * @return list<ConditionSetRuleRead> The rules that the API created
     * @throws ConflictException If there is already such a rule
     * @throws NotFoundException If there is no such user set, resource set or action
     * @throws PermitException If the call fails
     */
    public function create(ConditionSetRuleCreate $rule): array
    {
        $call = Call::inScope(Route::post('assign_set_permissions', self::RULES))
            ->withBody('rule', $rule);

        return $this->api->call($call, Read::listOf(ConditionSetRuleRead::read(...)));
    }

    /**
     * Deletes a rule.
     *
     * @param ConditionSetRuleRemove $rule The user set, the permission and the resource set
     * @throws NotFoundException If there is no such rule, also if an earlier attempt of this call
     *     may have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(ConditionSetRuleRemove $rule): void
    {
        $call = Call::inScope(Route::delete('unassign_set_permissions', self::RULES))
            ->withBody('rule', $rule);
        $this->api->run($call);
    }

    private static function listing(?ConditionSetRuleFilter $filter): Call
    {
        return Call::inScope(Route::get('list_set_permissions', self::RULES))
            ->withQuery(($filter ?? new ConditionSetRuleFilter())->query());
    }
}
