<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

use Permit\Internal\Log;
use Permit\RetryPolicy;
use Random\Randomizer;

/** @internal Sends a request until there is a result to use, or no time or repeat is left. */
final readonly class Sender
{
    /** The longest wait that a server can ask for. */
    private const float LONGEST_WAIT = 60.0;

    /** @var \Closure(float): void */
    private \Closure $sleep;

    /** @param (\Closure(float): void)|null $sleep Waits for these seconds. Tests replace it. */
    public function __construct(
        private Transport $transport,
        private RetryPolicy $retry,
        private Log $log,
        ?\Closure $sleep = null,
    ) {
        $this->sleep = $sleep ?? self::sleep(...);
    }

    /**
     * Returns the last reply, with any status.
     *
     * @param Route $route Says whether the request can be sent again
     * @throws NoReply If the last attempt had no complete reply
     */
    public function send(
        #[\SensitiveParameter]
        Request $request,
        Route $route,
        Deadline $deadline,
    ): Reply {
        $unclear = false;
        for ($attempt = 1; ; ++$attempt) {
            $result = $this->attempt($request, $route, $deadline, $attempt);
            $wait = $attempt > $this->retry->retries || !$route->resend->allows($result, $unclear)
                ? null
                : $this->wait($result, $attempt);
            if ($wait === null || $wait >= $deadline->left()) {
                return self::finish($result, $unclear);
            }
            $unclear = $unclear
                || ($result instanceof Reply ? $result->status >= 500 : $result->maybeSent);
            ($this->sleep)($wait);
        }
    }

    private function attempt(
        #[\SensitiveParameter]
        Request $request,
        Route $route,
        Deadline $deadline,
        int $attempt,
    ): Reply|NoReply {
        $start = hrtime(true);
        try {
            $result = $this->transport->send($request, $deadline);
        } catch (NoReply $e) {
            $result = $e;
        }
        $status = $result instanceof Reply ? $result->status : null;
        $this->log->attempt($route, $status, (hrtime(true) - $start) / 1e9, $attempt);

        return $result;
    }

    /** Returns the seconds before the next attempt, or null if the server asks for too many. */
    private function wait(Reply|NoReply $result, int $attempt): ?float
    {
        $header = $result instanceof Reply ? $result->headers['retry-after'] ?? null : null;
        $asked = RetryAfter::seconds($header, time());
        if ($asked !== null) {
            return $asked > self::LONGEST_WAIT ? null : $asked;
        }
        $longest = min(0.2 * 2 ** ($attempt - 1), $this->retry->maxWait);

        return (new Randomizer())->getFloat(0.0, $longest, \Random\IntervalBoundary::ClosedClosed);
    }

    private static function finish(Reply|NoReply $result, bool $unclear): Reply
    {
        return $result instanceof NoReply
            ? throw $result
            : new Reply($result->status, $result->headers, $result->body, $result->cut, $unclear);
    }

    /** Sleeps the whole time, also if signals arrive. */
    private static function sleep(float $seconds): void
    {
        $end = Deadline::after($seconds);
        while (($left = $end->left()) > 0.0) {
            usleep((int) ceil($left * 1e6));
        }
    }
}
