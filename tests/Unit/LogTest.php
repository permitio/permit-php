<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\Internal\Http\Route;
use Permit\Internal\Log;
use Permit\LogEvent;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LogTest extends TestCase
{
    private const string USERS = '/v2/facts/{proj_id}/{env_id}/users';

    #[Test]
    public function describesAnAttempt(): void
    {
        $events = [];
        $log = new Log(static function (LogEvent $event) use (&$events): void {
            $events[] = $event;
        });

        $log->attempt(Route::get('list_users', self::USERS), 200, 0.0124, 1);
        $log->attempt(Route::delete('delete_user', self::USERS), null, 1.5, 2);

        self::assertEquals([
            new LogEvent('debug', 'GET ' . self::USERS . ' 200 in 12 ms (attempt 1)', [
                'method' => 'GET',
                'route' => self::USERS,
                'status' => 200,
                'duration_ms' => 12,
                'attempt' => 1,
            ]),
            new LogEvent('debug', 'DELETE ' . self::USERS . ' without a reply in 1500 ms (attempt 2)', [
                'method' => 'DELETE',
                'route' => self::USERS,
                'status' => null,
                'duration_ms' => 1500,
                'attempt' => 2,
            ]),
        ], $events);
    }

    #[Test]
    public function warns(): void
    {
        $events = [];
        $log = new Log(static function (LogEvent $event) use (&$events): void {
            $events[] = $event;
        });

        $log->warning('Look at this.');

        self::assertEquals([new LogEvent('warning', 'Look at this.', [])], $events);
    }

    #[Test]
    public function saysNothingWithoutALogger(): void
    {
        $log = new Log(null);

        $log->warning('Nobody gets this.');
        $log->attempt(Route::get('list_users', self::USERS), 200, 0.1, 1);

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function dropsTheEventsOfALoggerThatThrows(): void
    {
        $this->expectErrorLog();
        $calls = 0;
        $log = new Log(static function (LogEvent $event) use (&$calls): void {
            ++$calls;
            throw new class ('the password is hunter2') extends \Error {};
        });

        $log->warning('One.');
        $log->warning('Two.');

        self::assertSame(1, $calls);
        $written = (string) file_get_contents((string) ini_get('error_log'));
        self::assertStringEndsWith(
            "Permit: the logger threw Error@anonymous, and its events are dropped\n",
            $written,
        );
        self::assertCount(2, explode("\n", $written));
    }
}
