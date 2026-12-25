<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Http;

use Permit\Internal\Http\NoReply;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What a test can't make curl say within seconds, or with this build of curl. */
final class NoReplyTest extends TestCase
{
    /** CURLE_NOT_BUILT_IN, which PHP does not define. */
    private const int NOT_BUILT_IN = 4;

    /** @return iterable<string, array{bool, float, bool}> Sent, seconds left, and timed out */
    public static function timeouts(): iterable
    {
        yield 'the time is over without a connection' => [false, 0.0, true];
        yield 'the time is over without a reply' => [true, 0.0, true];
        yield 'the clocks of curl and PHP differ a little' => [false, 0.02, true];
        yield 'the system gives up the connection early' => [false, 25.0, false];
        yield 'curl ends a request' => [true, 25.0, true];
    }

    #[Test]
    #[DataProvider('timeouts')]
    public function tellsTheTimeLimitFromAConnectionThatTheSystemGaveUp(
        bool $sent,
        float $left,
        bool $timedOut,
    ): void {
        $end = NoReply::ofCurl(CURLE_OPERATION_TIMEDOUT, 'Failed to connect', $sent, $left);

        self::assertSame($timedOut, $end->timedOut);
        self::assertSame($sent, $end->maybeSent);
        self::assertSame('Failed to connect', $end->getMessage());
    }

    #[Test]
    public function doesNotQuoteAProxyThatThisBuildOfCurlCannotUse(): void
    {
        $url = 'https://CANARY-user:CANARY@127.0.0.1:1';
        $why = "Unsupported proxy '{$url}', libcurl is built without the HTTPS-proxy support.";

        $end = NoReply::ofCurl(self::NOT_BUILT_IN, $why, sent: false, left: 5.0);

        self::assertSame(
            'libcurl cannot use the proxy that https_proxy or all_proxy names',
            $end->getMessage(),
        );
        self::assertFalse($end->timedOut);
        self::assertFalse($end->maybeSent);
    }

    #[Test]
    public function hasATextOfItsOwnForAnErrorWithoutOne(): void
    {
        $end = NoReply::ofCurl(CURLE_GOT_NOTHING, '', sent: true, left: 5.0);

        self::assertSame(curl_strerror(CURLE_GOT_NOTHING), $end->getMessage());
        self::assertTrue($end->maybeSent);
    }
}
