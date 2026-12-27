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
 * The attributes that users can have, with the type of each one. Conditions of a user set can use
 * them.
 */
final readonly class UserAttributesService
{
    private const string ATTRIBUTES = '/v2/schema/{proj_id}/{env_id}/users/attributes';
    private const string ATTRIBUTE = self::ATTRIBUTES . '/{attribute_id}';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the user attributes.
     *
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many attributes a page has, up to 100. Null leaves it to the
     *     API, which then gives 30.
     * @return Page<ResourceAttributeRead>
     * @throws PermitException If the call fails
     */
    public function list(int $page = 1, ?int $perPage = null): Page
    {
        return $this->api->list(
            self::listing(),
            ResourceAttributeRead::read(...),
            $page,
            $perPage,
        );
    }

    /**
     * Returns all user attributes. Only reading them sends requests, one for each page.
     *
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many attributes a request reads. Null and any number above 100
     *     mean 100.
     * @return Paged<ResourceAttributeRead> A loop over it throws a PermitException if a request
     *     fails.
     */
    public function all(int $page = 1, ?int $perPage = null): Paged
    {
        return $this->api->all(
            self::listing(),
            ResourceAttributeRead::read(...),
            $page,
            $perPage,
        );
    }

    /**
     * Reads a user attribute.
     *
     * @param string $attribute The key or ID of the attribute
     * @throws NotFoundException If there is no such attribute
     * @throws PermitException If the call fails
     */
    public function get(string $attribute): ResourceAttributeRead
    {
        $call = Call::inScope(Route::get('get_user_attribute', self::ATTRIBUTE), $attribute);

        return $this->api->call($call, ResourceAttributeRead::read(...));
    }

    /**
     * Creates a user attribute.
     *
     * @param ResourceAttributeCreate $attribute The attribute to create
     * @return ResourceAttributeRead The attribute as the API stored it
     * @throws ConflictException If users already have an attribute with this key
     * @throws PermitException If the call fails
     */
    public function create(ResourceAttributeCreate $attribute): ResourceAttributeRead
    {
        $call = Call::inScope(Route::post('create_user_attribute', self::ATTRIBUTES))
            ->withBody('attribute', $attribute);

        return $this->api->call($call, ResourceAttributeRead::read(...));
    }

    /**
     * Changes a user attribute. Fields that the update leaves out stay as they are, and each field
     * that it has replaces the whole old value.
     *
     * @param string $attribute The key or ID of the attribute
     * @param ResourceAttributeUpdate $update The changes
     * @return ResourceAttributeRead The attribute after the change
     * @throws NotFoundException If there is no such attribute
     * @throws PermitException If the call fails
     */
    public function update(
        string $attribute,
        ResourceAttributeUpdate $update,
    ): ResourceAttributeRead {
        $call = Call::inScope(Route::patch('update_user_attribute', self::ATTRIBUTE), $attribute)
            ->withBody('update', $update);

        return $this->api->call($call, ResourceAttributeRead::read(...));
    }

    /**
     * Deletes a user attribute. The API does not delete the user sets whose conditions use it, or
     * their rules. Change those first, because a policy reads a deleted attribute as undefined.
     *
     * @param string $attribute The key or ID of the attribute
     * @throws NotFoundException If there is no such attribute, unless an earlier attempt of this
     *     call may have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(string $attribute): void
    {
        $route = Route::delete('delete_user_attribute', self::ATTRIBUTE);
        $this->api->run(Call::inScope($route, $attribute));
    }

    private static function listing(): Call
    {
        return Call::inScope(Route::get('list_user_attributes', self::ATTRIBUTES));
    }
}
