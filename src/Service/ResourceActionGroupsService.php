<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Filter\ResourceActionGroupFilter;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Route;
use Permit\Model\ResourceActionGroupCreate;
use Permit\Model\ResourceActionGroupRead;
use Permit\Model\ResourceActionGroupUpdate;
use Permit\Page;
use Permit\Paged;

/**
 * The action groups of a resource. A group names several actions of the resource, so that one
 * permission can stand for all of them.
 */
final readonly class ResourceActionGroupsService
{
    private const string ACTION_GROUPS
        = '/v2/schema/{proj_id}/{env_id}/resources/{resource_id}/action_groups';
    private const string ACTION_GROUP = self::ACTION_GROUPS . '/{action_group_id}';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the action groups of a resource.
     *
     * @param string $resource The key or ID of the resource
     * @param ResourceActionGroupFilter|null $filter Which action groups to list. Null lists all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many action groups a page has, up to 100. Null leaves it to the
     *     API, which then gives 30.
     * @return Page<ResourceActionGroupRead> The page, which is empty if there is no such resource
     * @throws PermitException If the call fails
     */
    public function list(
        string $resource,
        ?ResourceActionGroupFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Page {
        $call = self::listing($resource, $filter);

        return $this->api->list($call, ResourceActionGroupRead::read(...), $page, $perPage);
    }

    /**
     * Returns all action groups of a resource that match, or none if there is no such resource.
     * Only reading them sends requests, one for each page.
     *
     * @param string $resource The key or ID of the resource
     * @param ResourceActionGroupFilter|null $filter Which action groups to list. Null lists all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many action groups a request reads. Null and any number above
     *     100 mean 100.
     * @return Paged<ResourceActionGroupRead> A loop over it throws a PermitException if a request
     *     fails.
     */
    public function all(
        string $resource,
        ?ResourceActionGroupFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Paged {
        $call = self::listing($resource, $filter);

        return $this->api->all($call, ResourceActionGroupRead::read(...), $page, $perPage);
    }

    /**
     * Reads an action group.
     *
     * @param string $resource The key or ID of the resource
     * @param string $actionGroup The key or ID of the action group
     * @throws NotFoundException If there is no such resource or action group
     * @throws PermitException If the call fails
     */
    public function get(string $resource, string $actionGroup): ResourceActionGroupRead
    {
        $route = Route::get('get_resource_action_group', self::ACTION_GROUP);

        return $this->api->call(
            Call::inScope($route, $resource, $actionGroup),
            ResourceActionGroupRead::read(...),
        );
    }

    /**
     * Creates an action group.
     *
     * @param string $resource The key or ID of the resource
     * @param ResourceActionGroupCreate $actionGroup The action group to create
     * @return ResourceActionGroupRead The action group as the API stored it
     * @throws ConflictException If the resource already has an action group or an action with this
     *     key
     * @throws NotFoundException If there is no such resource, or it does not have an action that
     *     the group names
     * @throws PermitException If the call fails
     */
    public function create(
        string $resource,
        ResourceActionGroupCreate $actionGroup,
    ): ResourceActionGroupRead {
        $route = Route::post('create_resource_action_group', self::ACTION_GROUPS);
        $call = Call::inScope($route, $resource)->withBody('actionGroup', $actionGroup);

        return $this->api->call($call, ResourceActionGroupRead::read(...));
    }

    /**
     * Changes an action group. Fields that the update leaves out stay as they are, and each field
     * that it has replaces the whole old value.
     *
     * @param string $resource The key or ID of the resource
     * @param string $actionGroup The key or ID of the action group
     * @param ResourceActionGroupUpdate $update The changes
     * @return ResourceActionGroupRead The action group after the change
     * @throws NotFoundException If there is no such resource, action group or action
     * @throws PermitException If the call fails
     */
    public function update(
        string $resource,
        string $actionGroup,
        ResourceActionGroupUpdate $update,
    ): ResourceActionGroupRead {
        $route = Route::patch('update_resource_action_group', self::ACTION_GROUP);
        $call = Call::inScope($route, $resource, $actionGroup)->withBody('update', $update);

        return $this->api->call($call, ResourceActionGroupRead::read(...));
    }

    /**
     * Deletes an action group, with the permissions that name it.
     *
     * @param string $resource The key or ID of the resource
     * @param string $actionGroup The key or ID of the action group
     * @throws NotFoundException If there is no such resource or action group, unless an earlier
     *     attempt of this call may have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(string $resource, string $actionGroup): void
    {
        $route = Route::delete('delete_resource_action_group', self::ACTION_GROUP);

        $this->api->run(Call::inScope($route, $resource, $actionGroup));
    }

    private static function listing(string $resource, ?ResourceActionGroupFilter $filter): Call
    {
        $route = Route::get('list_resource_action_groups', self::ACTION_GROUPS);

        return Call::inScope($route, $resource)
            ->withQuery(($filter ?? new ResourceActionGroupFilter())->query());
    }
}
