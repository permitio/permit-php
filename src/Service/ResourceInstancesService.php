<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Filter\ResourceInstanceFilter;
use Permit\Internal\Arguments;
use Permit\Internal\Facts;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Route;
use Permit\Model\ResourceInstanceCreate;
use Permit\Model\ResourceInstanceDetailedRead;
use Permit\Model\ResourceInstanceRead;
use Permit\Model\ResourceInstanceUpdate;
use Permit\Page;
use Permit\Paged;
use Permit\SyncPolicy;
use Permit\SyncWait;

/**
 * The resource instances of an environment, which are the objects to protect, such as one document
 * in a tenant. A method that acts on one instance takes it with its resource, such as
 * `document:doc-1`, or takes its ID.
 *
 * Attributes take numbers from -2^63 to 2^64-1. Send a larger number as text. An integer keeps
 * every digit, and a decimal is rounded to 64-bit floating point.
 */
final readonly class ResourceInstancesService
{
    private const string INSTANCES = '/v2/facts/{proj_id}/{env_id}/resource_instances';
    private const string DETAILED = self::INSTANCES . '/detailed';
    private const string INSTANCE = self::INSTANCES . '/{instance_id}';
    private const string BULK = '/v2/facts/{proj_id}/{env_id}/bulk/resource_instances';

    /** @internal */
    public function __construct(private Facts $facts) {}

    /**
     * Returns a copy of this service for {@see ResourceInstancesService::create()} and
     * {@see ResourceInstancesService::update()}. The PDP container then answers such a call only
     * after the change reaches it. The other methods of the copy throw a \LogicException. This
     * service does not change.
     *
     * @param float $seconds The longest wait, which is added to the time limit of the call. 0 asks
     *     for none.
     * @param SyncPolicy|null $policy What the container does after the wait. Null takes the policy
     *     of the client, or else leaves it to the container.
     * @throws \InvalidArgumentException If the wait is below 0 or no finite number
     * @throws \LogicException If the client was built without factsViaPdp
     */
    public function waitForSync(float $seconds, ?SyncPolicy $policy = null): self
    {
        return new self($this->facts->waitForSync(new SyncWait($seconds, $policy)));
    }

    /**
     * Reads one page of the resource instances, without their relationships. The page has no total
     * count. To count the instances, use {@see ResourceInstancesService::listDetailed()} with one
     * item on the page.
     *
     * @param ResourceInstanceFilter|null $filter Which resource instances to list. Null lists all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many instances a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<ResourceInstanceRead>
     * @throws PermitException If the call fails
     */
    public function list(
        ?ResourceInstanceFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Page {
        $call = self::listing($filter);

        return $this->facts->list($call, ResourceInstanceRead::read(...), $page, $perPage);
    }

    /**
     * Returns all resource instances that match, without their relationships. Only reading them
     * sends requests, one for each page.
     *
     * @param ResourceInstanceFilter|null $filter Which resource instances to list. Null lists all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many instances a request reads. Null and any number above 100
     *     mean 100.
     * @return Paged<ResourceInstanceRead> A loop over it throws a PermitException if a request
     *     fails.
     */
    public function all(
        ?ResourceInstanceFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Paged {
        $call = self::listing($filter);

        return $this->facts->all($call, ResourceInstanceRead::read(...), $page, $perPage);
    }

    /**
     * Reads one page of the resource instances, with their relationships.
     *
     * @param ResourceInstanceFilter|null $filter Which resource instances to list. Null lists all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many instances a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<ResourceInstanceDetailedRead>
     * @throws PermitException If the call fails
     */
    public function listDetailed(
        ?ResourceInstanceFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Page {
        $call = self::listingDetailed($filter);

        return $this->facts->list($call, ResourceInstanceDetailedRead::read(...), $page, $perPage);
    }

    /**
     * Returns all resource instances that match, with their relationships. Only reading them sends
     * requests, one for each page.
     *
     * @param ResourceInstanceFilter|null $filter Which resource instances to list. Null lists all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many instances a request reads. Null and any number above 100
     *     mean 100.
     * @return Paged<ResourceInstanceDetailedRead> A loop over it throws a PermitException if a
     *     request fails.
     */
    public function allDetailed(
        ?ResourceInstanceFilter $filter = null,
        int $page = 1,
        ?int $perPage = null,
    ): Paged {
        $call = self::listingDetailed($filter);

        return $this->facts->all($call, ResourceInstanceDetailedRead::read(...), $page, $perPage);
    }

    /**
     * Reads a resource instance.
     *
     * @param string $instance The instance, such as `document:doc-1`, or its ID
     * @throws \InvalidArgumentException If the instance is `detailed`, without its resource
     * @throws NotFoundException If there is no such instance
     * @throws PermitException If the call fails
     */
    public function get(string $instance): ResourceInstanceRead
    {
        if ($instance === 'detailed') {
            throw new \InvalidArgumentException(
                'get_resource_instance: "detailed" does not name an instance. Give it with its'
                    . ' resource, such as document:detailed, or give its ID.',
            );
        }
        $call = Call::inScope(Route::get('get_resource_instance', self::INSTANCE), $instance);

        return $this->facts->call($call, ResourceInstanceRead::read(...));
    }

    /**
     * Creates a resource instance. This call can wait, see
     * {@see ResourceInstancesService::waitForSync()}.
     *
     * @param ResourceInstanceCreate $instance The instance to create
     * @return ResourceInstanceRead The instance as the API stored it
     * @throws ConflictException If the resource already has an instance with this key
     * @throws NotFoundException If there is no such resource or tenant
     * @throws PermitException If the call fails
     */
    public function create(ResourceInstanceCreate $instance): ResourceInstanceRead
    {
        $route = Route::post('create_resource_instance', self::INSTANCES)->thatWaits();
        $call = Call::inScope($route)->withBody('instance', $instance);

        return $this->facts->call($call, ResourceInstanceRead::read(...));
    }

    /**
     * Changes the attributes of a resource instance. New attributes replace all old ones. This call
     * can wait, see {@see ResourceInstancesService::waitForSync()}.
     *
     * @param string $instance The instance, such as `document:doc-1`, or its ID
     * @param ResourceInstanceUpdate $update The changes
     * @return ResourceInstanceRead The instance after the change
     * @throws NotFoundException If there is no such instance
     * @throws PermitException If the call fails
     */
    public function update(string $instance, ResourceInstanceUpdate $update): ResourceInstanceRead
    {
        $route = Route::patch('update_resource_instance', self::INSTANCE)->thatWaits();
        $call = Call::inScope($route, $instance)->withBody('update', $update);

        return $this->facts->call($call, ResourceInstanceRead::read(...));
    }

    /**
     * Deletes a resource instance, with its relationship tuples and the assignments of roles on it.
     *
     * @param string $instance The instance, such as `document:doc-1`, or its ID
     * @throws NotFoundException If there is no such instance, unless an earlier attempt of this
     *     call may have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(string $instance): void
    {
        $route = Route::delete('delete_resource_instance', self::INSTANCE);

        $this->facts->run(Call::inScope($route, $instance));
    }

    /**
     * Creates each resource instance that does not exist, and replaces the attributes of each one
     * that does. An instance that exists loses its attributes if the new definition leaves them
     * out, and stays in its tenant even if the new definition names another. If the call fails with
     * an error of the API, it changes nothing.
     *
     * @param list<ResourceInstanceCreate> $instances The instances, at least one, and each instance
     *     only once. Each has the keys of its resource and its tenant, because the API does not
     *     take IDs here. The API limits how many one call takes, see
     *     <https://docs.permit.io/how-to/bulk-operations#bulk-limits>.
     * @throws NotFoundException If an instance names a resource or a tenant that does not exist
     * @throws PermitException If the call fails
     */
    public function bulkReplace(array $instances): void
    {
        $models = Arguments::models('instances', ResourceInstanceCreate::class, $instances);
        $route = Route::put('bulk_replace_resource_instances', self::BULK);

        $this->facts->run(
            Call::inScope($route)->withBody('instances', ['operations' => $models]),
        );
    }

    /**
     * Deletes resource instances, as {@see ResourceInstancesService::delete()} does. Those that do
     * not exist are skipped.
     *
     * @param list<string> $instances The instances, at least one, each with its resource, such as
     *     `document:doc-1`. The API does not take IDs here. The API limits how many one call takes,
     *     see <https://docs.permit.io/how-to/bulk-operations#bulk-limits>.
     * @throws NotFoundException If an instance names a resource that does not exist. The call then
     *     deletes nothing.
     * @throws PermitException If the call fails
     */
    public function bulkDelete(array $instances): void
    {
        $texts = Arguments::texts('instances', $instances);
        $route = Route::delete('bulk_delete_resource_instances', self::BULK);

        $this->facts->run(Call::inScope($route)->withBody('instances', ['idents' => $texts]));
    }

    private static function listing(?ResourceInstanceFilter $filter): Call
    {
        return Call::inScope(Route::get('list_resource_instances', self::INSTANCES))
            ->withQuery(($filter ?? new ResourceInstanceFilter())->query());
    }

    private static function listingDetailed(?ResourceInstanceFilter $filter): Call
    {
        return Call::inScope(Route::get('list_resource_instances_detailed', self::DETAILED))
            ->withQuery(($filter ?? new ResourceInstanceFilter())->query());
    }
}
