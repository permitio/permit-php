<?php

declare(strict_types=1);

namespace Permit\Internal;

use Permit\Exception\PermitException;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Deadline;
use Permit\Internal\Http\Endpoint;
use Permit\Internal\Http\NoReply;
use Permit\Internal\Http\Query;
use Permit\Internal\Http\Reply;
use Permit\Internal\Http\Sender;
use Permit\Internal\Json\Decode;
use Permit\Internal\Json\InvalidReply;
use Permit\Internal\Json\Read;
use Permit\Page;
use Permit\Paged;

/**
 * Sends the calls of a client to one server, fills in the scope, and turns each failure into an
 * exception.
 *
 * Every method that sends throws a PermitException if the call fails, an \InvalidArgumentException
 * for a key that a path can't hold, and a \LogicException if the client is closed.
 *
 * @internal
 */
final readonly class Caller
{
    /** The most items that almost every list accepts for a page. */
    public const int MAX_PER_PAGE = 100;

    /**
     * @param float $timeout Seconds for a call
     * @param Deadline|null $deadline The end of all calls, in place of a time limit for each
     */
    public function __construct(
        private Shared $shared,
        private Endpoint $endpoint,
        private Sender $sender,
        private float $timeout,
        private ?Deadline $deadline = null,
    ) {}

    /**
     * Sends a call whose reply has a value.
     *
     * @template T
     * @param callable(mixed, string): T $read
     * @return T
     */
    public function call(Call $call, callable $read): mixed
    {
        return $this->answer($call, $read)->value;
    }

    /**
     * Sends a call whose reply has a value, and returns the status too.
     *
     * @template T
     * @param callable(mixed, string): T $read
     * @return Answer<T>
     */
    public function answer(Call $call, callable $read): Answer
    {
        $reply = $this->send($call);
        if (!self::succeeded($reply)) {
            throw $this->failures($call)->refused($reply);
        }
        if ($reply->cut) {
            throw $this->failures($call)->unexpected($reply, 'the body is longer than 64 MiB');
        }
        try {
            return new Answer($reply->status, $read(Decode::body($reply->body), 'reply'));
        } catch (InvalidReply $e) {
            throw $this->failures($call)->unexpected($reply, $e->getMessage());
        }
    }

    /** Sends a call, and reads no body. */
    public function run(Call $call): void
    {
        $reply = $this->send($call);
        if (!self::succeeded($reply) && !self::isDeletedBefore($call, $reply)) {
            throw $this->failures($call)->refused($reply);
        }
    }

    /**
     * Reads one page of a list.
     *
     * @template T
     * @param callable(mixed, string): T $item
     * @return Page<T>
     */
    public function list(Call $call, callable $item, int $page, ?int $perPage): Page
    {
        self::checkPage($page, $perPage);
        $query = $call->query->and(Query::of(['page' => $page, 'per_page' => $perPage]));
        $read = $this->call($call->withQuery($query), Read::page($item));

        return new Page($read['items'], $page, $read['totalCount'], $read['pageCount']);
    }

    /**
     * Returns all items of a list. Only reading them sends requests.
     *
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
        int $max = self::MAX_PER_PAGE,
    ): Paged {
        self::checkPage($page, $perPage);
        $this->endpoint->check($call);
        $size = min($perPage ?? $max, $max);

        return new Paged(
            fn(int $number): Page => $this->list($call, $item, $number, $size),
            $page,
        );
    }

    /** Returns a caller whose calls all end at the same time, for a method that needs several. */
    public function until(Deadline $deadline): self
    {
        return new self(
            $this->shared,
            $this->endpoint,
            $this->sender,
            $this->timeout,
            $deadline,
        );
    }

    /** Returns the end of a call that starts now. */
    public function deadline(): Deadline
    {
        return $this->deadline ?? Deadline::after($this->timeout);
    }

    /**
     * Checks the client for a call that has nothing to send, or that sends several requests.
     *
     * @throws \LogicException If the client is closed
     */
    public function requireOpen(): void
    {
        $this->shared->requireOpen();
    }

    /**
     * Returns the last reply, with any status.
     *
     * @throws PermitException If there is none
     */
    private function send(Call $call): Reply
    {
        // With a deadline, this request belongs to a call that has started.
        if ($this->deadline === null) {
            $this->requireOpen();
        }
        $deadline = $this->deadline
            ?? Deadline::after(min($this->timeout + $call->wait, Config::LONGEST));
        $this->endpoint->check($call);
        $scope = $call->inScope ? $this->shared->scope($deadline) : null;
        $request = $this->endpoint->request($call, $scope);
        try {
            return $this->sender->send($request, $call->route, $deadline);
        } catch (NoReply $e) {
            throw $this->failures($call)->noReply($e, $deadline);
        }
    }

    private function failures(Call $call): Failures
    {
        return new Failures($this->endpoint, $call);
    }

    private static function succeeded(#[\SensitiveParameter] Reply $reply): bool
    {
        return $reply->status >= 200 && $reply->status < 300;
    }

    /**
     * Returns whether a DELETE finds no object because an earlier attempt of the same call may have
     * deleted it. Without a body, the path names all that can be missing. A proxy can answer 404
     * too, so the error has to be one of the API, which gives no code for a user that is not in the
     * tenant.
     */
    private static function isDeletedBefore(Call $call, #[\SensitiveParameter] Reply $reply): bool
    {
        if (
            $reply->status !== 404
            || !$reply->afterUnclear
            || $call->route->method !== 'DELETE'
            || $call->body() !== null
        ) {
            return false;
        }
        $error = ErrorBody::parse($reply->body);

        return $error->code === null
            ? str_starts_with($error->message ?? '', 'No such user found under tenant ')
            : $error->code === 'NOT_FOUND';
    }

    private static function checkPage(int $page, ?int $perPage): void
    {
        if ($page < 1) {
            throw new \InvalidArgumentException('page is below 1.');
        }
        if ($perPage !== null && $perPage < 1) {
            throw new \InvalidArgumentException('perPage is below 1.');
        }
    }
}
