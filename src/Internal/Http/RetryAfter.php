<?php

declare(strict_types=1);

namespace Permit\Internal\Http;

/** @internal Reads the header Retry-After. */
final class RetryAfter
{
    private const string DATE = '/\A[A-Z][a-z]{2}, (\d\d [A-Z][a-z]{2} \d{4} \d\d:\d\d:\d\d) GMT\z/';

    /**
     * Returns the seconds that the server asks for: 0 for a date in the past, and null without a
     * valid value.
     */
    public static function seconds(?string $header, int $now): ?float
    {
        $text = trim($header ?? '', " \t");
        if (preg_match('/\A\d{1,18}\z/', $text) === 1) {
            return (float) $text;
        }
        if (preg_match(self::DATE, $text, $part) !== 1) {
            return null;
        }
        $utc = new \DateTimeZone('UTC');
        $date = \DateTimeImmutable::createFromFormat('!d M Y H:i:s', $part[1], $utc);
        if ($date === false || $date->format('d M Y H:i:s') !== $part[1]) {
            return null;
        }

        return (float) max(0, $date->getTimestamp() - $now);
    }
}
