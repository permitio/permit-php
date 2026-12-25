<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Route;
use Permit\Model\ResourceAttributeCreate;
use Permit\Model\ResourceAttributeRead;
use Permit\Model\ResourceAttributeUpdate;
use Permit\Page;
use Permit\Paged;

/**
 * The attributes that instances of a resource can have, with the type of each one. Conditions of a
 * resource set can use them.
 */
final readonly class ResourceAttributesService
{
    private const string ATTRIBUTES
        = '/v2/schema/{proj_id}/{env_id}/resources/{resource_id}/attributes';
    private const string ATTRIBUTE = self::ATTRIBUTES . '/{attribute_id}';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the attributes of a resource.
     *
     * @param string $resource The key or ID of the resource
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many attributes a page has, up to 100. Null leaves it to the
     *     API, which then gives 30.
     * @return Page<ResourceAttributeRead> The page, which is empty if there is no such resource
     * @throws PermitException If the call fails
     */
    public function list(string $resource, int $page = 1, ?int $perPage = null): Page
    {
        $call = self::listing($resource);

        return $this->api->list($call, ResourceAttributeRead::read(...), $page, $perPage);
    }

    /**
     * Returns all attributes of a resource, or none if there is no such resource. Only reading them
     * sends requests, one for each page.
     *
     * @param string $resource The key or ID of the resource
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many attributes a request reads. Null and any number above 100
     *     mean 100.
     * @return Paged<ResourceAttributeRead> A loop over it throws a PermitException if a request
     *     fails.
     */
    public function all(string $resource, int $page = 1, ?int $perPage = null): Paged
    {
        $call = self::listing($resource);

        return $this->api->all($call, ResourceAttributeRead::read(...), $page, $perPage);
    }

    /**
     * Reads an attribute.
     *
     * @param string $resource The key or ID of the resource
     * @param string $attribute The key or ID of the attribute
     * @throws NotFoundException If there is no such resource or attribute
     * @throws PermitException If the call fails
     */
    public function get(string $resource, string $attribute): ResourceAttributeRead
    {
        $route = Route::get('get_resource_attribute', self::ATTRIBUTE);

        return $this->api->call(
            Call::inScope($route, $resource, $attribute),
            ResourceAttributeRead::read(...),
        );
    }

    /**
     * Creates an attribute.
     *
     * @param string $resource The key or ID of the resource
     * @param ResourceAttributeCreate $attribute The attribute to create
     * @return ResourceAttributeRead The attribute as the API stored it
     * @throws ConflictException If the resource already has an attribute with this key
     * @throws NotFoundException If there is no such resource
     * @throws PermitException If the call fails
     */
    public function create(
        string $resource,
        ResourceAttributeCreate $attribute,
    ): ResourceAttributeRead {
        $route = Route::post('create_resource_attribute', self::ATTRIBUTES);
        $call = Call::inScope($route, $resource)->withBody('attribute', $attribute);

        return $this->api->call($call, ResourceAttributeRead::read(...));
    }

    /**
     * Changes an attribute. Fields that the update leaves out stay as they are, and each field that
     * it has replaces the whole old value.
     *
     * @param string $resource The key or ID of the resource
     * @param string $attribute The key or ID of the attribute
     * @param ResourceAttributeUpdate $update The changes
     * @return ResourceAttributeRead The attribute after the change
     * @throws NotFoundException If there is no such resource or attribute
     * @throws PermitException If the call fails
     */
    public function update(
        string $resource,
        string $attribute,
        ResourceAttributeUpdate $update,
    ): ResourceAttributeRead {
        $route = Route::patch('update_resource_attribute', self::ATTRIBUTE);
        $call = Call::inScope($route, $resource, $attribute)->withBody('update', $update);

        return $this->api->call($call, ResourceAttributeRead::read(...));
    }

    /**
     * Deletes an attribute. The API also deletes the resource sets of this resource whose
     * conditions use it, with the sets below them and the rules of all these sets, so users can
     * lose access. It keeps a set that uses the attribute only inside a `not`, and the sets of
     * other resources.
     *
     * @param string $resource The key or ID of the resource
     * @param string $attribute The key or ID of the attribute
     * @throws NotFoundException If there is no such resource or attribute, unless an earlier
     *     attempt of this call may have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(string $resource, string $attribute): void
    {
        $route = Route::delete('delete_resource_attribute', self::ATTRIBUTE);

        $this->api->run(Call::inScope($route, $resource, $attribute));
    }

    private static function listing(string $resource): Call
    {
        return Call::inScope(Route::get('list_resource_attributes', self::ATTRIBUTES), $resource);
    }
}
