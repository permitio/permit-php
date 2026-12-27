<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Route;
use Permit\Model\ElementsConfigCreate;
use Permit\Model\ElementsConfigRead;
use Permit\Model\ElementsConfigUpdate;
use Permit\Model\WebhookCreateWithElements;
use Permit\Model\WebhookUpdate;
use Permit\NotSet;
use Permit\Page;
use Permit\Paged;

/**
 * The configurations of Permit Elements.
 *
 * Early access: the API can change, and this class with it, also in a minor release.
 */
final readonly class ElementsConfigsService
{
    private const string ELEMENTS = '/v2/elements/{proj_id}/{env_id}';
    private const string CONFIGS = self::ELEMENTS . '/config';
    private const string CONFIG = self::CONFIGS . '/{elements_config_id}';

    /** The API deletes a configuration at a path without "config". */
    private const string DELETED_CONFIG = self::ELEMENTS . '/{elements_config_id}';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the configurations.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many configurations a page has, up to 100. Null leaves it to the
     *     API, which then gives 30.
     * @return Page<ElementsConfigRead>
     * @throws PermitException If the call fails
     */
    public function list(int $page = 1, ?int $perPage = null): Page
    {
        return $this->api->list(self::listing(), ElementsConfigRead::read(...), $page, $perPage);
    }

    /**
     * Returns all configurations. Only reading them sends requests, one for each page.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many configurations a request reads. Null and any number above
     *     100 mean 100.
     * @return Paged<ElementsConfigRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(int $page = 1, ?int $perPage = null): Paged
    {
        return $this->api->all(self::listing(), ElementsConfigRead::read(...), $page, $perPage);
    }

    /**
     * Reads a configuration.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the configuration
     * @throws NotFoundException If there is no such configuration
     * @throws PermitException If the call fails
     */
    public function get(string $config): ElementsConfigRead
    {
        $call = Call::inScope(Route::get('get_elements_config', self::CONFIG), $config);

        return $this->api->call($call, ElementsConfigRead::read(...));
    }

    /**
     * Creates a configuration.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param ElementsConfigCreate $config The new configuration
     * @return ElementsConfigRead The configuration that was created. Its $rolesToLevels leaves out
     *     the roles of the new configuration. {@see ElementsConfigsService::get()} returns them.
     * @throws ConflictException If the key is taken
     * @throws PermitException If the call fails
     */
    public function create(ElementsConfigCreate $config): ElementsConfigRead
    {
        $call = Call::inScope(Route::post('create_elements_config', self::CONFIGS))
            ->withBody('config', $config)
            ->withSecrets(self::urls($config->webhook));

        return $this->api->call($call, ElementsConfigRead::read(...));
    }

    /**
     * Changes a configuration. A webhook in the update replaces both the URL and the bearer token
     * of the old one, so a webhook without a token removes the token.
     *
     * A role that $rolesToLevels leaves out keeps its level. To take the level of a role away, list
     * the role under `HIDDEN`.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the configuration
     * @param ElementsConfigUpdate $update The changes
     * @return ElementsConfigRead The configuration after the change. Its $rolesToLevels leaves out
     *     the roles that had no level before. {@see ElementsConfigsService::get()} returns them.
     * @throws NotFoundException If there is no such configuration
     * @throws PermitException If the call fails
     */
    public function update(string $config, ElementsConfigUpdate $update): ElementsConfigRead
    {
        $call = Call::inScope(Route::patch('update_elements_config', self::CONFIG), $config)
            ->withBody('update', $update)
            ->withSecrets(self::urls($update->webhook));

        return $this->api->call($call, ElementsConfigRead::read(...));
    }

    /**
     * Deletes a configuration.
     *
     * Early access: the API can change, and this method with it, also in a minor release.
     *
     * @param string $config The key or ID of the configuration
     * @throws NotFoundException If there is no such configuration, unless an earlier attempt of
     *     this call may have deleted it
     * @throws PermitException If the call fails
     */
    public function delete(string $config): void
    {
        $route = Route::delete('delete_elements_config', self::DELETED_CONFIG);
        $this->api->run(Call::inScope($route, $config));
    }

    private static function listing(): Call
    {
        return Call::inScope(Route::get('list_elements_configs', self::CONFIGS));
    }

    /** @return list<string> The URL of a webhook, which can hold a credential */
    private static function urls(
        WebhookCreateWithElements|WebhookUpdate|NotSet|null $webhook,
    ): array {
        return $webhook === null || $webhook === NotSet::Value ? [] : [$webhook->url];
    }
}
