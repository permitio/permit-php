<?php

declare(strict_types=1);

namespace Permit\Internal;

use Permit\Internal\Http\CurlTransport;
use Permit\Internal\Http\Deadline;
use Permit\Internal\Http\Endpoint;
use Permit\Internal\Http\Sender;
use Permit\Internal\Http\Transport;
use Permit\Scope;

/**
 * What a client, its services and its lists hold together: the connections, the settings and the
 * scope. A client from withScope() or withTimeout() has its own one, on the same connections.
 * Nothing but close() closes, so a service keeps working after the variable of its client is gone.
 *
 * @internal
 */
final class Shared
{
    private bool $closed = false;

    /** @param self|null $first Null in the first client, which owns the connections */
    private function __construct(
        public readonly Config $config,
        private readonly Transport $apiTransport,
        private readonly Transport $pdpTransport,
        private readonly Log $log,
        private readonly ScopeSource $scope,
        private readonly ?self $first = null,
    ) {}

    /** Returns that of a new client. This sends nothing. */
    public static function of(Config $config): self
    {
        $log = new Log($config->options->logger);
        foreach ($config->warnings() as $warning) {
            $log->warning($warning);
        }

        return new self(
            $config,
            new CurlTransport($config->options->caFile),
            new CurlTransport($config->options->caFile),
            $log,
            new ScopeSource($config->options->scope),
        );
    }

    /** @throws \InvalidArgumentException If the time limit is not a finite number above 0 */
    public function withTimeout(float $seconds): self
    {
        return $this->with($this->config->withTimeout($seconds), $this->scope);
    }

    public function withScope(Scope $scope): self
    {
        return $this->with($this->config->forOtherScope(), new ScopeSource($scope));
    }

    /** Returns what sends to the Permit API. */
    public function api(): Caller
    {
        return $this->caller($this->config->api, $this->apiTransport, $this->config->apiTimeout);
    }

    /** Returns what sends to the PDP. */
    public function pdp(): Caller
    {
        return $this->caller($this->config->pdp, $this->pdpTransport, $this->config->pdpTimeout);
    }

    /** Returns what sends facts. The time limit is that of the API, also through the container. */
    public function facts(): Facts
    {
        $config = $this->config;

        return $config->options->factsViaPdp
            ? new Facts(
                $this->api(),
                $this->caller($config->pdp, $this->pdpTransport, $config->apiTimeout),
                $config->otherScope,
                $config->options->waitForSync,
            )
            : new Facts($this->api());
    }

    /**
     * Returns the scope, as a call of its own.
     *
     * @throws \Permit\Exception\PermitException If the lookup fails
     */
    public function getScope(): Scope
    {
        $this->requireOpen();

        return $this->scope(Deadline::after($this->config->apiTimeout));
    }

    /**
     * Returns the project and the environment of the calls. The first call can send a request.
     *
     * @throws \Permit\Exception\PermitException If the lookup fails
     */
    public function scope(Deadline $deadline): Scope
    {
        return $this->scope->get($this->api(), $deadline);
    }

    /** @throws \LogicException If this client or the first one is closed */
    public function requireOpen(): void
    {
        if ($this->isClosed()) {
            throw new \LogicException('The Permit client is closed.');
        }
    }

    /** Ends the calls of this client. The first client closes the connections of all. */
    public function close(): void
    {
        $this->closed = true;
        if ($this->first === null) {
            $this->apiTransport->close();
            $this->pdpTransport->close();
        }
    }

    private function isClosed(): bool
    {
        return $this->closed || $this->first?->closed === true;
    }

    private function with(Config $config, ScopeSource $scope): self
    {
        $this->requireOpen();

        return new self(
            $config,
            $this->apiTransport,
            $this->pdpTransport,
            $this->log,
            $scope,
            $this->first ?? $this,
        );
    }

    private function caller(Endpoint $endpoint, Transport $transport, float $timeout): Caller
    {
        $sender = new Sender(
            $transport,
            $this->config->options->retry,
            $this->log,
            isClosed: $this->isClosed(...),
        );

        return new Caller($this, $endpoint, $sender, $timeout);
    }
}
