<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Internal\Arguments;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Query;
use Permit\Internal\Http\Route;
use Permit\Model\PolicyGuardRuleCreate;
use Permit\Model\PolicyGuardRuleItem;
use Permit\Model\PolicyGuardRuleRead;
use Permit\Model\PolicyGuardScopeAssociate;
use Permit\Model\PolicyGuardScopeCreate;
use Permit\Model\PolicyGuardScopeRead;
use Permit\Model\TaskResultPolicyGuardScopeRead;
use Permit\Page;
use Permit\Paged;

/**
 * Policy guards, which set permissions for several projects at once and lock them there. A guard
 * scope names the projects, and its rules are the permissions.
 *
 * Guards belong to the organization of the API key. The project and the environment of the client
 * do not apply. The calls need an API key of the organization with admin access. With the key of a
 * project or an environment, {@see PolicyGuardsService::listScopes()} and
 * {@see PolicyGuardsService::allScopes()} give no scopes and no error, also when there is one. The
 * other calls then fail with a forbidden or a not-found error.
 *
 * Early access: the API can change, and this class with it, also in a minor release.
 */
final readonly class PolicyGuardsService
{
    private const string SCOPES = '/v2/policy_guards/scopes';
    private const string SCOPE = self::SCOPES . '/{policy_guard_scope_id}';
    private const string RULES = self::SCOPE . '/rules';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the guard scopes.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many guard scopes a page has, up to 100. Null leaves it to the
     *     API, which then gives 30.
     * @return Page<PolicyGuardScopeRead>
     * @throws PermitException If the call fails
     */
    public function listScopes(int $page = 1, ?int $perPage = null): Page
    {
        return $this->api->list(
            self::listingScopes(),
            PolicyGuardScopeRead::read(...),
            $page,
            $perPage,
        );
    }

    /**
     * Returns all guard scopes. Only reading them sends requests, one for each page.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many guard scopes a request reads. Null and any number above 100
     *     mean 100.
     * @return Paged<PolicyGuardScopeRead> A loop over it throws a PermitException if a request
     *     fails.
     */
    public function allScopes(int $page = 1, ?int $perPage = null): Paged
    {
        return $this->api->all(
            self::listingScopes(),
            PolicyGuardScopeRead::read(...),
            $page,
            $perPage,
        );
    }

    /**
     * Reads a guard scope.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $scope The key or ID of the guard scope
     * @throws NotFoundException If there is no such guard scope
     * @throws PermitException If the call fails
     */
    public function getScope(string $scope): PolicyGuardScopeRead
    {
        $call = Call::of(Route::get('get_policy_guard_scope', self::SCOPE), $scope);

        return $this->api->call($call, PolicyGuardScopeRead::read(...));
    }

    /**
     * Creates a guard scope. An organization has at most one.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param PolicyGuardScopeCreate $scope The guard scope to create
     * @return PolicyGuardScopeRead The guard scope as the API stored it
     * @throws NotFoundException If there is no such project
     * @throws ConflictException If the organization already has a guard scope
     * @throws PermitException If the call fails
     */
    public function createScope(PolicyGuardScopeCreate $scope): PolicyGuardScopeRead
    {
        $call = Call::of(Route::post('create_policy_guard_scope', self::SCOPES))
            ->withBody('scope', $scope);

        return $this->api->call($call, PolicyGuardScopeRead::read(...));
    }

    /**
     * Deletes a guard scope. After this, no project of the organization is guarded. The permissions
     * that its rules gave stay in the projects, see {@see PolicyGuardsService::deleteRule()}.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $scope The key or ID of the guard scope
     * @throws NotFoundException If there is no such guard scope, unless an earlier attempt of this
     *     call may have deleted it
     * @throws PermitException If the call fails
     */
    public function deleteScope(string $scope): void
    {
        $this->api->run(Call::of(Route::delete('delete_policy_guard_scope', self::SCOPE), $scope));
    }

    /**
     * Adds a project to a guard scope. The API does this in a task. Check
     * {@see TaskResultPolicyGuardScopeRead::$status} of the reply: a task that failed, or is not
     * done when the wait ends, does not throw.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $scope The key or ID of the guard scope
     * @param PolicyGuardScopeAssociate $project The project to add, by its key or ID
     * @param float $wait How many seconds the API waits for the task, at most 60. With 0, it
     *     replies at once. The wait is added to the time limit of the call.
     * @return TaskResultPolicyGuardScopeRead The task, with the guard scope if it is done.
     *     {@see PolicyGuardsService::getScope()} gives the projects of the scope, and this one does
     *     not.
     * @throws \InvalidArgumentException If the wait is below 0 or above 60
     * @throws NotFoundException If there is no such guard scope or project
     * @throws ConflictException If the guard scope already has the project
     * @throws PermitException If the call fails
     */
    public function associateProject(
        string $scope,
        PolicyGuardScopeAssociate $project,
        float $wait = 0.0,
    ): TaskResultPolicyGuardScopeRead {
        $route = Route::post('associate_policy_guard_scope', self::SCOPE . '/associate');

        return $this->runTask(Call::of($route, $scope)->withBody('project', $project), $wait);
    }

    /**
     * Removes a project from a guard scope. The permissions that the rules gave stay in the
     * project, see {@see PolicyGuardsService::deleteRule()}.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $scope The key or ID of the guard scope
     * @param PolicyGuardScopeAssociate $project The project to remove, by its key or ID
     * @throws NotFoundException If there is no such guard scope or project, also if an earlier
     *     attempt of this call may have removed it
     * @throws PermitException If the call fails
     */
    public function disassociateProject(string $scope, PolicyGuardScopeAssociate $project): void
    {
        $route = Route::delete('disassociate_policy_guard_scope', self::SCOPE . '/disassociate');
        $this->api->run(Call::of($route, $scope)->withBody('project', $project));
    }

    /**
     * Reads one page of the rules of a guard scope.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $scope The key or ID of the guard scope
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many rules a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<PolicyGuardRuleRead>
     * @throws NotFoundException If there is no such guard scope
     * @throws PermitException If the call fails
     */
    public function listRules(string $scope, int $page = 1, ?int $perPage = null): Page
    {
        return $this->api->list(
            self::listingRules($scope),
            PolicyGuardRuleRead::read(...),
            $page,
            $perPage,
        );
    }

    /**
     * Returns all rules of a guard scope. Only reading them sends requests, one for each page.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $scope The key or ID of the guard scope
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many rules a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<PolicyGuardRuleRead> A loop over it throws a PermitException if a request
     *     fails.
     */
    public function allRules(string $scope, int $page = 1, ?int $perPage = null): Paged
    {
        return $this->api->all(
            self::listingRules($scope),
            PolicyGuardRuleRead::read(...),
            $page,
            $perPage,
        );
    }

    /**
     * Creates a rule, which allows or denies a permission in every project of the guard scope and
     * locks it there. The API does this in a task. Check
     * {@see TaskResultPolicyGuardScopeRead::$status} of the reply: a task that failed, or is not
     * done when the wait ends, does not throw.
     *
     * Permit applies the rule to the environments in a background task, which can end after the
     * reply. Before you rely on the rule, check that the permission is as you want it in each
     * environment of the projects, for example with {@see RolesService::get()} for a role or with
     * {@see ConditionSetRulesService::list()} for a user set.
     *
     * The rule needs a role or a user set, not both, also if it has a resource set. Use only
     * letters, digits, `-` and `_` in its keys and in the names of its attributes. Give the name of
     * an attribute alone, without `user.` or `resource.` before it, as
     * {@see \Permit\Model\PolicyGuardConditionSet} says.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $scope The key or ID of the guard scope
     * @param PolicyGuardRuleCreate $rule The rule to create
     * @param float $wait How many seconds the API waits for the task, at most 60. With 0, it
     *     replies at once. The wait is added to the time limit of the call.
     * @return TaskResultPolicyGuardScopeRead The task, with the guard scope if it is done.
     *     {@see PolicyGuardsService::getScope()} gives the projects of the scope, and this one does
     *     not.
     * @throws \InvalidArgumentException If the wait is below 0 or above 60
     * @throws NotFoundException If there is no such guard scope
     * @throws ConflictException If the scope already has this rule, also with another
     *     {@see PolicyGuardRuleCreate::$isAllowed}, or one that only has a set more. Delete that
     *     rule first.
     * @throws PermitException If the call fails
     */
    public function createRule(
        string $scope,
        PolicyGuardRuleCreate $rule,
        float $wait = 0.0,
    ): TaskResultPolicyGuardScopeRead {
        $route = Route::post('create_policy_guard_rule', self::RULES);

        return $this->runTask(Call::of($route, $scope)->withBody('rule', $rule), $wait);
    }

    /**
     * Deletes the rule for a permission. Name the role, or both the user set and the resource set,
     * as the rule has them. If a set is left out, the API can delete a rule that has one.
     *
     * This does not undo what the rule did. A permission that it gave stays in the projects. To
     * take it away, use {@see RolesService::removePermissions()} or
     * {@see ConditionSetRulesService::delete()} in each environment.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $scope The key or ID of the guard scope
     * @param PolicyGuardRuleItem $rule The permission, with the role or the sets of the rule
     * @throws NotFoundException If there is no such guard scope or rule, also if an earlier attempt
     *     of this call may have deleted the rule
     * @throws PermitException If the call fails
     */
    public function deleteRule(string $scope, PolicyGuardRuleItem $rule): void
    {
        $route = Route::delete('delete_policy_guard_rule', self::RULES);
        $this->api->run(Call::of($route, $scope)->withBody('rule', $rule));
    }

    private static function listingScopes(): Call
    {
        return Call::of(Route::get('list_policy_guard_scopes', self::SCOPES));
    }

    private static function listingRules(string $scope): Call
    {
        return Call::of(Route::get('list_policy_guard_rules', self::RULES), $scope);
    }

    /** Sends a change that the API makes in a task, and lets the API wait for the task. */
    private function runTask(Call $call, float $wait): TaskResultPolicyGuardScopeRead
    {
        $seconds = Arguments::wait('wait', $wait);
        $query = Query::of(['wait' => $seconds > 0.0 ? $seconds : null]);

        return $this->api->call(
            $call->withQuery($query)->withWait($seconds),
            TaskResultPolicyGuardScopeRead::read(...),
        );
    }
}
