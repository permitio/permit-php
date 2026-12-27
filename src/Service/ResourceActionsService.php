<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Filter\ResourceActionFilter;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Route;
use Permit\Model\ResourceActionCreate;
use Permit\Model\ResourceActionRead;
use Permit\Model\ResourceActionUpdate;
use Permit\Page;
use Permit\Paged;

/**
 * The actions of a resource, such as `read`. A role or a condition set permits a user to perform an
 * action on a resource.
 */
final readonly class ResourceActionsService
{
    private const string ACTIONS
        = '/v2/schema/{proj_id}/{env_id}/resources/{resource_id}/actions';
    private const string ACTION = self::ACTIONS . '/{action_id}';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the actions of a resource.
     *
     * @param string $resource The key or ID of the resource
     * @param ResourceActionFilter|null $filter Which actions to list. Null lists all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many actions a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<ResourceActionRead> The page, which is empty if there is no such resource
     * @throws PermitException If the call fails
     */
    public function list(
        string $resource,
        ?ResourceActionFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Page {
        $call = self::listing($resource, $filter);

        return $this->api->list($call, ResourceActionRead::read(...), $page, $perPage);
    }

    /**
     * Returns all actions of a resource that match, or none if there is no such resource. Only
     * reading them sends requests, one for each page.
     *
     * @param string $resource The key or ID of the resource
     * @param ResourceActionFilter|null $filter Which actions to list. Null lists all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many actions a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<ResourceActionRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(
        string $resource,
        ?ResourceActionFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Paged {
        $call = self::listing($resource, $filter);

        return $this->api->all($call, ResourceActionRead::read(...), $page, $perPage);
    }

    /**
     * Reads an action.
     *
     * @param string $resource The key or ID of the resource
     * @param string $action The key or ID of the action
     * @throws NotFoundException If there is no such resource or action
     * @throws PermitException If the call fails
     */
    public function get(string $resource, string $action): ResourceActionRead
    {
        $route = Route::get('get_resource_action', self::ACTION);

        return $this->api->call(
            Call::inScope($route, $resource, $action),
            ResourceActionRead::read(...),
        );
    }

    /**
     * Creates an action.
     *
     * @param string $resource The key or ID of the resource
     * @param ResourceActionCreate $action The action to create
     * @return ResourceActionRead The action as the API stored it
     * @throws ConflictException If the resource already has an action or an action group with this
     *     key
     * @throws NotFoundException If there is no such resource
     * @throws PermitException If the call fails
     */
    public function create(string $resource, ResourceActionCreate $action): ResourceActionRead
    {
        $route = Route::post('create_resource_action', self::ACTIONS);
        $call = Call::inScope($route, $resource)->withBody('action', $action);

        return $this->api->call($call, ResourceActionRead::read(...));
    }

    /**
     * Changes an action. Fields that the update leaves out stay as they are, and each field that it
     * has replaces the whole old value.
     *
     * @param string $resource The key or ID of the resource
     * @param string $action The key or ID of the action
     * @param ResourceActionUpdate $update The changes
     * @return ResourceActionRead The action after the change
     * @throws NotFoundException If there is no such resource or action
     * @throws PermitException If the call fails
     */
    public function update(
        string $resource,
        string $action,
        ResourceActionUpdate $update,
    ): ResourceActionRead {
        $route = Route::patch('update_resource_action', self::ACTION);
        $call = Call::inScope($route, $resource, $action)->withBody('update', $update);

        return $this->api->call($call, ResourceActionRead::read(...));
    }

    /**
     * Deletes an action, with the permissions and the condition set rules that allow it. Action
     * groups lose it too.
     *
     * @param string $resource The key or ID of the resource
     * @param string $action The key or ID of the action
     * @throws NotFoundException If there is no such resource or action, unless an earlier attempt
     *     of this call may have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(string $resource, string $action): void
    {
        $route = Route::delete('delete_resource_action', self::ACTION);

        $this->api->run(Call::inScope($route, $resource, $action));
    }

    private static function listing(string $resource, ?ResourceActionFilter $filter): Call
    {
        $route = Route::get('list_resource_actions', self::ACTIONS);

        return Call::inScope($route, $resource)
            ->withQuery(($filter ?? new ResourceActionFilter())->query());
    }
}
