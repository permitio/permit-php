<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ForbiddenException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Filter\ApiKeyFilter;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Resend;
use Permit\Internal\Http\Route;
use Permit\Model\ApiKeyCreate;
use Permit\Model\ApiKeyRead;
use Permit\Page;
use Permit\Paged;

/**
 * The API keys of the organization. The scope of the client does not apply here.
 *
 * To read, create, delete or rotate a key, the client needs an API key with admin access to the
 * organization, project or environment that the key is for. {@see ApiKeysService::list()} and
 * {@see ApiKeysService::getEnvironmentKey()} say what they need.
 *
 * The secret of a key is a value that does not print.
 */
final readonly class ApiKeysService
{
    private const string KEYS = '/v2/api-key';
    private const string KEY = self::KEYS . '/{api_key_id}';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the API keys, without their secrets. {@see ApiKeysService::get()} returns
     * the secret of a key. This needs an API key of the organization with admin access.
     *
     * @param ApiKeyFilter|null $filter Which API keys to list. Null lists all.
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many keys a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<ApiKeyRead>
     * @throws PermitException If the call fails
     */
    public function list(?ApiKeyFilter $filter = null, int $page = 1, ?int $perPage = null): Page
    {
        return $this->api->list(self::listing($filter), ApiKeyRead::read(...), $page, $perPage);
    }

    /**
     * Returns all API keys that match, without their secrets. Only reading them sends requests, one
     * for each page. This needs an API key of the organization with admin access.
     *
     * @param ApiKeyFilter|null $filter Which API keys to list. Null lists all.
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many keys a request reads. Null and any number above 100 mean
     *     100.
     * @return Paged<ApiKeyRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(?ApiKeyFilter $filter = null, int $page = 1, ?int $perPage = null): Paged
    {
        return $this->api->all(self::listing($filter), ApiKeyRead::read(...), $page, $perPage);
    }

    /**
     * Returns an API key with its secret.
     *
     * @param string $apiKeyId The ID from {@see ApiKeyRead::$id}, and not the secret
     * @throws \InvalidArgumentException If the ID is `scope`, which no key has
     * @throws NotFoundException If there is no such key
     * @throws PermitException If the call fails
     */
    public function get(string $apiKeyId): ApiKeyRead
    {
        if ($apiKeyId === 'scope') {
            throw new \InvalidArgumentException(
                'get_api_key: "scope" is not the ID of an API key. Give the ID that list() returns.',
            );
        }
        $call = Call::of(Route::get('get_api_key', self::KEY), $apiKeyId);

        return $this->api->call($call, ApiKeyRead::read(...));
    }

    /**
     * Returns the API key of an environment with its secret. A PDP of the environment uses this
     * key. The client needs an API key with write or admin access to the environment.
     *
     * @param string $project The key or ID of the project
     * @param string $environment The key or ID of the environment
     * @throws NotFoundException If there is no such project or environment
     * @throws PermitException If the call fails
     */
    public function getEnvironmentKey(string $project, string $environment): ApiKeyRead
    {
        $route = Route::get('get_environment_api_key', self::KEYS . '/{proj_id}/{env_id}');

        return $this->api->call(
            Call::of($route, $project, $environment),
            ApiKeyRead::read(...),
        );
    }

    /**
     * Creates an API key.
     *
     * @param ApiKeyCreate $apiKey The key to create
     * @return ApiKeyRead The new key with its secret
     * @throws PermitException If the call fails
     */
    public function create(#[\SensitiveParameter] ApiKeyCreate $apiKey): ApiKeyRead
    {
        $call = Call::of(Route::post('create_api_key', self::KEYS))->withBody('apiKey', $apiKey);

        return $this->api->call($call, ApiKeyRead::read(...));
    }

    /**
     * Deletes an API key. Every client and PDP that uses the key loses access. The API refuses to
     * delete the key of an environment that {@see ApiKeysService::getEnvironmentKey()} returns.
     *
     * @param string $apiKeyId The ID from {@see ApiKeyRead::$id}, and not the secret
     * @throws ForbiddenException If the API does not allow deleting the key
     * @throws NotFoundException If there is no such key, unless an earlier attempt of this call may
     *     have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(string $apiKeyId): void
    {
        $this->api->run(Call::of(Route::delete('delete_api_key', self::KEY), $apiKeyId));
    }

    /**
     * Gives an API key a new secret, and revokes the old one. A client that uses the key needs to
     * be built again with the new secret.
     *
     * The request is sent once, whatever the {@see \Permit\RetryPolicy} of the client says, because
     * each rotation revokes the secret of the one before. After a
     * {@see \Permit\Exception\ConnectionException} or a {@see \Permit\Exception\ServerException}
     * the key can have a new secret, which {@see ApiKeysService::get()} returns. If this client
     * uses the key itself, its old secret may no longer work, so read the new one with another API
     * key.
     *
     * @param string $apiKeyId The ID from {@see ApiKeyRead::$id}, and not the secret
     * @return ApiKeyRead The key with its new secret
     * @throws NotFoundException If there is no such key
     * @throws PermitException If the call fails
     */
    public function rotateSecret(string $apiKeyId): ApiKeyRead
    {
        $route = Route::post('rotate_api_key', self::KEY . '/rotate-secret', Resend::Never);

        return $this->api->call(Call::of($route, $apiKeyId), ApiKeyRead::read(...));
    }

    private static function listing(?ApiKeyFilter $filter): Call
    {
        return Call::of(Route::get('list_api_keys', self::KEYS))
            ->withQuery(($filter ?? new ApiKeyFilter())->query());
    }
}
