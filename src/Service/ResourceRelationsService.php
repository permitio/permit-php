<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Route;
use Permit\Model\RelationCreate;
use Permit\Model\RelationRead;
use Permit\Page;
use Permit\Paged;

/**
 * The relations of a resource to other resources, such as a folder that is the parent of a
 * document. A relation is defined on its object, which is the document in this example, and names
 * its subject.
 */
final readonly class ResourceRelationsService
{
    private const string RELATIONS
        = '/v2/schema/{proj_id}/{env_id}/resources/{resource_id}/relations';
    private const string RELATION = self::RELATIONS . '/{relation_id}';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the relations of a resource.
     *
     * @param string $resource The key or ID of the resource
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many relations a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<RelationRead> The page, which is empty if there is no such resource
     * @throws PermitException If the call fails
     */
    public function list(string $resource, int $page = 1, ?int $perPage = null): Page
    {
        return $this->api->list(self::listing($resource), RelationRead::read(...), $page, $perPage);
    }

    /**
     * Returns all relations of a resource, or none if there is no such resource. Only reading them
     * sends requests, one for each page.
     *
     * @param string $resource The key or ID of the resource
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many relations a request reads. Null and any number above 100
     *     mean 100.
     * @return Paged<RelationRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(string $resource, int $page = 1, ?int $perPage = null): Paged
    {
        return $this->api->all(self::listing($resource), RelationRead::read(...), $page, $perPage);
    }

    /**
     * Reads a relation.
     *
     * @param string $resource The key or ID of the resource
     * @param string $relation The key or ID of the relation
     * @throws NotFoundException If there is no such resource or relation
     * @throws PermitException If the call fails
     */
    public function get(string $resource, string $relation): RelationRead
    {
        $route = Route::get('get_resource_relation', self::RELATION);

        return $this->api->call(
            Call::inScope($route, $resource, $relation),
            RelationRead::read(...),
        );
    }

    /**
     * Creates a relation.
     *
     * @param string $resource The key or ID of the resource
     * @param RelationCreate $relation The relation to create
     * @return RelationRead The relation as the API stored it
     * @throws ConflictException If the resource already has a relation with this key
     * @throws NotFoundException If there is no such resource or subject resource
     * @throws PermitException If the call fails
     */
    public function create(string $resource, RelationCreate $relation): RelationRead
    {
        $route = Route::post('create_resource_relation', self::RELATIONS);
        $call = Call::inScope($route, $resource)->withBody('relation', $relation);

        return $this->api->call($call, RelationRead::read(...));
    }

    /**
     * Deletes a relation, with the relationship tuples and the role derivations that use it. Users
     * lose the access that they had through them.
     *
     * @param string $resource The key or ID of the resource
     * @param string $relation The key or ID of the relation
     * @throws NotFoundException If there is no such resource or relation, unless an earlier attempt
     *     of this call may have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(string $resource, string $relation): void
    {
        $route = Route::delete('delete_resource_relation', self::RELATION);

        $this->api->run(Call::inScope($route, $resource, $relation));
    }

    private static function listing(string $resource): Call
    {
        return Call::inScope(Route::get('list_resource_relations', self::RELATIONS), $resource);
    }
}
