<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\RetryPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RetryPolicyTest extends TestCase
{
    #[Test]
    public function repeatsThreeTimesByDefault(): void
    {
        $policy = new RetryPolicy();

        self::assertSame(3, $policy->retries);
        self::assertSame(5.0, $policy->maxWait);
        self::assertSame(0, RetryPolicy::none()->retries);
    }

    #[Test]
    public function takesTheLimits(): void
    {
        self::assertSame(10, (new RetryPolicy(10, 0.0))->retries);
        self::assertSame(0.0, (new RetryPolicy(0, 0.0))->maxWait);
    }

    /** @return iterable<string, array{int, float, string}> */
    public static function refused(): iterable
    {
        yield 'below zero' => [-1, 5.0, 'retries is not between 0 and 10.'];
        yield 'above ten' => [11, 5.0, 'retries is not between 0 and 10.'];
        yield 'a wait below zero' => [3, -0.1, 'maxWait is below 0, or not a finite number.'];
        yield 'an endless wait' => [3, INF, 'maxWait is below 0, or not a finite number.'];
        yield 'a wait that is no number' => [3, NAN, 'maxWait is below 0, or not a finite number.'];
    }

    #[Test]
    #[DataProvider('refused')]
    public function refusesOtherLimits(int $retries, float $maxWait, string $message): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException($message));

        new RetryPolicy($retries, $maxWait);
    }
}
