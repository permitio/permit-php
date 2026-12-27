<?php

declare(strict_types=1);

namespace Permit\Internal;

use Permit\Internal\Http\Call;
use Permit\Internal\Http\Query;
use Permit\Page;
use Permit\Paged;
use Permit\SyncWait;

/**
 * Sends the calls of the facts API, to the Permit API or through the PDP container. It takes each
 * call as one to the API, made with Call::inScope(), and throws as Caller does.
 *
 * @internal
 */
final readonly class Facts
{
    /**
     * @param Caller $api The Permit API, also if facts go through the PDP
     * @param Caller|null $container Sends to the PDP container, or null if facts go to the API
     * @param bool $otherScope Whether the client has a scope that the container doesn't know
     * @param SyncWait|null $clientWait The wait of the client, for each call that can wait
     * @param SyncWait|null $wait The wait of one service, which then has only calls that can wait
     */
    public function __construct(
        public Caller $api,
        private ?Caller $container = null,
        private bool $otherScope = false,
        private ?SyncWait $clientWait = null,
        private ?SyncWait $wait = null,
    ) {}

    /**
     * Returns the same with a wait. The policy of the client counts if the wait has none.
     *
     * @throws \LogicException If facts don't go through the PDP
     */
    public function waitForSync(SyncWait $wait): self
    {
        if ($this->container === null) {
            throw new \LogicException(
                'Only the PDP container waits for the sync. Set factsViaPdp in the options of the'
                    . ' client.',
            );
        }

        return new self(
            $this->api,
            $this->container,
            $this->otherScope,
            $this->clientWait,
            new SyncWait($wait->seconds, $wait->policy ?? $this->clientWait?->policy),
        );
    }

    /**
     * @template T
     * @param callable(mixed, string): T $read
     * @return T
     */
    public function call(Call $call, callable $read): mixed
    {
        return $this->caller()->call($this->prepare($call), $read);
    }

    /**
     * @template T
     * @param callable(mixed, string): T $read
     * @return Answer<T>
     */
    public function answer(Call $call, callable $read): Answer
    {
        return $this->caller()->answer($this->prepare($call), $read);
    }

    public function run(Call $call): void
    {
        $this->caller()->run($this->prepare($call));
    }

    /**
     * @template T
     * @param callable(mixed, string): T $item
     * @return Page<T>
     */
    public function list(Call $call, callable $item, int $page, ?int $perPage): Page
    {
        return $this->caller()->list($this->prepare($call), $item, $page, $perPage);
    }

    /**
     * @template T
     * @param callable(mixed, string): T $item
     * @param int $max The most items that the list accepts for a page
     * @return Paged<T>
     */
    public function all(
        Call $call,
        callable $item,
        int $page,
        ?int $perPage,
        int $max = Caller::MAX_PER_PAGE,
    ): Paged {
        return $this->caller()->all($this->prepare($call), $item, $page, $perPage, $max);
    }

    private function caller(): Caller
    {
        return $this->container ?? $this->api;
    }

    private function prepare(Call $call): Call
    {
        if ($this->container === null) {
            return $call;
        }
        $operation = $call->route->operation;
        if ($this->otherScope) {
            throw new \LogicException(
                "{$operation} cannot use the scope of withScope, because facts go through the PDP,"
                    . ' which acts on the environment of its own API key. Use a client without'
                    . ' factsViaPdp for another scope.',
            );
        }
        if ($this->wait !== null && !$call->route->waits) {
            throw new \LogicException(
                "The PDP does not wait for {$operation}. Call it on the service without"
                    . ' waitForSync.',
            );
        }
        $wait = $call->route->waits ? $this->wait ?? $this->clientWait : null;

        return $wait === null
            ? $call->throughContainer()
            : self::waiting($call->throughContainer(), $wait);
    }

    private static function waiting(Call $call, SyncWait $wait): Call
    {
        $seconds = min($wait->seconds, Config::LONGEST);
        $waiting = $call
            ->withWait($seconds)
            ->withHeader('X-Wait-Timeout', Query::decimal($seconds));

        return $wait->policy === null
            ? $waiting
            : $waiting->withHeader('X-Timeout-Policy', $wait->policy->value);
    }
}
