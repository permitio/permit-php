<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Http;

use Permit\Internal\Http\Deadline;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DeadlineTest extends TestCase
{
    #[Test]
    public function countsDown(): void
    {
        $deadline = Deadline::after(60.0);

        $first = $deadline->left();
        usleep(1_000);
        $second = $deadline->left();

        self::assertLessThanOrEqual(60.0, $first);
        self::assertLessThan($first, $second);
        self::assertGreaterThan(30.0, $second);
        self::assertSame(60.0, $deadline->seconds);
    }

    #[Test]
    public function hasNothingLeftAfterTheEnd(): void
    {
        $deadline = Deadline::after(0.001);

        usleep(2_000);

        self::assertSame(0.0, $deadline->left());
    }

    #[Test]
    public function takesAYear(): void
    {
        self::assertGreaterThan(365 * 86400.0, Deadline::after(366 * 86400.0)->left());
    }
}
