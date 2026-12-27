<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Exception\ValidationException;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Resend;
use Permit\Internal\Http\Route;
use Permit\Model\PdpConfigRead;
use Permit\Model\PdpDataRefreshRequest;
use Permit\Model\PdpDataRefreshResponse;
use Permit\Page;
use Permit\Paged;

/**
 * The configurations of the PDPs of an environment. A refresh tells PDPs to read all their data
 * again now, for example after a change in an external data source. A refresh needs an API key with
 * write or admin access to the environment.
 */
final readonly class PdpsService
{
    private const string CONFIGS = '/v2/pdps/{proj_id}/{env_id}/configs';
    private const string REFRESH = self::CONFIGS . '/refresh';
    private const string REFRESH_PDP = self::CONFIGS . '/{pdp_id}/refresh';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the PDP configurations. They do not have the API keys of the PDPs.
     * {@see ApiKeysService::getEnvironmentKey()} returns the key of an environment.
     *
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many configurations a page has, up to 100. Null leaves it to the
     *     API, which then gives 30.
     * @return Page<PdpConfigRead>
     * @throws PermitException If the call fails
     */
    public function list(int $page = 1, ?int $perPage = null): Page
    {
        return $this->api->list(self::listing(), PdpConfigRead::read(...), $page, $perPage);
    }

    /**
     * Returns all PDP configurations. Only reading them sends requests, one for each page.
     *
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many configurations a request reads. Null and any number above
     *     100 mean 100.
     * @return Paged<PdpConfigRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(int $page = 1, ?int $perPage = null): Paged
    {
        return $this->api->all(self::listing(), PdpConfigRead::read(...), $page, $perPage);
    }

    /**
     * Tells every PDP of the environment to read its data again. This does not wait until they have
     * done so.
     *
     * @param PdpDataRefreshRequest $request The reason, which the logs show. The API refuses a
     *     shard ID here.
     * @return PdpDataRefreshResponse The ID of the refresh and the PDP configurations it is for
     * @throws NotFoundException If the environment has no PDP configuration
     * @throws ValidationException If the request has a shard ID, or the environment has too many
     *     PDP configurations to refresh at once
     * @throws PermitException If the call fails
     */
    public function refresh(PdpDataRefreshRequest $request): PdpDataRefreshResponse
    {
        // A second refresh only makes the PDPs read the same data again.
        $route = Route::post('refresh_environment_pdp_data', self::REFRESH, Resend::IfFailed);
        $call = Call::inScope($route)->withBody('request', $request);

        return $this->api->call($call, PdpDataRefreshResponse::read(...));
    }

    /**
     * Tells the PDP of one configuration to read its data again. This does not wait until it has
     * done so.
     *
     * @param string $pdpId The ID of the PDP configuration
     * @param PdpDataRefreshRequest $request The reason, which the logs show, and the shard to
     *     refresh. Without a shard, all of them read their data again.
     * @return PdpDataRefreshResponse The ID of the refresh and the PDP configuration it is for
     * @throws NotFoundException If there is no such PDP configuration
     * @throws PermitException If the call fails
     */
    public function refreshPdp(
        string $pdpId,
        PdpDataRefreshRequest $request,
    ): PdpDataRefreshResponse {
        // A second refresh only makes the PDP read the same data again.
        $route = Route::post('refresh_pdp_data', self::REFRESH_PDP, Resend::IfFailed);
        $call = Call::inScope($route, $pdpId)->withBody('request', $request);

        return $this->api->call($call, PdpDataRefreshResponse::read(...));
    }

    private static function listing(): Call
    {
        return Call::inScope(Route::get('list_pdp_configs', self::CONFIGS));
    }
}
