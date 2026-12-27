<?php

declare(strict_types=1);

namespace Permit\Internal;

use Permit\Internal\Http\Route;
use Permit\LogEvent;

/** @internal Tells the logger of the application what happens. It never changes a call. */
final class Log
{
    /** @param (\Closure(LogEvent): mixed)|null $logger */
    public function __construct(private ?\Closure $logger) {}

    /**
     * Describes one request without its keys, query and bodies.
     *
     * @param int|null $status Null without a complete reply
     */
    public function attempt(Route $route, ?int $status, float $seconds, int $attempt): void
    {
        $milliseconds = (int) round($seconds * 1000);
        $result = $status ?? 'without a reply';
        $this->send(new LogEvent(
            'debug',
            "{$route->method} {$route->template} {$result} in {$milliseconds} ms (attempt {$attempt})",
            [
                'method' => $route->method,
                'route' => $route->template,
                'status' => $status,
                'duration_ms' => $milliseconds,
                'attempt' => $attempt,
            ],
        ));
    }

    /** Reports something to change in the application or its settings. */
    public function warning(string $message): void
    {
        $this->send(new LogEvent('warning', $message, []));
    }

    private function send(LogEvent $event): void
    {
        if ($this->logger === null) {
            return;
        }
        try {
            ($this->logger)($event);
        } catch (\Throwable $e) {
            $this->logger = null;
            $name = get_debug_type($e);
            error_log("Permit: the logger threw {$name}, and its events are dropped");
        }
    }
}
