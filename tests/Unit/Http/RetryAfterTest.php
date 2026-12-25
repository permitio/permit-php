<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Http;

use Permit\Internal\Http\RetryAfter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RetryAfterTest extends TestCase
{
    /** 2026-01-02T03:04:05Z, a Friday */
    private const int NOW = 1767323045;

    /** @return iterable<string, array{string|null, float|null}> */
    public static function headers(): iterable
    {
        yield 'none' => [null, null];
        yield 'nothing' => ['', null];
        yield 'zero' => ['0', 0.0];
        yield 'seconds' => ['17', 17.0];
        yield 'seconds with zeros' => ['007', 7.0];
        yield 'spaces around' => [" 3\t", 3.0];
        yield 'the most digits' => [str_repeat('9', 18), 999_999_999_999_999_999.0];
        yield 'too many digits' => [str_repeat('9', 19), null];
        yield 'below zero' => ['-1', null];
        yield 'a sign' => ['+1', null];
        yield 'a fraction' => ['1.5', null];
        yield 'an exponent' => ['1e3', null];
        yield 'a line break' => ["1\n", null];
        yield 'other digits' => ['１', null];
        yield 'a word' => ['soon', null];
        yield 'a date' => ['Fri, 02 Jan 2026 03:04:15 GMT', 10.0];
        yield 'now' => ['Fri, 02 Jan 2026 03:04:05 GMT', 0.0];
        yield 'a date in the past' => ['Thu, 01 Jan 2026 00:00:00 GMT', 0.0];
        yield 'a date that does not exist' => ['Mon, 30 Feb 2026 00:00:00 GMT', null];
        yield 'an hour that does not exist' => ['Fri, 02 Jan 2026 25:04:15 GMT', null];
        yield 'another zone' => ['Fri, 02 Jan 2026 03:04:15 CET', null];
        yield 'another form' => ['2026-01-02T03:04:15Z', null];
        yield 'a relative time' => ['tomorrow', null];
    }

    #[Test]
    #[DataProvider('headers')]
    public function readsSecondsAndDates(?string $header, ?float $expected): void
    {
        self::assertSame($expected, RetryAfter::seconds($header, self::NOW));
    }
}
