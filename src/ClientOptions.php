<?php

declare(strict_types=1);

namespace Permit;

use Permit\Internal\Dump;

/** The settings that few applications need. {@see Permit::__construct()} checks them. */
final readonly class ClientOptions
{
    /**
     * @param float $timeout The most seconds for a whole call: connecting, every attempt, the waits
     *     between them and reading the reply
     * @param float|null $apiTimeout The same for calls to the Permit API only
     * @param float|null $pdpTimeout The same for calls to the PDP only
     * @param RetryPolicy $retry How often a call sends its request again
     * @param Scope|null $scope The project and the environment that calls to the Permit API act on.
     *     With null, they are those of the API key, which the first call that needs them looks up.
     * @param bool $factsViaPdp Whether facts go through the PDP container: users, tenants, role
     *     assignments, resource instances and relationship tuples. The cloud PDP does not serve
     *     them. The container acts on the environment of its own API key, so the scope has to name
     *     that one. The time limit is that of the Permit API. A container before version 0.9.17
     *     uses only the last value of a filter with several values, and gives no error.
     * @param SyncWait|null $waitForSync How long the container holds its answer to a write until
     *     the change reaches it, so that a check right after the write sees the change. Needs
     *     $factsViaPdp. The wait is added to the time limit of the call. With null, the container
     *     waits up to 10 seconds by default, and the time limit stays the same. Calls that cannot
     *     wait ignore this setting.
     * @param string|null $defaultTenant The tenant of a resource that names none. With null, a
     *     check of such a resource is refused.
     * @param array<string, mixed> $context What each decision sends to the policy. The client
     *     copies it when it is created. The context of a call is merged with it, and wins.
     * @param (\Closure(LogEvent): mixed)|null $logger Gets an event for each request, and warnings
     *     about the settings. No event has a key, a header or a body.
     * @param string|null $caFile A PEM file with the certificates to trust, in place of those of
     *     the system
     */
    public function __construct(
        public float $timeout = 30.0,
        public ?float $apiTimeout = null,
        public ?float $pdpTimeout = null,
        public RetryPolicy $retry = new RetryPolicy(),
        public ?Scope $scope = null,
        public bool $factsViaPdp = false,
        public ?SyncWait $waitForSync = null,
        public ?string $defaultTenant = 'default',
        #[\SensitiveParameter]
        public array $context = [],
        public ?\Closure $logger = null,
        public ?string $caFile = null,
    ) {}

    /**
     * Returns what var_dump() and print_r() show: "[REDACTED]" in place of the context.
     *
     * @return array<array-key, mixed>
     */
    public function __debugInfo(): array
    {
        return Dump::of(get_object_vars($this), 'context');
    }
}
