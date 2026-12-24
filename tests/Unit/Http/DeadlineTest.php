<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Http;

use Permit\Internal\Http\Deadline;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DeadlineTest extends TestCase
{
    #[Test]
    public function countsDownToZero(): void
    {
        $deadline = Deadline::after(0.02);

        $first = $deadline->left();
        self::assertGreaterThan(0.0, $first);
        self::assertLessThanOrEqual(0.02, $first);
        usleep(25_000);
        self::assertSame(0.0, $deadline->left());
        self::assertSame(0.02, $deadline->seconds);
    }

    #[Test]
    public function takesAYear(): void
    {
        self::assertGreaterThan(365 * 86400.0, Deadline::after(366 * 86400.0)->left());
    }
}
