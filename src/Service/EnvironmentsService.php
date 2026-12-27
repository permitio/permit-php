<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\ForbiddenException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Internal\Arguments;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Query;
use Permit\Internal\Http\Route;
use Permit\Model\EnvironmentCopy;
use Permit\Model\EnvironmentCreate;
use Permit\Model\EnvironmentRead;
use Permit\Model\EnvironmentUpdate;
use Permit\Model\EnvironmentWithStatistics;
use Permit\Model\TaskResultEnvironmentRead;
use Permit\Page;
use Permit\Paged;

/**
 * The environments of a project. The scope of the client does not matter here: each method takes
 * the project and the environment that it acts on.
 *
 * An API key of the organization works for every project, and the key of a project for the
 * environments of that project. The key of an environment works only for that environment, and
 * cannot create or copy one. A change needs a key with write or admin access.
 */
final readonly class EnvironmentsService
{
    private const string ENVIRONMENTS = '/v2/projects/{proj_id}/envs';
    private const string ENVIRONMENT = self::ENVIRONMENTS . '/{env_id}';
    private const string COPY = self::ENVIRONMENT . '/copy';
    private const string STARTED_COPY = self::COPY . '/async';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the environments of a project. The page is empty if there is no such
     * project, and leaves out the environments that the API key may not read.
     *
     * @param string $project The key or ID of the project
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many environments a page has, up to 100. Null leaves it to the
     *     API, which then gives 30.
     * @return Page<EnvironmentRead> The page, without a total count
     * @throws PermitException If the call fails
     */
    public function list(string $project, int $page = 1, ?int $perPage = null): Page
    {
        $read = EnvironmentRead::read(...);

        return $this->api->list(self::listing($project), $read, $page, $perPage);
    }

    /**
     * Returns all environments of a project that the API key may read. There are none if there is
     * no such project. Only reading them sends requests, one for each page.
     *
     * @param string $project The key or ID of the project
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many environments a request reads. Null and any number above 100
     *     mean 100.
     * @return Paged<EnvironmentRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(string $project, int $page = 1, ?int $perPage = null): Paged
    {
        $read = EnvironmentRead::read(...);

        return $this->api->all(self::listing($project), $read, $page, $perPage);
    }

    /**
     * Returns an environment.
     *
     * @param string $project The key or ID of the project
     * @param string $environment The key or ID of the environment
     * @throws NotFoundException If there is no such environment
     * @throws PermitException If the call fails
     */
    public function get(string $project, string $environment): EnvironmentRead
    {
        $route = Route::get('get_environment', self::ENVIRONMENT);

        return $this->api->call(
            Call::of($route, $project, $environment),
            EnvironmentRead::read(...),
        );
    }

    /**
     * Creates an environment.
     *
     * @param string $project The key or ID of the project
     * @param EnvironmentCreate $environment The environment to create
     * @return EnvironmentRead The new environment
     * @throws NotFoundException If there is no such project
     * @throws ConflictException If the project already has an environment with this key
     * @throws ForbiddenException If the API key may not create environments in the project
     * @throws PermitException If the call fails
     */
    public function create(string $project, EnvironmentCreate $environment): EnvironmentRead
    {
        $call = Call::of(Route::post('create_environment', self::ENVIRONMENTS), $project)
            ->withBody('environment', $environment);

        return $this->api->call($call, EnvironmentRead::read(...));
    }

    /**
     * Changes an environment. What the changes leave out stays as it is.
     *
     * @param string $project The key or ID of the project
     * @param string $environment The key or ID of the environment
     * @param EnvironmentUpdate $changes The new values of the fields to change
     * @return EnvironmentRead The environment after the changes
     * @throws NotFoundException If there is no such environment
     * @throws ForbiddenException If the API key may not change it, or a policy guard protects it
     * @throws PermitException If the call fails
     */
    public function update(
        string $project,
        string $environment,
        EnvironmentUpdate $changes,
    ): EnvironmentRead {
        $route = Route::patch('update_environment', self::ENVIRONMENT);
        $call = Call::of($route, $project, $environment)->withBody('changes', $changes);

        return $this->api->call($call, EnvironmentRead::read(...));
    }

    /**
     * Deletes an environment with all its data.
     *
     * @param string $project The key or ID of the project
     * @param string $environment The key or ID of the environment
     * @throws NotFoundException If there is no such environment, unless an earlier attempt of this
     *     call may have deleted it
     * @throws ForbiddenException If the API key may not delete it, or a policy guard protects it
     * @throws PermitException If the call fails
     */
    public function delete(string $project, string $environment): void
    {
        $route = Route::delete('delete_environment', self::ENVIRONMENT);

        $this->api->run(Call::of($route, $project, $environment));
    }

    /**
     * Returns an environment with its statistics, such as the number of users, and its PDPs. The
     * API key needs permission to change the environment. The PDPs come without their API keys.
     * {@see ApiKeysService::getEnvironmentKey()} returns the key of the environment.
     *
     * @param string $project The key or ID of the project
     * @param string $environment The key or ID of the environment
     * @throws NotFoundException If there is no such environment
     * @throws ForbiddenException If the API key may not change the environment
     * @throws PermitException If the call fails
     */
    public function stats(string $project, string $environment): EnvironmentWithStatistics
    {
        $route = Route::get('stats_environments', self::ENVIRONMENT . '/stats');

        return $this->api->call(
            Call::of($route, $project, $environment),
            EnvironmentWithStatistics::read(...),
        );
    }

    /**
     * Copies an environment into a new or an existing environment of the same project, and waits
     * for the end of the copy. A copy can take longer than the time limit of the client, and then
     * may still end. {@see EnvironmentsService::startCopy()} does not have this limit.
     *
     * It copies the policy: resources, roles, condition sets and their rules, relations and role
     * derivations. Without a scope it copies all of them. It does not copy users, tenants or role
     * assignments.
     *
     * A copy into an existing environment with the conflict strategy `overwrite` cannot be undone.
     * Objects with the same key get the values of the source. In the resources that it copies, it
     * also deletes what only the target has: attributes, actions with the permissions and rules on
     * them, and relations between these resources with their relationship tuples and role
     * derivations. Of the roles and condition sets that it copies, it deletes each permission on
     * these resources, and each rule between these sets, that the source does not have. A built-in
     * resource such as `__user` keeps its own, unless the scope names it. Resources and roles that
     * only the target has stay. So do condition sets, unless the copy sets
     * {@see EnvironmentCopy::$deleteTargetOnlyConditionSets}, which works with both strategies.
     *
     * The default strategy, `fail`, changes nothing if it finds a conflict. It does not copy custom
     * policy files into an existing environment. A role that both environments have is not a
     * conflict by itself. It gets the name and the description of the source, and each permission
     * that only the source has, so its users in the target can do more than before. It is a
     * conflict if its attributes have other values, or if it would lose a permission.
     *
     * @param string $project The key or ID of the project
     * @param string $environment The key or ID of the environment to copy from
     * @param EnvironmentCopy $copy The environment to copy into, and what to copy
     * @return EnvironmentRead The environment that was copied into
     * @throws NotFoundException If one of the environments does not exist
     * @throws ConflictException If the conflict strategy is `fail` and the target has a resource, a
     *     relation or a condition set of the copy, or a role that is a conflict, or for another
     *     conflict that the message names
     * @throws ForbiddenException If the API key may not copy, or a policy guard protects an object
     *     that the copy would change
     * @throws PermitException If the call fails
     */
    public function copy(
        string $project,
        string $environment,
        EnvironmentCopy $copy,
    ): EnvironmentRead {
        $route = Route::post('copy_environment', self::COPY);
        $call = Call::of($route, $project, $environment)->withBody('copy', $copy);

        return $this->api->call($call, EnvironmentRead::read(...));
    }

    /**
     * Starts a copy as {@see EnvironmentsService::copy()} does, which says what an existing target
     * loses, and does not wait for its end. Read the result with
     * {@see EnvironmentsService::getCopyResult()} until its status is no longer `processing`.
     *
     * With a wait, the API answers when the copy ends or the time is over.
     *
     * @param string $project The key or ID of the project
     * @param string $environment The key or ID of the environment to copy from
     * @param EnvironmentCopy $copy The environment to copy into, and what to copy
     * @param float|null $wait How many seconds the API waits for the end of the copy, up to 60.
     *     They are added to the time limit of the call. Null does not wait.
     * @return TaskResultEnvironmentRead The task. A copy that failed has the status `failure` and
     *     the error, and does not throw.
     * @throws \InvalidArgumentException If the wait is below 0 or above 60 seconds
     * @throws NotFoundException If one of the environments does not exist
     * @throws PermitException If the call fails
     */
    public function startCopy(
        string $project,
        string $environment,
        EnvironmentCopy $copy,
        ?float $wait = null,
    ): TaskResultEnvironmentRead {
        $route = Route::post('copy_environment_async', self::STARTED_COPY);
        $call = Call::of($route, $project, $environment)->withBody('copy', $copy);

        return $this->api->call(
            self::waiting($call, $wait),
            TaskResultEnvironmentRead::read(...),
        );
    }

    /**
     * Returns how far a copy is. With a wait, the API answers when the copy ends or the time is
     * over.
     *
     * @param string $project The key or ID of the project
     * @param string $environment The key or ID of the environment that the copy was started from
     * @param string $taskId The ID of the task that {@see EnvironmentsService::startCopy()}
     *     returned
     * @param float|null $wait How many seconds the API waits for the end of the copy, up to 60.
     *     They are added to the time limit of the call. Null does not wait.
     * @return TaskResultEnvironmentRead The task. A copy that failed has the status `failure` and
     *     the error, and does not throw.
     * @throws \InvalidArgumentException If the wait is below 0 or above 60 seconds
     * @throws NotFoundException If this environment has no such task. The API keeps a task for a
     *     limited time.
     * @throws PermitException If the call fails
     */
    public function getCopyResult(
        string $project,
        string $environment,
        string $taskId,
        ?float $wait = null,
    ): TaskResultEnvironmentRead {
        $route = Route::get(
            'get_copy_environment_async_result',
            self::STARTED_COPY . '/{task_id}/result',
        );
        $call = Call::of($route, $project, $environment, $taskId);

        return $this->api->call(
            self::waiting($call, $wait),
            TaskResultEnvironmentRead::read(...),
        );
    }

    private static function listing(string $project): Call
    {
        return Call::of(Route::get('list_environments', self::ENVIRONMENTS), $project);
    }

    private static function waiting(Call $call, ?float $wait): Call
    {
        if ($wait === null) {
            return $call;
        }
        $seconds = Arguments::wait('wait', $wait);

        return $call->withQuery(Query::of(['wait' => $seconds]))->withWait($seconds);
    }
}
