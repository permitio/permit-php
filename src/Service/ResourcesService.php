<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Filter\ResourceFilter;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Query;
use Permit\Internal\Http\Route;
use Permit\Model\ResourceCreate;
use Permit\Model\ResourceRead;
use Permit\Model\ResourceReplace;
use Permit\Model\ResourceUpdate;
use Permit\NotSet;
use Permit\Page;
use Permit\Paged;

/**
 * The resources of an environment. A resource is a type of object to protect, such as `document`,
 * with its actions, attributes, roles and relations.
 */
final readonly class ResourcesService
{
    private const string RESOURCES = '/v2/schema/{proj_id}/{env_id}/resources';
    private const string RESOURCE = self::RESOURCES . '/{resource_id}';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the resources.
     *
     * @param ResourceFilter|null $filter Which resources to list. Null lists all but those that
     *     Permit defines itself.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many resources a page has, up to 100. Null leaves it to the
     *     API, which then gives 30.
     * @param bool $includeTotalCount Whether to ask for {@see Page::$totalCount}, which is null
     *     without this. The API marks its parameter for this as deprecated.
     * @return Page<ResourceRead>
     * @throws PermitException If the call fails
     */
    public function list(
        ?ResourceFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
        bool $includeTotalCount = false,
    ): Page {
        $call = self::listing($filter, $includeTotalCount);

        return $this->api->list($call, ResourceRead::read(...), $page, $perPage);
    }

    /**
     * Returns all resources that match. Only reading them sends requests, one for each page.
     *
     * @param ResourceFilter|null $filter Which resources to list. Null lists all but those that
     *     Permit defines itself.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many resources a request reads. Null and any number above 100
     *     mean 100.
     * @return Paged<ResourceRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(?ResourceFilter $filter = null, int $page = 1, ?int $perPage = null): Paged
    {
        return $this->api->all(self::listing($filter), ResourceRead::read(...), $page, $perPage);
    }

    /**
     * Reads a resource.
     *
     * @param string $resource The key or ID of the resource
     * @throws NotFoundException If there is no such resource
     * @throws PermitException If the call fails
     */
    public function get(string $resource): ResourceRead
    {
        $call = Call::inScope(Route::get('get_resource', self::RESOURCE), $resource);

        return $this->api->call($call, ResourceRead::read(...));
    }

    /**
     * Creates a resource, with the actions, attributes, roles and relations that it names.
     *
     * @param ResourceCreate $resource The resource to create
     * @return ResourceRead The resource as the API stored it
     * @throws ConflictException If there is already a resource or a tenant role with this key
     * @throws NotFoundException If the resource names another resource, a role or a permission that
     *     does not exist
     * @throws PermitException If the call fails
     */
    public function create(ResourceCreate $resource): ResourceRead
    {
        $call = Call::inScope(Route::post('create_resource', self::RESOURCES))
            ->withBody('resource', $resource);

        return $this->api->call($call, ResourceRead::read(...));
    }

    /**
     * Changes a resource. Fields that the update leaves out stay as they are, and each field that
     * it has replaces the whole old value.
     *
     * So new actions, attributes, roles or relations must name all that the resource is to keep.
     * The API deletes the others, with all that {@see ResourceActionsService::delete()},
     * {@see ResourceAttributesService::delete()}, {@see ResourceRolesService::delete()} and
     * {@see ResourceRelationsService::delete()} delete, and users can lose access. One that stays
     * keeps the fields that its new definition leaves out. For the `grantedTo` of a role, see
     * {@see \Permit\Model\DerivedRoleBlockEdit}. A relation that stays gets a new description from
     * the API, which replaces your own.
     *
     * @param string $resource The key or ID of the resource
     * @param ResourceUpdate $update The changes
     * @return ResourceRead The resource after the change
     * @throws NotFoundException If there is no such resource, or the update names another resource,
     *     a role or a permission that does not exist
     * @throws PermitException If the call fails
     */
    public function update(string $resource, ResourceUpdate $update): ResourceRead
    {
        $call = Call::inScope(Route::patch('update_resource', self::RESOURCE), $resource)
            ->withBody('update', $update);

        return $this->api->call($call, ResourceRead::read(...));
    }

    /**
     * Replaces the definition of a resource, or creates the resource if there is none.
     *
     * This removes the actions that the new definition does not have, and the permissions to
     * perform them. Leaving out the URN resets it. The description, type attributes, attributes,
     * roles and relations stay as they are when the new definition leaves them out. When it has
     * attributes, roles or relations, they replace all old ones, as in
     * {@see ResourcesService::update()}.
     *
     * @param string $resource The key or ID of the resource
     * @param ResourceReplace $replacement The new definition
     * @return ResourceRead The resource after the change
     * @throws NotFoundException If the definition names another resource, a role or a permission
     *     that does not exist
     * @throws PermitException If the call fails
     */
    public function replace(string $resource, ResourceReplace $replacement): ResourceRead
    {
        $call = Call::inScope(Route::put('replace_resource', self::RESOURCE), $resource)
            ->withBody('replacement', $replacement);

        return $this->api->call($call, ResourceRead::read(...));
    }

    /**
     * Deletes a resource with everything that belongs to it: its actions, action groups,
     * attributes, relations, roles with their assignments, resource sets with their rules, and
     * instances with their relationship tuples. The API also deletes the relations of other
     * resources to it, and the role derivations that use them.
     *
     * @param string $resource The key or ID of the resource
     * @throws NotFoundException If there is no such resource, unless an earlier attempt of this
     *     call may have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(string $resource): void
    {
        $this->api->run(Call::inScope(Route::delete('delete_resource', self::RESOURCE), $resource));
    }

    private static function listing(?ResourceFilter $filter, bool $includeTotalCount = false): Call
    {
        $query = ($filter ?? new ResourceFilter())->query()->and(Query::of([
            'include_total_count' => $includeTotalCount ? true : NotSet::Value,
        ]));

        return Call::inScope(Route::get('list_resources', self::RESOURCES))->withQuery($query);
    }
}
